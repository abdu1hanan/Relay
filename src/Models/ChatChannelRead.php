<?php

namespace Abdu1hanan\Relay\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatChannelRead extends Model
{
    protected $table = 'chat_channel_reads';

    public $timestamps = false;

    protected $fillable = [
        'channel_id',
        'user_id',
        'last_read_at',
        'unread_from_message_id',
    ];

    protected $casts = [
        'channel_id' => 'integer',
        'user_id' => 'integer',
        'last_read_at' => 'datetime',
        'unread_from_message_id' => 'integer',
    ];

    public function channel(): BelongsTo
    {
        return $this->belongsTo(ChatChannel::class, 'channel_id');
    }
}
