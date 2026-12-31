<?php

namespace Abdu1hanan\Relay\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PresenceUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $userId,
        public array $presence,
        public array $profile = []
    ) {
    }

    public function broadcastOn(): array
    {
        $prefix = (string) config('relay.broadcasting.channel_prefix', 'relay');

        return [new PresenceChannel("{$prefix}.presence")];
    }

    public function broadcastAs(): string
    {
        return 'presence.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'user_id' => $this->userId,
            'presence' => $this->presence,
            'profile' => $this->profile,
        ];
    }
}
