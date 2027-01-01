<?php

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Marjose123\FilamentWebhookServer\Listeners\WebhookFailedListener;
use Marjose123\FilamentWebhookServer\Listeners\WebhookSuccessListener;
use Marjose123\FilamentWebhookServer\Models\FilamentWebhookServer;
use Marjose123\FilamentWebhookServer\Observers\ModelObserver;
use Marjose123\FilamentWebhookServer\WebhookPlugin;
use Spatie\WebhookServer\CallWebhookJob;
use Spatie\WebhookServer\Events\FinalWebhookCallFailedEvent;
use Spatie\WebhookServer\Events\WebhookCallSucceededEvent;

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
        'url' => 'https://1.1.1.1/webhook',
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
        'url' => 'https://1.1.1.1/webhook',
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
        'url' => 'https://1.1.1.1/webhook',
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

it('records successful deliveries and final failures with HTTP responses', function (): void {
    migrateWebhookDeliveryTables();
    WebhookPlugin::get()->keepLogs();

    $success = new WebhookCallSucceededEvent(
        'post', 'https://example.test/webhook', [], [], ['webhookClient' => 42], [], 1,
        new Response(201), null, null, 'success-uuid', null,
    );
    $failure = new FinalWebhookCallFailedEvent(
        'post', 'https://example.test/webhook', [], [], ['webhookClient' => 42], [], 3,
        new Response(422, [], 'Unprocessable Entity'), 'ValidationException', 'Invalid payload', 'failure-uuid', null,
    );

    (new WebhookSuccessListener)->handle($success);
    (new WebhookFailedListener)->handle($failure);

    $this->assertDatabaseHas('filament_webhook_server_histories', [
        'webhook_client' => 42,
        'uuid' => 'success-uuid',
        'status_code' => 201,
        'errorMessage' => null,
        'errorType' => null,
        'attempt' => 1,
    ]);
    $this->assertDatabaseHas('filament_webhook_server_histories', [
        'webhook_client' => 42,
        'uuid' => 'failure-uuid',
        'status_code' => 422,
        'errorMessage' => 'Unprocessable Entity',
        'errorType' => 'ValidationException',
        'attempt' => 3,
    ]);
});

it('does not save success or failure history when logging is disabled', function (): void {
    migrateWebhookDeliveryTables();

    $success = new WebhookCallSucceededEvent(
        'post', 'https://example.test/webhook', [], [], ['webhookClient' => 42], [], 1,
        new Response(200), null, null, 'success-without-logs', null,
    );
    $failure = new FinalWebhookCallFailedEvent(
        'post', 'https://example.test/webhook', [], [], ['webhookClient' => 42], [], 3,
        new Response(500), 'RuntimeException', 'Failed', 'failure-without-logs', null,
    );

    (new WebhookSuccessListener)->handle($success);
    (new WebhookFailedListener)->handle($failure);

    $this->assertDatabaseCount('filament_webhook_server_histories', 0);
});

it('dispatches deliveries only after transaction commit', function (bool $commit, int $expectedRequests): void {
    migrateWebhookDeliveryTables();
    config()->set('queue.default', 'sync');

    $requests = [];
    $handler = HandlerStack::create(new MockHandler([new Response(200)]));
    $handler->push(Middleware::history($requests));

    app()->instance(Client::class, new Client(['handler' => $handler]));

    FilamentWebhookServer::create([
        'name' => 'Transaction webhook',
        'description' => 'Delivery waits for transaction outcome',
        'url' => 'https://1.1.1.1/webhook',
        'method' => 'post',
        'model' => class_basename(FilamentWebhookServerDeliveryTestModel::class),
        'header' => [],
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => ['created'],
    ]);

    DB::beginTransaction();
    (new ModelObserver)->created(new FilamentWebhookServerDeliveryTestModel);

    expect($requests)->toBeEmpty();

    if ($commit) {
        DB::commit();
    } else {
        DB::rollBack();
    }

    expect($requests)->toHaveCount($expectedRequests);
})->with([
    'commit' => [true, 1],
    'rollback' => [false, 0],
]);

it('matches webhook subscriptions stored with fully qualified model names', function (): void {
    migrateWebhookDeliveryTables();
    Queue::fake();

    FilamentWebhookServer::create([
        'name' => 'Namespaced model webhook',
        'description' => 'Test fully qualified model matching',
        'url' => 'https://1.1.1.1/webhook',
        'method' => 'post',
        'model' => FilamentWebhookServer::class,
        'header' => [],
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => ['created'],
    ]);

    (new ModelObserver)->created(new FilamentWebhookServer);

    Queue::assertPushed(CallWebhookJob::class);
});

it('delivers webhook requests to private and otherwise restricted destinations', function (string $url): void {
    migrateWebhookDeliveryTables();
    $requests = [];
    $handler = HandlerStack::create(new MockHandler([new Response(200)]));
    $handler->push(Middleware::history($requests));

    app()->instance(Client::class, new Client(['handler' => $handler]));
    Queue::fake();

    FilamentWebhookServer::create([
        'name' => 'Non-public destination',
        'description' => 'Private destinations are not restricted',
        'url' => $url,
        'method' => 'post',
        'model' => class_basename(FilamentWebhookServerDeliveryTestModel::class),
        'header' => [],
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => ['created'],
    ]);

    (new ModelObserver)->created(new FilamentWebhookServerDeliveryTestModel);
    Queue::pushed(CallWebhookJob::class)->first()->withFakeQueueInteractions()->handle();

    expect($requests)->toHaveCount(1);
})->with([
    'IPv4 loopback' => 'http://127.0.0.1/admin',
    'IPv4 shared' => 'http://100.64.0.1/admin',
    'IPv4 documentation' => 'http://203.0.113.1/admin',
    'IPv6 documentation' => 'http://[2001:db8::1]/admin',
    'DNS resolving to loopback' => 'http://localhost/admin',
]);

it('delivers to hostnames without checking DNS answers', function (): void {
    migrateWebhookDeliveryTables();
    $requests = [];
    $handler = HandlerStack::create(new MockHandler([new Response(200)]));
    $handler->push(Middleware::history($requests));

    app()->instance(Client::class, new Client(['handler' => $handler]));
    Queue::fake();

    FilamentWebhookServer::create([
        'name' => 'Mixed DNS answers',
        'description' => 'DNS answers are not checked',
        'url' => 'https://mixed-answer.example.test/webhook',
        'method' => 'post',
        'model' => class_basename(FilamentWebhookServerDeliveryTestModel::class),
        'header' => [],
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => ['created'],
    ]);

    (new ModelObserver)->created(new FilamentWebhookServerDeliveryTestModel);
    Queue::pushed(CallWebhookJob::class)->first()->withFakeQueueInteractions()->handle();

    expect($requests)->toHaveCount(1);
});

it('adds and removes the created_at history index idempotently', function (): void {
    migrateWebhookDeliveryTables();
    $tableName = 'filament_webhook_server_histories';
    $migration = require __DIR__.'/../database/migrations/add_created_at_index_to_filament_webhook_server_histories_table.php.stub';

    expect(Schema::hasIndex($tableName, ['created_at']))->toBeFalse();

    $migration->up();
    $migration->up();

    expect(Schema::hasIndex($tableName, ['created_at']))->toBeTrue()
        ->and(Schema::getIndexListing($tableName))->toContain('filament_webhook_server_histories_created_at_migration_index');

    $migration->down();
    $migration->down();

    expect(Schema::hasIndex($tableName, ['created_at']))->toBeFalse();
});

it('preserves a pre-existing conventional created_at index on rollback', function (): void {
    migrateWebhookDeliveryTables();
    $tableName = 'filament_webhook_server_histories';
    $existingIndexName = 'filament_webhook_server_histories_created_at_index';
    $migrationIndexName = 'filament_webhook_server_histories_created_at_migration_index';
    $migration = require __DIR__.'/../database/migrations/add_created_at_index_to_filament_webhook_server_histories_table.php.stub';

    Schema::table($tableName, function (Blueprint $table): void {
        $table->index('created_at');
    });

    $migration->up();
    $migration->down();

    expect(Schema::hasIndex($tableName, $existingIndexName))->toBeTrue()
        ->and(Schema::hasIndex($tableName, $migrationIndexName))->toBeFalse();
});

it('allows proxied hostname deliveries after URL policy removal', function (string $url, int $expectedRequests): void {
    migrateWebhookDeliveryTables();
    $requests = [];
    $handler = HandlerStack::create(new MockHandler([new Response(200)]));
    $handler->push(Middleware::history($requests));

    app()->instance(Client::class, new Client(['handler' => $handler]));
    Queue::fake();

    FilamentWebhookServer::create([
        'name' => 'Proxied hostname',
        'description' => 'Must not bypass DNS pinning',
        'url' => $url,
        'method' => 'post',
        'model' => class_basename(FilamentWebhookServerDeliveryTestModel::class),
        'header' => [],
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => ['created'],
    ]);

    (new ModelObserver)->created(new FilamentWebhookServerDeliveryTestModel);
    $job = Queue::pushed(CallWebhookJob::class)->first();
    $job->proxy = 'http://proxy.example.test:8080';
    $job->withFakeQueueInteractions()->handle();

    expect($requests)->toHaveCount($expectedRequests);
})->with([
    'hostname' => ['https://example.com/webhook', 1],
    'public IP literal' => ['https://1.1.1.1/webhook', 1],
]);

it('allows hostname deliveries with a Guzzle client proxy', function (): void {
    migrateWebhookDeliveryTables();
    $requests = [];
    $handler = HandlerStack::create(new MockHandler([new Response(200)]));
    $handler->push(Middleware::history($requests));

    app()->instance(Client::class, new Client([
        'handler' => $handler,
        'proxy' => 'http://proxy.example.test:8080',
    ]));
    Queue::fake();

    FilamentWebhookServer::create([
        'name' => 'Client-default proxy',
        'description' => 'Must not bypass DNS pinning',
        'url' => 'https://example.com/webhook',
        'method' => 'post',
        'model' => class_basename(FilamentWebhookServerDeliveryTestModel::class),
        'header' => [],
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => ['created'],
    ]);

    (new ModelObserver)->created(new FilamentWebhookServerDeliveryTestModel);
    Queue::pushed(CallWebhookJob::class)->first()->withFakeQueueInteractions()->handle();

    expect($requests)->toHaveCount(1);
});

it('allows hostname deliveries with an environment proxy', function (): void {
    $proxyVariables = ['https_proxy', 'HTTPS_PROXY', 'all_proxy', 'ALL_PROXY', 'no_proxy', 'NO_PROXY'];
    $environment = [];

    foreach ($proxyVariables as $name) {
        $environment[$name] = getenv($name, true);
        putenv($name);
    }

    try {
        putenv('all_proxy=http://proxy.example.test:8080');
        migrateWebhookDeliveryTables();
        $requests = [];
        $handler = HandlerStack::create(new MockHandler([new Response(200)]));
        $handler->push(Middleware::history($requests));

        app()->instance(Client::class, new Client(['handler' => $handler]));
        Queue::fake();

        FilamentWebhookServer::create([
            'name' => 'Environment proxy',
            'description' => 'Must not bypass DNS pinning',
            'url' => 'https://example.com/webhook',
            'method' => 'post',
            'model' => class_basename(FilamentWebhookServerDeliveryTestModel::class),
            'header' => [],
            'data_option' => 'all',
            'verifySsl' => true,
            'events' => ['created'],
        ]);

        (new ModelObserver)->created(new FilamentWebhookServerDeliveryTestModel);
        Queue::pushed(CallWebhookJob::class)->first()->withFakeQueueInteractions()->handle();

        expect($requests)->toHaveCount(1);
    } finally {
        foreach ($environment as $name => $value) {
            putenv($value === false ? $name : "{$name}={$value}");
        }
    }
});

it('allows hostname deliveries when only no_proxy is configured', function (): void {
    $proxyVariables = ['https_proxy', 'HTTPS_PROXY', 'all_proxy', 'ALL_PROXY', 'no_proxy', 'NO_PROXY'];
    $environment = [];

    foreach ($proxyVariables as $name) {
        $environment[$name] = getenv($name, true);
        putenv($name);
    }

    try {
        putenv('NO_PROXY=example.com');
        migrateWebhookDeliveryTables();
        $requests = [];
        $handler = HandlerStack::create(new MockHandler([new Response(200)]));
        $handler->push(Middleware::history($requests));

        app()->instance(Client::class, new Client(['handler' => $handler]));
        Queue::fake();

        FilamentWebhookServer::create([
            'name' => 'No proxy bypass list',
            'description' => 'A bypass list is not an active proxy',
            'url' => 'https://example.com/webhook',
            'method' => 'post',
            'model' => class_basename(FilamentWebhookServerDeliveryTestModel::class),
            'header' => [],
            'data_option' => 'all',
            'verifySsl' => true,
            'events' => ['created'],
        ]);

        (new ModelObserver)->created(new FilamentWebhookServerDeliveryTestModel);
        Queue::pushed(CallWebhookJob::class)->first()->withFakeQueueInteractions()->handle();

        expect($requests)->toHaveCount(1);
    } finally {
        foreach ($environment as $name => $value) {
            putenv($value === false ? $name : "{$name}={$value}");
        }
    }
});
