<?php

namespace Abdu1hanan\Relay\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatChannel extends Model
{
    protected $table = 'chat_channels';

    protected $fillable = [
        'name',
        'slug',
        'description',
        'visibility',
        'post_policy',
        'created_by',
        'is_archived',
    ];

    protected $casts = [
        'created_by' => 'integer',
        'is_archived' => 'boolean',
    ];

    public function permissions(): HasMany
    {
        return $this->hasMany(ChatChannelPermission::class, 'channel_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(ChatChannelMember::class, 'channel_id');
    }

    public function activeMembers(): HasMany
    {
        return $this->hasMany(ChatChannelMember::class, 'channel_id')->whereNull('left_at');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(ChatChannelRead::class, 'channel_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'channel_id');
    }
}
