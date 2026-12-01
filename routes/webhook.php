<?php

declare(strict_types=1);

use App\Http\Controllers\Webhooks\MetaDataDeletionController;
use App\Http\Controllers\Webhooks\MetaDeauthorizeController;
use App\Http\Controllers\Webhooks\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

Route::group([
    'domain' => parse_url(config('app.webhook_url'), PHP_URL_HOST) ?: config('app.webhook_url'),
], function () {
    Route::post('telegram/webhook', [TelegramWebhookController::class, 'handle'])->name('telegram.webhook');

    Route::post('meta/{app}/deauthorize', MetaDeauthorizeController::class)->name('meta.deauthorize');
    Route::post('meta/{app}/data-deletion', [MetaDataDeletionController::class, 'store'])->name('meta.data-deletion.store');
    Route::get('meta/data-deletion/{code}', [MetaDataDeletionController::class, 'show'])->name('meta.data-deletion.show');
});
