<?php

namespace Abdu1hanan\Relay\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatSavedMessage extends Model
{
    protected $table = 'chat_saved_messages';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'message_id',
        'created_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'message_id' => 'integer',
        'created_at' => 'datetime',
    ];

    public function message(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'message_id');
    }
}
