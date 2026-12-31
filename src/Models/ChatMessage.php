<?php

namespace Abdu1hanan\Relay\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChatMessage extends Model
{
    use SoftDeletes;

    protected $table = 'chat_messages';

    protected $fillable = [
        'channel_id',
        'conversation_id',
        'sender_id',
        'body',
        'mentions',
        'is_pinned',
        'pinned_by',
        'pinned_at',
        'edited_at',
    ];

    protected $casts = [
        'channel_id' => 'integer',
        'conversation_id' => 'integer',
        'sender_id' => 'integer',
        'mentions' => 'array',
        'is_pinned' => 'boolean',
        'pinned_by' => 'integer',
        'pinned_at' => 'datetime',
        'edited_at' => 'datetime',
    ];

    public function channel(): BelongsTo
    {
        return $this->belongsTo(ChatChannel::class, 'channel_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo((string) config('relay.user_model', 'App\\Models\\User'), 'sender_id');
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(ChatMessageReaction::class, 'message_id');
    }
}
