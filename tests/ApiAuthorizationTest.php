<?php

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;
use Marjose123\FilamentWebhookServer\Models\FilamentWebhookServer;

it('denies authenticated users without webhook management permission', function (): void {
    $this->actingAs(new class extends Authenticatable
    {
        protected $table = 'users';
    }, 'sanctum');

    $this->postJson('/webhook-server/api', [])->assertForbidden();
});

it('allows authorized users to reach the API', function (): void {
    Gate::define('manage-webhooks', fn (): bool => true);

    $this->actingAs(new class extends Authenticatable {}, 'sanctum');

    $this->postJson('/webhook-server/api', [])->assertUnprocessable();
});

it('does not return configured headers from the API', function (): void {
    Gate::define('manage-webhooks', fn (): bool => true);

    $this->actingAs(new class extends Authenticatable {}, 'sanctum');

    $migration = require __DIR__.'/../database/migrations/create_filament-webhook-server_table.php.stub';
    $migration->up();

    FilamentWebhookServer::create([
        'name' => 'Example',
        'description' => 'Test webhook',
        'url' => 'https://example.test/webhook',
        'method' => 'post',
        'model' => 'App\\Models\\Order',
        'header' => ['Authorization' => 'Bearer secret'],
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => ['created'],
    ]);

    $response = $this->getJson('/webhook-server/api')->assertOk();

    expect(array_key_exists('header', $response->json()[0]))->toBeFalse()
        ->and(json_encode($response->json()))->not->toContain('Bearer secret');
});
