<?php

namespace Abdu1hanan\Relay\Models;

use Illuminate\Database\Eloquent\Model;

class ChatUserPresence extends Model
{
    protected $table = 'chat_user_presences';

    protected $fillable = [
        'user_id',
        'availability',
        'is_manual_away',
        'display_name',
        'avatar_path',
        'status_text',
        'status_emoji',
        'status_expires_at',
        'notifications_paused_until',
        'preferences',
        'last_seen_at',
        'last_active_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'is_manual_away' => 'boolean',
        'status_expires_at' => 'datetime',
        'notifications_paused_until' => 'datetime',
        'preferences' => 'array',
        'last_seen_at' => 'datetime',
        'last_active_at' => 'datetime',
    ];
}
