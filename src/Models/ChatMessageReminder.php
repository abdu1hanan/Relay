<?php

namespace Abdu1hanan\Relay\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatMessageReminder extends Model
{
    protected $table = 'chat_message_reminders';

    protected $fillable = [
        'user_id',
        'message_id',
        'remind_at',
        'notified_at',
        'dismissed_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'message_id' => 'integer',
        'remind_at' => 'datetime',
        'notified_at' => 'datetime',
        'dismissed_at' => 'datetime',
    ];

    public function message(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'message_id');
    }
}
