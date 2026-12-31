<?php

namespace Abdu1hanan\Relay\Events;

use Abdu1hanan\Relay\Models\ChatMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ThreadReplyCreated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public ChatMessage $parent,
        public array $reply,
        public array $summary
    ) {
    }

    public function broadcastOn(): array
    {
        $prefix = (string) config('relay.broadcasting.channel_prefix', 'relay');

        if ($this->parent->channel_id) {
            return [new PrivateChannel("{$prefix}.channel.{$this->parent->channel_id}")];
        }

        if ($this->parent->conversation_id) {
            return [new PrivateChannel("{$prefix}.dm.{$this->parent->conversation_id}")];
        }

        return [];
    }

    public function broadcastAs(): string
    {
        return 'message.reply.created';
    }

    public function broadcastWith(): array
    {
        return [
            'parent_id' => $this->parent->id,
            'reply' => $this->reply,
            'reply_count' => $this->summary['reply_count'] ?? 0,
            'reply_participants' => $this->summary['reply_participants'] ?? [],
            'last_reply_at' => $this->summary['last_reply_at'] ?? null,
        ];
    }
}
