<?php

declare(strict_types=1);

use App\Http\Controllers\Share\ChannelConnectionController;
use App\Http\Controllers\Share\ShareLinkController;
use App\Models\ShareLink;
use Illuminate\Support\Facades\Route;

Route::prefix('share/{token}')
    ->where(['token' => ShareLink::TOKEN_PATTERN])
    ->group(function () {
        Route::get('/', [ShareLinkController::class, 'show'])->name('share.show');
        Route::get('connect/{platform}', [ChannelConnectionController::class, 'create'])->name('share.connect');
    });
