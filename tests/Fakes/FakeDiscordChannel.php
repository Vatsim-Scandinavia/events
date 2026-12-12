<?php

namespace Tests\Fakes;

use PHPUnit\Framework\Assert;

/**
 * A text channel in FakeDiscord, holding what it shows.
 */
class FakeDiscordChannel
{
    /** @var array<string, FakeDiscordMessage> Its messages, by id. */
    private array $messages = [];

    public function __construct(public string $id) {}

    /**
     * Its messages, oldest first.
     *
     * @return list<FakeDiscordMessage>
     */
    public function messages(): array
    {
        $messages = $this->messages;
        ksort($messages, SORT_NUMERIC);

        return array_values($messages);
    }

    /**
     * Its only message, failing the test unless there is exactly one.
     */
    public function sole(): FakeDiscordMessage
    {
        Assert::assertCount(1, $this->messages, "Expected exactly one message in {$this->id}.");

        return $this->messages()[0];
    }

    public function isEmpty(): bool
    {
        return $this->messages === [];
    }

    /**
     * The ids of its messages, oldest first.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        return array_map(fn (FakeDiscordMessage $message) => $message->id, $this->messages());
    }

    public function find(string $messageId): ?FakeDiscordMessage
    {
        return $this->messages[$messageId] ?? null;
    }

    public function add(FakeDiscordMessage $message): void
    {
        $this->messages[$message->id] = $message;
    }

    public function remove(string $messageId): void
    {
        unset($this->messages[$messageId]);
    }
}
