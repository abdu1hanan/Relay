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
        'parent_id',
        'forwarded_from_message_id',
        'sender_id',
        'body',
        'mentions',
        'forward_metadata',
        'is_pinned',
        'pinned_by',
        'pinned_at',
        'edited_at',
    ];

    protected $casts = [
        'channel_id' => 'integer',
        'conversation_id' => 'integer',
        'parent_id' => 'integer',
        'forwarded_from_message_id' => 'integer',
        'sender_id' => 'integer',
        'mentions' => 'array',
        'forward_metadata' => 'array',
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

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(ChatMessageReaction::class, 'message_id');
    }
}
