<?php

declare(strict_types=1);

use App\Http\Controllers\Webhooks\MetaWebhookController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Uri;

/*
| Network deliveries signed by their sender (Meta). Registered
| outside the web group (bootstrap/app.php): no session row, no cookie and no
| CSRF check per delivery; the controllers check the signature instead.
*/
Route::group([
    'domain' => Uri::of(config('app.webhook_url'))->host() ?? config('app.webhook_url'),
], function () {
    Route::get('webhooks/meta', [MetaWebhookController::class, 'verify'])->name('webhooks.meta.verify');
    Route::post('webhooks/meta', [MetaWebhookController::class, 'store'])->name('webhooks.meta');
});
