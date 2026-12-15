<?php

namespace App\Http\Requests;

use App\Models\Event;
use App\Models\Fir;
use App\Services\EventAuthoring;
use App\Services\EventDescription;
use App\Services\EventInput;
use App\Services\Integrations\EventField;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * An event as Users who can manage events enter it on the create and edit pages: its details, plus
 * its schedule (see EventScheduleRequest). Where the event may move to is checked by the fir_id
 * rule.
 */
class EventRequest extends EventScheduleRequest
{
    /**
     * Airports are entered as ICAO codes in any case and spacing. Routes may be missing
     * altogether when the form is sent as multipart (with a banner) and there are none.
     * The Summary is one line of plain text, so its line breaks and spacing are collapsed.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            // Anything but text is left as sent, for the rules to refuse.
            'summary' => is_string($summary = $this->input('summary')) ? (preg_replace('/\s+/u', ' ', trim($summary)) ?: null) : $summary,
            'airports' => collect($this->input('airports', []))
                ->map(fn ($code) => strtoupper(trim((string) $code)))
                ->filter()
                ->unique()
                ->values()
                ->all(),
            'routes' => collect($this->input('routes', []))
                ->map(fn ($route) => [
                    'from' => strtoupper(trim((string) ($route['from'] ?? ''))),
                    'to' => strtoupper(trim((string) ($route['to'] ?? ''))),
                    'route' => strtoupper(preg_replace('/\s+/', ' ', trim((string) ($route['route'] ?? '')))),
                    // Multipart forms send booleans as "1" and "0".
                    'mandatory' => filter_var($route['mandatory'] ?? false, FILTER_VALIDATE_BOOLEAN),
                ])
                ->values()
                ->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            // bail: only a single existing FIR id may reach the permission check below.
            'fir_id' => ['bail', 'required', 'integer', Rule::exists('firs', 'id'), function (string $attribute, mixed $value, Closure $fail) {
                $fir = Fir::find($value);
                $event = $this->route('event');

                if (! $fir) {
                    return;
                }

                if ($event instanceof Event && $event->fir()->is($fir)) {
                    return;
                }

                if (Gate::denies('create', [Event::class, $fir])) {
                    $fail('You can only add events to FIRs you manage.');
                }
            }],
            'name' => ['required', 'string', 'max:120'],
            'event_type_id' => ['nullable', 'integer', Rule::exists('event_types', 'id')],
            // 5,000 characters as readers see them; the raw cap keeps the Markdown within its column.
            'description' => ['nullable', 'string', 'max:16000', function (string $attribute, string $value, Closure $fail) {
                if (EventDescription::visibleLength($value) > 5000) {
                    $fail('The description must not be longer than 5,000 characters, not counting link addresses.');
                }
            }],
            'summary' => ['nullable', 'string', 'max:200'],
            'airports' => ['required', 'array', 'min:1', 'max:12'],
            'airports.*' => ['string', 'regex:/^[A-Z0-9]{4}$/'],
            'routes' => ['present', 'array', 'max:20'],
            'routes.*.from' => ['required', 'string', 'regex:/^[A-Z0-9]{4}$/'],
            'routes.*.to' => ['required', 'string', 'regex:/^[A-Z0-9]{4}$/'],
            'routes.*.route' => ['required', 'string', 'max:1000'],
            'routes.*.mandatory' => ['boolean'],
            'banner' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:8192', 'dimensions:min_width=600'],
            'remove_banner' => ['sometimes', 'boolean'],
            'booking_url' => ['nullable', 'url:https,http', 'max:255'],
            'briefing_url' => ['nullable', 'url:https,http', 'max:255'],
            'integration_fields' => ['sometimes', 'array'],
            ...$this->integrationFields()->mapWithKeys(fn (EventField $field) => ["integration_fields.{$field->key}" => ['nullable', ...$field->rules]])->all(),
            'remove_integration_fields' => ['sometimes', 'array'],
            'remove_integration_fields.*' => ['string', Rule::in($this->integrationFields()->pluck('key'))],
        ];
    }

    /**
     * The fields Integration features add to the form (see App\Services\Integrations\EventFields).
     *
     * @return Collection<int, EventField>
     */
    private function integrationFields(): Collection
    {
        $event = $this->route('event');

        // The rules, messages and labels all need them; looking them up once is enough.
        return once(fn () => app(EventAuthoring::class)->integrationFields($event instanceof Event ? $event : null));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'fir_id.required' => 'Pick the FIR that runs the event.',
            'fir_id.integer' => 'Pick the FIR that runs the event.',
            'fir_id.exists' => 'Pick the FIR that runs the event.',
            'airports.required' => 'Add at least one airport.',
            'airports.*.regex' => 'Use four-letter ICAO codes, like EKCH.',
            'routes.*.from.*' => 'Use a four-letter ICAO code.',
            'routes.*.to.*' => 'Use a four-letter ICAO code.',
            'routes.*.route.required' => 'Enter the route, or remove the row.',
            'banner.image' => 'Upload a JPG, PNG, WebP or GIF image.',
            'banner.mimes' => 'Upload a JPG, PNG, WebP or GIF image.',
            'banner.max' => 'The banner can be at most 8 MB.',
            'banner.uploaded' => 'The banner couldn’t be uploaded. Try a smaller image (8 MB at most).',
            'banner.dimensions' => 'The banner should be at least 600 pixels wide.',
            '*_url.url' => 'Enter a full link starting with https://.',
            ...$this->integrationFields()->flatMap(fn (EventField $field) => collect($field->messages)
                ->mapWithKeys(fn (string $message, string $rule) => ["integration_fields.{$field->key}.{$rule}" => $message]))->all(),
        ];
    }

    /**
     * Integration fields go by their labels in messages, not their keys.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->integrationFields()->mapWithKeys(fn (EventField $field) => ["integration_fields.{$field->key}" => $field->label])->all();
    }

    /**
     * The event as entered, for EventAuthoring to save.
     */
    public function eventInput(): EventInput
    {
        return new EventInput(
            details: [
                ...$this->safe()->only(['fir_id', 'name', 'event_type_id', 'description', 'summary', 'airports', 'booking_url', 'briefing_url']),
                'routes' => $this->validated('routes') ?: null,
            ],
            schedule: $this->scheduleInput(),
            banner: $this->file('banner'),
            removeBanner: $this->boolean('remove_banner'),
            integrationFields: $this->validated('integration_fields', []),
            removedIntegrationFields: $this->validated('remove_integration_fields', []),
        );
    }
}
