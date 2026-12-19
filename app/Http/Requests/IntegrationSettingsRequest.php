<?php

namespace App\Http\Requests;

use App\Models\IntegrationSetting;
use App\Services\Integrations\Feature;
use App\Services\Integrations\Integration;
use App\Services\Integrations\Integrations;
use App\Services\Integrations\Setting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * How an Administrator sets an Integration up on the Integrations page. Only the shape of what
 * they entered is checked here: whether it can be switched on like that is for
 * Integrations::change() to decide.
 */
class IntegrationSettingsRequest extends FormRequest
{
    /**
     * Saving the setup needs the right to change it, checked before the input is.
     */
    public function authorize(): bool
    {
        return Gate::allows('update', IntegrationSetting::class);
    }

    /**
     * Settings set in the environment can't be changed here, so they aren't validated.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $integration = $this->integration();
        $locked = app(Integrations::class)->locked($integration);

        return [
            'enabled' => ['required', 'boolean'],
            'features' => ['present', 'array'],
            'features.*' => ['string', 'distinct', Rule::in(collect($integration->features())->map(fn (Feature $feature) => $feature->key()))],
            'removal_limit' => $integration->syncs() ? ['required', 'integer', 'between:1,100'] : ['prohibited'],
            'settings' => ['array'],
            ...collect($integration->settings())
                ->reject(fn (Setting $setting) => array_key_exists($setting->key, $locked))
                ->mapWithKeys(fn (Setting $setting) => ["settings.{$setting->key}" => ['nullable', ...$setting->rules]])
                ->all(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'removal_limit.between' => 'Choose a share between 1 and 100%.',
        ];
    }

    /**
     * The Integration being set up, or a 404 when there's no such Integration.
     */
    public function integration(): Integration
    {
        return app(Integrations::class)->find((string) $this->route('integration')) ?? abort(404);
    }

    /** @return list<string> */
    public function features(): array
    {
        return array_values($this->validated('features'));
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        return $this->validated('settings') ?? [];
    }

    /**
     * The share of records a sync may remove before it's held, or null to keep the one saved.
     */
    public function removalLimit(): ?int
    {
        $removalLimit = $this->validated('removal_limit');

        return $removalLimit === null ? null : (int) $removalLimit;
    }
}
