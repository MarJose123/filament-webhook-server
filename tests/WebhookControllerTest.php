<?php

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;

it('creates a webhook with valid input', function (): void {
    Gate::define('manage-webhooks', fn (): bool => true);

    $this->actingAs(new class extends Authenticatable {}, 'sanctum');

    $migration = require __DIR__.'/../database/migrations/create_filament-webhook-server_table.php.stub';
    $migration->up();

    $payload = [
        'name' => 'Example',
        'description' => 'Test webhook',
        'url' => 'https://example.test/webhook',
        'method' => 'post',
        'model' => 'App\\Models\\Order',
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => ['created'],
    ];

    $response = $this->postJson('/webhook-server/api', $payload)->assertCreated();

    $this->assertDatabaseHas('filament_webhook_servers', [
        'id' => $response->json('webhook_id'),
        'name' => 'Example',
        'url' => 'https://example.test/webhook',
    ]);
});

it('rejects invalid webhook input without creating a record', function (): void {
    Gate::define('manage-webhooks', fn (): bool => true);

    $this->actingAs(new class extends Authenticatable {}, 'sanctum');

    $migration = require __DIR__.'/../database/migrations/create_filament-webhook-server_table.php.stub';
    $migration->up();

    $response = $this->postJson('/webhook-server/api', [
        'name' => 'Example',
        'description' => 'Test webhook',
        'url' => 'https://example.test/webhook',
        'method' => 'patch',
        'model' => 'App\\Models\\Order',
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => ['created'],
    ]);

    $response->assertUnprocessable()->assertJsonValidationErrors('method');
    $this->assertDatabaseCount('filament_webhook_servers', 0);
});
