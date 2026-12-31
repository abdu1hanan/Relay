<?php

namespace Abdu1hanan\Relay\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatDraft extends Model
{
    protected $table = 'chat_drafts';

    protected $fillable = [
        'user_id',
        'channel_id',
        'conversation_id',
        'body',
        'mentions',
        'status',
        'scheduled_at',
        'failed_at',
        'failure_reason',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'channel_id' => 'integer',
        'conversation_id' => 'integer',
        'mentions' => 'array',
        'scheduled_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    public function channel(): BelongsTo
    {
        return $this->belongsTo(ChatChannel::class, 'channel_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id');
    }
}
