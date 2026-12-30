<?php

namespace Abdu1hanan\Relay\Console;

use Abdu1hanan\Relay\Services\ChatService;
use Illuminate\Console\Command;

class SendScheduledMessages extends Command
{
    protected $signature = 'relay:send-scheduled';

    protected $description = 'Dispatch due scheduled Relay messages';

    public function handle(ChatService $chat): int
    {
        $sent = $chat->dispatchDueScheduledMessages();
        $this->info("Dispatched {$sent} scheduled Relay message(s).");

        return self::SUCCESS;
    }
}
