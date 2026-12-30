<?php

use Abdu1hanan\Relay\Http\Controllers\ChannelAdminController;
use Abdu1hanan\Relay\Http\Controllers\ChatController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ChatController::class, 'index'])->name('index');
Route::get('/bootstrap', [ChatController::class, 'bootstrap'])->name('bootstrap');

Route::get('/channels/{channel}/messages', [ChatController::class, 'channelMessages'])->name('channels.messages');
Route::post('/channels/{channel}/messages', [ChatController::class, 'sendChannelMessage'])->name('channels.send');
Route::post('/channels/{channel}/read', [ChatController::class, 'markChannelRead'])->name('channels.read');

Route::get('/dms/{conversation}/messages', [ChatController::class, 'dmMessages'])->name('dms.messages');
Route::post('/dms/{conversation}/messages', [ChatController::class, 'sendDmMessage'])->name('dms.send');
Route::post('/dms/{conversation}/read', [ChatController::class, 'markDmRead'])->name('dms.read');
Route::post('/dms', [ChatController::class, 'startDm'])->name('dms.start');

Route::get('/users', [ChatController::class, 'eligibleUsers'])->name('users');

Route::prefix('admin/channels')->name('admin.channels.')->group(function () {
    Route::post('/', [ChannelAdminController::class, 'store'])->name('store');
    Route::patch('/{channel}', [ChannelAdminController::class, 'update'])->name('update');
    Route::post('/{channel}/archive', [ChannelAdminController::class, 'archive'])->name('archive');
    Route::put('/{channel}/permissions', [ChannelAdminController::class, 'updatePermissions'])->name('permissions');
});
