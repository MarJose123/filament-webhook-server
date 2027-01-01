<?php

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Marjose123\FilamentWebhookServer\Listeners\WebhookFailedListener;
use Marjose123\FilamentWebhookServer\Models\FilamentWebhookServer;
use Marjose123\FilamentWebhookServer\Observers\ModelObserver;
use Marjose123\FilamentWebhookServer\WebhookPlugin;
use Spatie\WebhookServer\CallWebhookJob;
use Spatie\WebhookServer\Events\FinalWebhookCallFailedEvent;

class FilamentWebhookServerDeliveryTestModel extends Model {}

function migrateWebhookDeliveryTables(): void
{
    config()->set('webhook-server', require __DIR__.'/../vendor/spatie/laravel-webhook-server/config/webhook-server.php');
    (require __DIR__.'/../database/migrations/create_filament-webhook-server_table.php.stub')->up();
    (require __DIR__.'/../database/migrations/create_filament_webhook_server_histories_table.php.stub')->up();
}

function mockWebhookHttpClient(): void
{
    app()->instance(Client::class, new Client([
        'handler' => HandlerStack::create(new MockHandler([new Response(200)])),
    ]));
}

it('queues an API-created webhook with no headers', function (): void {
    migrateWebhookDeliveryTables();
    mockWebhookHttpClient();
    Queue::fake();
    Gate::define('manage-webhooks', fn (): bool => true);
    $this->actingAs(new class extends Authenticatable {}, 'sanctum');

    $this->postJson('/webhook-server/api', [
        'name' => 'Headerless',
        'description' => 'Headerless API webhook',
        'url' => 'https://example.test/webhook',
        'method' => 'post',
        'model' => class_basename(FilamentWebhookServerDeliveryTestModel::class),
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => ['created'],
    ])->assertCreated();

    (new ModelObserver)->created(new FilamentWebhookServerDeliveryTestModel);

    Queue::assertPushed(CallWebhookJob::class, fn (CallWebhookJob $job): bool => $job->headers['Content-Type'] === 'application/json');
});

it('preserves numeric-only header names through storage and queueing', function (): void {
    migrateWebhookDeliveryTables();
    $requests = [];
    $handler = HandlerStack::create(new MockHandler([new Response(200)]));
    $handler->push(Middleware::history($requests));

    app()->instance(Client::class, new Client(['handler' => $handler]));
    Queue::fake();
    Gate::define('manage-webhooks', fn (): bool => true);
    $this->actingAs(new class extends Authenticatable {}, 'sanctum');

    $response = $this->postJson('/webhook-server/api', [
        'name' => 'Numeric headers',
        'description' => 'Numeric header names',
        'url' => 'https://example.test/webhook',
        'method' => 'post',
        'model' => class_basename(FilamentWebhookServerDeliveryTestModel::class),
        'header' => (object) ['0' => 'zero', '7' => 'seven'],
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => ['created'],
    ])->assertCreated();

    $webhook = FilamentWebhookServer::find($response->json('webhook_id'));

    expect(json_decode($webhook->getRawOriginal('header')))->toEqual((object) ['0' => 'zero', '7' => 'seven']);

    (new ModelObserver)->created(new FilamentWebhookServerDeliveryTestModel);

    Queue::assertPushed(CallWebhookJob::class, fn (CallWebhookJob $job): bool => $job->headers[0] === 'zero' && ($job->headers[7] ?? null) === 'seven');

    $job = Queue::pushed(CallWebhookJob::class)->first();
    $job->withFakeQueueInteractions()->handle();

    expect($requests)->toHaveCount(1);
    expect($requests[0]['request']->getHeader('0'))->toBe(['zero']);
    expect($requests[0]['request']->getHeader('7'))->toBe(['seven']);
});

it('queues webhook deliveries after commit for each supported model event', function (string $callback, string $event): void {
    migrateWebhookDeliveryTables();
    mockWebhookHttpClient();
    Queue::fake();

    FilamentWebhookServer::create([
        'name' => 'Event webhook',
        'description' => 'Test model event',
        'url' => 'https://example.test/webhook',
        'method' => 'post',
        'model' => class_basename(FilamentWebhookServerDeliveryTestModel::class),
        'header' => [],
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => [$event],
    ]);

    (new ModelObserver)->{$callback}(new FilamentWebhookServerDeliveryTestModel);

    Queue::assertPushed(CallWebhookJob::class, fn (CallWebhookJob $job): bool => $job->afterCommit === true && $job->tries === 3);
})->with([
    'created' => ['created', 'created'],
    'updated' => ['updated', 'updated'],
    'deleted' => ['deleted', 'deleted'],
    'restored' => ['restored', 'restored'],
    'force deleted' => ['forceDeleted', 'forceDeleted'],
]);

it('records final webhook failures that have no HTTP response', function (): void {
    migrateWebhookDeliveryTables();
    WebhookPlugin::get()->keepLogs();

    $event = new FinalWebhookCallFailedEvent(
        'post',
        'https://example.test/webhook?api_key=SECRET',
        [],
        [],
        ['webhookClient' => 42],
        [],
        3,
        null,
        ConnectException::class,
        'Connection refused for https://example.test/webhook?api_key=SECRET',
        'delivery-uuid',
        null,
    );

    (new WebhookFailedListener)->handle($event);

    $this->assertDatabaseHas('filament_webhook_server_histories', [
        'webhook_client' => 42,
        'uuid' => 'delivery-uuid',
        'status_code' => null,
        'errorMessage' => 'Webhook delivery failed without an HTTP response.',
        'errorType' => ConnectException::class,
        'attempt' => 3,
    ]);
});
