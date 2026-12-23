<?php

namespace App\Events;

use App\Models\Conversation;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Support\Collection;

/**
 * Tells open pages that a conversation has something new. The text itself is not sent: each page
 * asks the site for it, where membership and blocks are checked.
 */
class ChatChanged implements ShouldBroadcastNow
{
    /** Channels in one call: the live server refuses long requests */
    private const CHUNK = 50;

    /** @param Collection<int, string> $people */
    private function __construct(private int $conversationId, private Collection $people) {}

    /** After the response, so a live server that is slow or off never holds back or breaks sending. */
    public static function tell(Conversation $conversation): void
    {
        if (config('broadcasting.default') !== 'reverb') {
            return;
        }

        defer(fn () => $conversation->people()->chunk(self::CHUNK)
            ->each(fn ($people) => rescue(fn () => event(new self($conversation->id, $people)))));
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return $this->people->map(fn ($handle) => new PrivateChannel("user.{$handle}"))->values()->all();
    }

    public function broadcastAs(): string
    {
        return 'chat';
    }

    /** @return array<string, int> */
    public function broadcastWith(): array
    {
        return ['conversation' => $this->conversationId];
    }
}
