<?php

namespace Abdu1hanan\Relay\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatConversationPreference extends Model
{
    protected $table = 'chat_conversation_preferences';

    public const LEVEL_ALL = 'all';
    public const LEVEL_MENTIONS = 'mentions';
    public const LEVEL_MUTED = 'muted';

    public const LEVELS = [
        self::LEVEL_ALL,
        self::LEVEL_MENTIONS,
        self::LEVEL_MUTED,
    ];

    protected $fillable = [
        'user_id',
        'channel_id',
        'conversation_id',
        'notification_level',
        'muted_until',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'channel_id' => 'integer',
        'conversation_id' => 'integer',
        'muted_until' => 'datetime',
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
