<?php

namespace Abdu1hanan\Relay\Models;

use Illuminate\Database\Eloquent\Model;

class ChatInvitation extends Model
{
    protected $table = 'chat_invitations';

    protected $fillable = [
        'workspace_id',
        'invited_by',
        'email',
        'role',
        'channel_ids',
        'note',
        'token',
        'status',
        'expires_at',
        'accepted_at',
    ];

    protected $casts = [
        'invited_by' => 'integer',
        'channel_ids' => 'array',
        'expires_at' => 'datetime',
        'accepted_at' => 'datetime',
    ];
}
