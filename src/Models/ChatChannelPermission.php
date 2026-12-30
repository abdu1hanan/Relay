<?php

namespace Abdu1hanan\Relay\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatChannelPermission extends Model
{
    protected $table = 'chat_channel_permissions';

    public $timestamps = false;

    protected $fillable = [
        'channel_id',
        'target_type',
        'target_id',
        'can_view',
        'can_post',
    ];

    protected $casts = [
        'channel_id' => 'integer',
        'target_id' => 'integer',
        'can_view' => 'boolean',
        'can_post' => 'boolean',
    ];

    public function channel(): BelongsTo
    {
        return $this->belongsTo(ChatChannel::class, 'channel_id');
    }
}
