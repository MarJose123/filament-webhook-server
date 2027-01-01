<?php

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;
use Marjose123\FilamentWebhookServer\Models\FilamentWebhookServer;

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

    expect(FilamentWebhookServer::find($response->json('webhook_id'))->header)->toBe([]);

    $this->assertDatabaseHas('filament_webhook_servers', [
        'id' => $response->json('webhook_id'),
        'name' => 'Example',
        'url' => 'https://example.test/webhook',
    ]);
});

it('updates an existing webhook with valid input', function (): void {
    Gate::define('manage-webhooks', fn (): bool => true);

    $this->actingAs(new class extends Authenticatable {}, 'sanctum');

    $migration = require __DIR__.'/../database/migrations/create_filament-webhook-server_table.php.stub';
    $migration->up();

    $webhook = FilamentWebhookServer::create([
        'name' => 'Example',
        'description' => 'Test webhook',
        'url' => 'https://example.test/webhook',
        'method' => 'post',
        'model' => 'App\\Models\\Order',
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => ['created'],
    ]);

    $this->patchJson('/webhook-server/api/'.$webhook->id, ['name' => 'Updated'])
        ->assertOk()
        ->assertJson(['message' => 'Webhook updated!']);

    expect($webhook->fresh()->name)->toBe('Updated')
        ->and($webhook->fresh()->url)->toBe('https://example.test/webhook');
});

it('rejects invalid webhook updates without changing the record', function (): void {
    Gate::define('manage-webhooks', fn (): bool => true);

    $this->actingAs(new class extends Authenticatable {}, 'sanctum');

    $migration = require __DIR__.'/../database/migrations/create_filament-webhook-server_table.php.stub';
    $migration->up();

    $webhook = FilamentWebhookServer::create([
        'name' => 'Example',
        'description' => 'Test webhook',
        'url' => 'https://example.test/webhook',
        'method' => 'post',
        'model' => 'App\\Models\\Order',
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => ['created'],
    ]);

    $this->patchJson('/webhook-server/api/'.$webhook->id, ['method' => 'patch'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('method');

    expect($webhook->fresh()->method)->toBe('post');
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

it('validates webhook headers as string values', function (): void {
    Gate::define('manage-webhooks', fn (): bool => true);

    $this->actingAs(new class extends Authenticatable {}, 'sanctum');

    $migration = require __DIR__.'/../database/migrations/create_filament-webhook-server_table.php.stub';
    $migration->up();

    $this->postJson('/webhook-server/api', [
        'name' => 'Example',
        'description' => 'Test webhook',
        'url' => 'https://example.test/webhook',
        'method' => 'post',
        'model' => 'App\\Models\\Order',
        'header' => ['Authorization' => ['Bearer secret']],
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => ['created'],
    ])->assertUnprocessable()->assertJsonValidationErrors('header.Authorization');

    $this->assertDatabaseCount('filament_webhook_servers', 0);
});

it('rejects malformed webhook header names and values', function (array $header, string $field): void {
    Gate::define('manage-webhooks', fn (): bool => true);

    $this->actingAs(new class extends Authenticatable {}, 'sanctum');

    $migration = require __DIR__.'/../database/migrations/create_filament-webhook-server_table.php.stub';
    $migration->up();

    $this->postJson('/webhook-server/api', [
        'name' => 'Example',
        'description' => 'Test webhook',
        'url' => 'https://example.test/webhook',
        'method' => 'post',
        'model' => 'App\\Models\\Order',
        'header' => $header,
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => ['created'],
    ])->assertUnprocessable()->assertJsonValidationErrors($field);

    $this->assertDatabaseCount('filament_webhook_servers', 0);
})->with([
    'invalid header name' => [['bad name' => 'value'], 'header'],
    'line break in header value' => [['Authorization' => "Bearer secret\r\nInjected: true"], 'header.Authorization'],
]);

it('accepts and stores numeric-only webhook header names as an object', function (): void {
    Gate::define('manage-webhooks', fn (): bool => true);

    $this->actingAs(new class extends Authenticatable {}, 'sanctum');

    $migration = require __DIR__.'/../database/migrations/create_filament-webhook-server_table.php.stub';
    $migration->up();

    $response = $this->postJson('/webhook-server/api', [
        'name' => 'Numeric header',
        'description' => 'Test numeric header name',
        'url' => 'https://example.test/webhook',
        'method' => 'post',
        'model' => 'App\\Models\\Order',
        'header' => (object) ['0' => 'value'],
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => ['created'],
    ])->assertCreated();

    $webhook = FilamentWebhookServer::find($response->json('webhook_id'));

    expect(json_decode($webhook->getRawOriginal('header')))->toEqual((object) ['0' => 'value']);
    expect($webhook->header)->toBe([0 => 'value']);
});
