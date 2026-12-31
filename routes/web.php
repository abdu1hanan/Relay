<?php

use Abdu1hanan\Relay\Http\Controllers\ChannelAdminController;
use Abdu1hanan\Relay\Http\Controllers\ChatController;
use Abdu1hanan\Relay\Http\Controllers\PresenceController;
use Abdu1hanan\Relay\Http\Controllers\ProfileController;
use Abdu1hanan\Relay\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ChatController::class, 'index'])->name('index');
Route::get('/bootstrap', [ChatController::class, 'bootstrap'])->name('bootstrap');

Route::prefix('presence')->name('presence.')->group(function () {
    Route::post('/heartbeat', [PresenceController::class, 'heartbeat'])->name('heartbeat');
    Route::post('/offline', [PresenceController::class, 'offline'])->name('offline');
    Route::post('/availability', [PresenceController::class, 'availability'])->name('availability');
    Route::post('/status', [PresenceController::class, 'status'])->name('status');
    Route::delete('/status', [PresenceController::class, 'clearStatus'])->name('status.clear');
    Route::post('/notifications', [PresenceController::class, 'notifications'])->name('notifications');
});

Route::post('/profile', [ProfileController::class, 'update'])->name('profile.update');
Route::post('/settings', [ProfileController::class, 'updateSettings'])->name('settings.update');
Route::get('/avatars/{userId}', [ProfileController::class, 'avatar'])->whereNumber('userId')->name('profile.avatar');
Route::post('/logout', [ProfileController::class, 'logout'])->name('logout');

Route::post('/workspace/switch', [WorkspaceController::class, 'switchWorkspace'])->name('workspace.switch');
Route::get('/invites', [WorkspaceController::class, 'invitesIndex'])->name('invites.index');
Route::post('/invites', [WorkspaceController::class, 'storeInvite'])->name('invites.store');
Route::delete('/invites/{invitation}', [WorkspaceController::class, 'revokeInvite'])->name('invites.revoke');

Route::get('/channels/browse', [ChatController::class, 'browseChannels'])->name('channels.browse');
Route::post('/channels/{channel}/join', [ChatController::class, 'joinChannel'])->name('channels.join');
Route::post('/channels/{channel}/leave', [ChatController::class, 'leaveChannel'])->name('channels.leave');
Route::get('/channels/{channel}/members', [ChatController::class, 'channelMembers'])->name('channels.members');
Route::post('/channels/{channel}/members/{userId}/role', [ChatController::class, 'updateChannelMemberRole'])->whereNumber('userId')->name('channels.members.role');
Route::get('/channels/{channel}/messages', [ChatController::class, 'channelMessages'])->name('channels.messages');
Route::get('/channels/{channel}/pins', [ChatController::class, 'channelPins'])->name('channels.pins');
Route::post('/channels/{channel}/messages', [ChatController::class, 'sendChannelMessage'])->name('channels.send');
Route::post('/channels/{channel}/read', [ChatController::class, 'markChannelRead'])->name('channels.read');
Route::post('/channels/{channel}/notifications', [ChatController::class, 'updateChannelNotifications'])->name('channels.notifications');

Route::get('/dms/{conversation}/messages', [ChatController::class, 'dmMessages'])->name('dms.messages');
Route::get('/dms/{conversation}/pins', [ChatController::class, 'dmPins'])->name('dms.pins');
Route::post('/dms/{conversation}/messages', [ChatController::class, 'sendDmMessage'])->name('dms.send');
Route::post('/dms/{conversation}/read', [ChatController::class, 'markDmRead'])->name('dms.read');
Route::post('/dms/{conversation}/notifications', [ChatController::class, 'updateDmNotifications'])->name('dms.notifications');
Route::post('/dms', [ChatController::class, 'startDm'])->name('dms.start');

Route::patch('/messages/{message}', [ChatController::class, 'updateMessage'])->name('messages.update');
Route::delete('/messages/{message}', [ChatController::class, 'deleteMessage'])->name('messages.destroy');
Route::post('/messages/{message}/pin', [ChatController::class, 'togglePin'])->name('messages.pin');
Route::post('/messages/{message}/reactions', [ChatController::class, 'toggleReaction'])->name('messages.reactions.toggle');
Route::get('/messages/{message}/replies', [ChatController::class, 'threadReplies'])->name('messages.replies.index');
Route::post('/messages/{message}/replies', [ChatController::class, 'sendThreadReply'])->name('messages.replies.store');
Route::post('/messages/{message}/forward', [ChatController::class, 'forwardMessage'])->name('messages.forward');
Route::post('/messages/{message}/unread', [ChatController::class, 'markMessageUnread'])->name('messages.unread');
Route::post('/messages/{message}/save', [ChatController::class, 'toggleSaveMessage'])->name('messages.save');
Route::post('/messages/{message}/reminders', [ChatController::class, 'storeReminder'])->name('messages.reminders.store');
Route::post('/messages/{message}/thread-subscription', [ChatController::class, 'toggleThreadSubscription'])->name('messages.thread_subscription');
Route::post('/messages/{message}/code-channel', [ChatController::class, 'createCodeChannelFromMessage'])->name('messages.code_channel');
Route::post('/messages/{message}/apps/{actionId}', [ChatController::class, 'executeAppAction'])->name('messages.apps.execute');

Route::get('/apps/actions', [ChatController::class, 'appActionsIndex'])->name('apps.index');
Route::get('/search', [ChatController::class, 'search'])->name('search');

Route::get('/saved', [ChatController::class, 'savedIndex'])->name('saved.index');
Route::get('/reminders', [ChatController::class, 'remindersIndex'])->name('reminders.index');
Route::post('/reminders/{reminder}/dismiss', [ChatController::class, 'dismissReminder'])->name('reminders.dismiss');
Route::delete('/reminders/{reminder}', [ChatController::class, 'deleteReminder'])->name('reminders.destroy');

Route::get('/drafts', [ChatController::class, 'draftsIndex'])->name('drafts.index');
Route::post('/drafts', [ChatController::class, 'storeDraft'])->name('drafts.store');
Route::patch('/drafts/{draft}', [ChatController::class, 'updateDraft'])->name('drafts.update');
Route::delete('/drafts/{draft}', [ChatController::class, 'deleteDraft'])->name('drafts.destroy');
Route::post('/drafts/{draft}/send', [ChatController::class, 'sendDraftNow'])->name('drafts.send');

Route::get('/users', [ChatController::class, 'eligibleUsers'])->name('users');

Route::prefix('admin/channels')->name('admin.channels.')->group(function () {
    Route::post('/', [ChannelAdminController::class, 'store'])->name('store');
    Route::patch('/{channel}', [ChannelAdminController::class, 'update'])->name('update');
    Route::post('/{channel}/archive', [ChannelAdminController::class, 'archive'])->name('archive');
    Route::put('/{channel}/permissions', [ChannelAdminController::class, 'updatePermissions'])->name('permissions');
});
