<?php

namespace Abdu1hanan\Relay\Events;

use Abdu1hanan\Relay\Models\ChatMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageReactionUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public ChatMessage $message,
        public array $reactions
    ) {
    }

    public function broadcastOn(): array
    {
        $prefix = (string) config('relay.broadcasting.channel_prefix', 'relay');

        if ($this->message->channel_id) {
            return [new PrivateChannel("{$prefix}.channel.{$this->message->channel_id}")];
        }

        if ($this->message->conversation_id) {
            return [new PrivateChannel("{$prefix}.dm.{$this->message->conversation_id}")];
        }

        return [];
    }

    public function broadcastAs(): string
    {
        return 'message.reaction.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'message_id' => $this->message->id,
            'reactions' => $this->reactions,
        ];
    }
}
