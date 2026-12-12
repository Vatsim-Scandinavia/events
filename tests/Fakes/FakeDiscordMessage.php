<?php

namespace Tests\Fakes;

/**
 * A message in a FakeDiscord channel, posted by a webhook or written by people.
 */
class FakeDiscordMessage
{
    /**
     * The body is what was sent for the message, as edited since.
     *
     * @param  string  $id
     * @param  array<string, mixed>  $body
     * @param  ?string  $webhookId
     * @param  bool  $pinned
     */
    public function __construct(
        public string $id,
        public array $body,
        public ?string $webhookId = null,
        public bool $pinned = false,
    ) {}

    /**
     * All of the message's text, block after block.
     */
    public function text(): string
    {
        return implode("\n\n", $this->texts());
    }

    /**
     * The message's text blocks, in the order Discord shows them.
     *
     * @return list<string>
     */
    public function texts(): array
    {
        $content = is_string($this->body['content'] ?? null) && $this->body['content'] !== '' ? [$this->body['content']] : [];

        return [...$content, ...$this->textsIn($this->body['components'] ?? [])];
    }

    /**
     * The components of the message's card, the first container in it.
     *
     * @return list<array<string, mixed>>
     */
    public function card(): array
    {
        return collect($this->body['components'] ?? [])->firstWhere('type', 17)['components'] ?? [];
    }

    /**
     * @param  list<array<string, mixed>>  $components
     * @return list<string>
     */
    private function textsIn(array $components): array
    {
        return collect($components)
            ->flatMap(fn (array $component) => [
                ...(($component['type'] ?? null) === 10 ? [$component['content']] : []),
                ...$this->textsIn($component['components'] ?? []),
            ])
            ->values()
            ->all();
    }
}
