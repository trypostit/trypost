<?php

declare(strict_types=1);

use App\Http\Controllers\Share\ChannelConnectionController;
use App\Http\Controllers\Share\ShareLinkController;
use App\Http\Controllers\Share\TelegramConnectionController;
use App\Http\Middleware\Share\IsolateSharePage;
use App\Models\ShareLink;
use Illuminate\Support\Facades\Route;

Route::prefix('share/{token}')
    ->where(['token' => ShareLink::TOKEN_PATTERN])
    ->middleware([IsolateSharePage::class, 'throttle:60,1'])
    ->group(function () {
        Route::get('/', [ShareLinkController::class, 'show'])->name('share.show');
        Route::get('connect/{platform}', [ChannelConnectionController::class, 'create'])->name('share.connect');
        Route::post('connect/{platform}', [ChannelConnectionController::class, 'store'])->middleware('throttle:10,1')->name('share.connect.store');
        Route::get('telegram/{nonce}', [TelegramConnectionController::class, 'show'])->name('share.telegram.show');
    });
