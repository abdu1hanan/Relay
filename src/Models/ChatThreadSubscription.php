<?php

namespace Abdu1hanan\Relay\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatThreadSubscription extends Model
{
    protected $table = 'chat_thread_subscriptions';

    protected $fillable = [
        'message_id',
        'user_id',
        'is_subscribed',
    ];

    protected $casts = [
        'message_id' => 'integer',
        'user_id' => 'integer',
        'is_subscribed' => 'boolean',
    ];

    public function message(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'message_id');
    }
}
