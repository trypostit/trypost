<?php

declare(strict_types=1);

use App\Http\Controllers\Webhooks\MetaWebhookController;
use App\Http\Controllers\Webhooks\TelegramWebhookController;
use App\Http\Middleware\EnsureInboxEnabled;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Uri;

Route::group([
    'domain' => Uri::of(config('app.webhook_url'))->host() ?? config('app.webhook_url'),
], function (): void {
    Route::post('telegram/webhook', [TelegramWebhookController::class, 'handle'])->name('telegram.webhook');

    Route::middleware(EnsureInboxEnabled::class)->withoutMiddleware('web')->group(function (): void {
        Route::get('webhooks/meta', [MetaWebhookController::class, 'verify'])->name('webhooks.meta.verify');
        Route::post('webhooks/meta', [MetaWebhookController::class, 'store'])->name('webhooks.meta');
    });
});
