<?php

namespace App\Services\Integrations;

use App\Exceptions\ConnectionFailed;
use App\Jobs\RunSync;
use App\Models\IntegrationSetting;
use App\Services\Auth\ControllerAccessSource;
use App\Services\Auth\Controllers;
use App\Services\Staffing\StaffingNotes;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The Integrations the Hub offers, and how Administrators have set each one up.
 *
 * A setting comes from the server's environment when it is set there, which locks it.
 * Otherwise it is whatever an Administrator saved on the Integrations page.
 *
 * What's stored is read once per request or queued job, so a running job finishes with the
 * settings it started with.
 */
#[Scoped]
class Integrations
{
    /** @var array<string, IntegrationSetting> What's stored, by Integration key, as far as it's been read. */
    private array $stored = [];

    /**
     * Every registered Integration, by key.
     *
     * @return Collection<string, Integration>
     */
    public function all(): Collection
    {
        return collect(config('integrations.registered'))
            ->map(fn (string $class) => app($class))
            ->keyBy(fn (Integration $integration) => $integration->key());
    }

    public function find(string $key): ?Integration
    {
        return $this->all()->get($key);
    }

    public function isEnabled(Integration $integration): bool
    {
        return $this->stored($integration)->enabled;
    }

    /**
     * Whether the feature is doing its job: switched on, in an Integration that is too, and so is
     * every feature it requires.
     */
    public function isOn(Integration $integration, Feature $feature): bool
    {
        if (! $this->isSwitchedOn($integration, $feature)) {
            return false;
        }

        foreach ($feature->requires() as $required) {
            [$requiredIntegration, $requiredFeature] = $this->resolve($required);

            if ($requiredFeature === null || ! $this->isOn($requiredIntegration, $requiredFeature)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The feature switched on to decide Controller Access, or null when the rule for Controller
     * Ratings does.
     */
    public function controllerAccessSource(): ?ControllerAccessSource
    {
        foreach ($this->all() as $integration) {
            foreach ($integration->features() as $feature) {
                if ($feature instanceof ControllerAccessSource && $this->isOn($integration, $feature)) {
                    return $feature;
                }
            }
        }

        return null;
    }

    /**
     * The features switched on that have notes on staffing.
     *
     * @return list<StaffingNotes>
     */
    public function staffingNotes(): array
    {
        return $this->all()
            ->flatMap(fn (Integration $integration) => collect($integration->features())
                ->filter(fn (Feature $feature) => $feature instanceof StaffingNotes && $this->isOn($integration, $feature)))
            ->values()
            ->all();
    }

    /**
     * The features switched on that add fields to the Event form.
     *
     * @return list<EventFields>
     */
    public function eventFields(): array
    {
        return $this->all()
            ->flatMap(fn (Integration $integration) => collect($integration->features())
                ->filter(fn (Feature $feature) => $feature instanceof EventFields && $this->isOn($integration, $feature)))
            ->values()
            ->all();
    }

    public function configuration(Integration $integration): Configuration
    {
        $stored = $this->stored($integration);

        return new Configuration(
            settings: [...$stored->settings ?? [], ...$this->lockedValues($integration)],
            features: $stored->enabled ? array_values($stored->features ?? []) : [],
            removalLimit: $stored->removal_limit,
        );
    }

    /**
     * The settings set in the environment, which Administrators can't change, with the variable
     * each comes from.
     *
     * @return array<string, string>
     */
    public function locked(Integration $integration): array
    {
        return collect($integration->settings())
            ->filter(fn (Setting $setting) => array_key_exists($setting->key, $this->lockedValues($integration)))
            ->mapWithKeys(fn (Setting $setting) => [$setting->key => $setting->envVariable])
            ->all();
    }

    /**
     * Set the Integration up as an Administrator asked, then let its features catch up: those
     * switched off forget what they kept, Controller Access goes back to the rule for Controller
     * Ratings once no feature decides it, and syncs just switched on run straight away.
     *
     * Settings set in the environment are left as they are, and a secret left empty keeps the one
     * already saved. Switching on needs every required setting, no clashing features, every
     * feature a feature needs, and a connection that works. A null removal limit keeps the one
     * saved.
     *
     * @param  array<string, mixed>  $settings
     * @param  list<string>  $features
     *
     * @throws ValidationException when it can't be switched on like that, keyed by the setting,
     *                             "features" or "enabled"
     */
    public function change(Integration $integration, bool $enabled, array $features, array $settings, ?int $removalLimit = null): void
    {
        $features = array_values($features);
        $removalLimit ??= $this->removalLimit($integration);
        $proposed = $this->proposed($integration, $settings, $enabled, $features, $removalLimit);

        if ($enabled) {
            $this->ensureItCanBeSwitchedOn($integration, $features, $proposed['configuration']);
        }

        $wasOn = $this->featuresOn($integration);
        $hadSource = $this->controllerAccessSource() !== null;

        $this->save($integration, $proposed['settings'], $enabled, $features, $removalLimit);

        foreach ($integration->features() as $feature) {
            if (in_array($feature->key(), $wasOn, true) && ! $this->isOn($integration, $feature)) {
                $feature->switchedOff();
            }
        }

        // A feature taking over from another owns what that one gave.
        if ($hadSource && $this->controllerAccessSource() === null) {
            app(Controllers::class)->sourceSwitchedOff();
        }

        foreach ($integration->features() as $feature) {
            if ($feature instanceof Syncable && $this->isOn($integration, $feature) && ! in_array($feature->key(), $wasOn, true)) {
                RunSync::dispatch($integration->key(), $feature->key());
            }
        }
    }

    /**
     * The features switched on as stored, whether or not the Integration is.
     *
     * @return list<string>
     */
    public function savedFeatures(Integration $integration): array
    {
        return array_values($this->stored($integration)->features ?? []);
    }

    public function removalLimit(Integration $integration): int
    {
        return $this->stored($integration)->removal_limit;
    }

    /**
     * Let every feature start listening to the core.
     */
    public function boot(): void
    {
        foreach ($this->all() as $integration) {
            foreach ($integration->features() as $feature) {
                $feature->boot();
            }
        }
    }

    /**
     * Schedule every sync, each running only while its feature is on, and whatever else
     * features do on a schedule.
     */
    public function schedule(Schedule $schedule): void
    {
        foreach ($this->all() as $integration) {
            foreach ($integration->features() as $feature) {
                $feature->scheduled($schedule);

                if (! $feature instanceof Syncable) {
                    continue;
                }

                $event = $schedule->job(new RunSync($integration->key(), $feature->key()))
                    ->name("integrations:{$integration->key()}.{$feature->key()}")
                    // Asked afresh, as the schedule outlives what this instance has read.
                    ->when(fn () => app(self::class)->isOn($integration, $feature));

                $feature->schedule($event);
            }
        }
    }

    /**
     * What a save would leave the Integration's configuration as. Locked settings keep their
     * environment value, and a secret left empty keeps the one already saved.
     *
     * @param  array<string, mixed>  $values
     * @param  list<string>  $features
     * @return array{settings: array<string, mixed>, configuration: Configuration}
     */
    private function proposed(Integration $integration, array $values, bool $enabled, array $features, int $removalLimit): array
    {
        $settings = $this->stored($integration)->settings ?? [];
        $locked = $this->locked($integration);

        foreach ($integration->settings() as $setting) {
            if (array_key_exists($setting->key, $locked) || ! array_key_exists($setting->key, $values)) {
                continue;
            }

            $value = $values[$setting->key];

            if (filled($value)) {
                $settings[$setting->key] = $value;

                continue;
            }

            if (! $setting->secret) {
                unset($settings[$setting->key]);
            }
        }

        return [
            'settings' => $settings,
            'configuration' => new Configuration(
                settings: [...$settings, ...$this->lockedValues($integration)],
                features: $enabled ? array_values($features) : [],
                removalLimit: $removalLimit,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $settings  As returned by proposed().
     * @param  list<string>  $features
     */
    private function save(Integration $integration, array $settings, bool $enabled, array $features, int $removalLimit): void
    {
        IntegrationSetting::query()->updateOrCreate(['key' => $integration->key()], [
            'enabled' => $enabled,
            'features' => array_values($features),
            'settings' => $settings,
            'removal_limit' => $removalLimit,
        ]);

        unset($this->stored[$integration->key()]);
    }

    /**
     * Why the features can't all be on together with the ones already on elsewhere, one
     * message per clash. Empty when they can.
     *
     * @param  list<string>  $features
     * @return list<string>
     */
    private function conflicts(Integration $integration, array $features): array
    {
        $proposed = collect($integration->features())->filter(fn (Feature $feature) => in_array($feature->key(), $features, true));

        // Everything that would be on afterwards, as "integration.feature" => [Integration, Feature].
        $on = $this->all()
            ->reject(fn (Integration $other) => $other->key() === $integration->key())
            ->flatMap(fn (Integration $other) => collect($other->features())
                ->filter(fn (Feature $feature) => $this->isOn($other, $feature))
                ->mapWithKeys(fn (Feature $feature) => ["{$other->key()}.{$feature->key()}" => [$other, $feature]]))
            ->merge($proposed->mapWithKeys(fn (Feature $feature) => ["{$integration->key()}.{$feature->key()}" => [$integration, $feature]]));

        $messages = [];

        foreach ($proposed as $feature) {
            $key = "{$integration->key()}.{$feature->key()}";

            foreach ($on as $otherKey => [$otherIntegration, $other]) {
                if ($otherKey === $key) {
                    continue;
                }

                $clash = in_array($otherKey, $feature->conflictsWith(), true)
                    || in_array($key, $other->conflictsWith(), true)
                    || ($feature instanceof ControllerAccessSource && $other instanceof ControllerAccessSource);

                if ($clash) {
                    $messages[] = "{$feature->name()} can’t be on at the same time as {$otherIntegration->name()}’s {$other->name()}.";
                }
            }
        }

        return array_values(array_unique($messages));
    }

    /**
     * @param  list<string>  $features
     *
     * @throws ValidationException
     */
    private function ensureItCanBeSwitchedOn(Integration $integration, array $features, Configuration $configuration): void
    {
        $validator = Validator::make([], []);

        foreach ($integration->settings() as $setting) {
            if ($setting->required && blank($configuration->get($setting->key))) {
                $validator->errors()->add("settings.{$setting->key}", "Enter the {$setting->label} before switching {$integration->name()} on.");
            }
        }

        foreach ([...$this->conflicts($integration, $features), ...$this->missingRequirements($integration, $features)] as $message) {
            $validator->errors()->add('features', $message);
        }

        if ($validator->errors()->isEmpty()) {
            try {
                $integration->testConnection($configuration);
            } catch (ConnectionFailed $exception) {
                $validator->errors()->add('enabled', "Couldn’t connect, so it stays off: {$exception->getMessage()}");
            }
        }

        if ($validator->errors()->isNotEmpty()) {
            throw new ValidationException($validator);
        }
    }

    /**
     * Why the features can't be on as asked, one message per feature that would be left without
     * one it needs. Features of other Integrations count only when they need one of this
     * Integration's. Empty when nothing would be.
     *
     * @param  list<string>  $features
     * @return list<string>
     */
    private function missingRequirements(Integration $integration, array $features): array
    {
        $switchedOnAfter = fn (Integration $owner, Feature $feature): bool => $owner->key() === $integration->key()
            ? in_array($feature->key(), $features, true)
            : $this->isSwitchedOn($owner, $feature);

        $messages = [];

        foreach ($this->all() as $owner) {
            foreach ($owner->features() as $feature) {
                if (! $switchedOnAfter($owner, $feature)) {
                    continue;
                }

                foreach ($feature->requires() as $required) {
                    [$requiredIntegration, $requiredFeature] = $this->resolve($required);

                    if ($owner->key() !== $integration->key() && $requiredIntegration?->key() !== $integration->key()) {
                        continue;
                    }

                    if ($requiredFeature !== null && $switchedOnAfter($requiredIntegration, $requiredFeature)) {
                        continue;
                    }

                    $name = $this->nameFrom($integration, $owner, $feature);

                    if ($requiredFeature === null) {
                        $messages[] = "{$name} needs {$required} on.";

                        continue;
                    }

                    $requiredName = $this->nameFrom($integration, $requiredIntegration, $requiredFeature);

                    $messages[] = $this->isSwitchedOn($owner, $feature) && $this->isSwitchedOn($requiredIntegration, $requiredFeature)
                        ? "{$requiredName} can’t go off while {$name} needs it."
                        : "{$name} needs {$requiredName} on.";
                }
            }
        }

        return array_values(array_unique($messages));
    }

    /**
     * The feature's name as seen from the Integration being set up: other Integrations' features
     * are named with their Integration.
     */
    private function nameFrom(Integration $seenFrom, Integration $owner, Feature $feature): string
    {
        return $owner->key() === $seenFrom->key()
            ? $feature->name()
            : "{$owner->name()}’s {$feature->name()}";
    }

    /**
     * Whether the feature is switched on, in an Integration that is too, whatever it requires.
     */
    private function isSwitchedOn(Integration $integration, Feature $feature): bool
    {
        return $this->isEnabled($integration) && in_array($feature->key(), $this->stored($integration)->features ?? [], true);
    }

    /**
     * The keys of the Integration's features that are on.
     *
     * @return list<string>
     */
    private function featuresOn(Integration $integration): array
    {
        return collect($integration->features())
            ->filter(fn (Feature $feature) => $this->isOn($integration, $feature))
            ->map(fn (Feature $feature) => $feature->key())
            ->values()
            ->all();
    }

    /**
     * The Integration and feature an "integration-key.feature-key" reference names, the feature
     * null when there's no such feature.
     *
     * @return array{0: ?Integration, 1: ?Feature}
     */
    private function resolve(string $reference): array
    {
        [$integrationKey, $featureKey] = array_pad(explode('.', $reference, 2), 2, '');
        $integration = $this->find($integrationKey);

        return [$integration, $integration?->feature($featureKey)];
    }

    private function stored(Integration $integration): IntegrationSetting
    {
        return $this->stored[$integration->key()] ??= IntegrationSetting::query()->find($integration->key()) ?? new IntegrationSetting(['key' => $integration->key()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function lockedValues(Integration $integration): array
    {
        return array_filter(
            (array) config("integrations.settings.{$integration->key()}", []),
            fn (mixed $value) => filled($value),
        );
    }
}
