<?php

use Illuminate\Support\Facades\Route;
use Marjose123\FilamentWebhookServer\Http\Controllers\WebhookController;
use Marjose123\FilamentWebhookServer\WebhookPlugin;

$plugin = WebhookPlugin::get();

if ($plugin->isEnabled() && $plugin->isApiRoutesEnabled()) {
    Route::prefix('/webhook-server/api')->middleware($plugin->getApiRouteMiddleware())->group(function (): void {
        Route::get('/', [WebhookController::class, 'get']);
        Route::post('/', [WebhookController::class, 'create']);
        Route::patch('/{id}', [WebhookController::class, 'update']);
        Route::delete('/{id}', [WebhookController::class, 'delete']);
    });
}
