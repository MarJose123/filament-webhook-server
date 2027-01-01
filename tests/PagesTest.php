<?php

declare(strict_types=1);

use Filament\Pages\Page;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Marjose123\FilamentWebhookServer\Models\FilamentWebhookServer;
use Marjose123\FilamentWebhookServer\Models\FilamentWebhookServerHistory;
use Marjose123\FilamentWebhookServer\Pages\WebhookHistory;
use Marjose123\FilamentWebhookServer\Pages\Webhooks;
use Marjose123\FilamentWebhookServer\WebhookPlugin;

class CustomWebhookManagementPage extends Page {}

class CustomWebhookHistoryPage extends Page {}

class CustomBuiltInWebhookManagementPage extends Webhooks {}

class CustomBuiltInWebhookHistoryPage extends WebhookHistory {}

class FilamentWebhookServerPageTestModel extends Model {}

function migrateWebhookHistoryTables(): void
{
    (require __DIR__.'/../database/migrations/create_filament-webhook-server_table.php.stub')->up();
    (require __DIR__.'/../database/migrations/create_filament_webhook_server_histories_table.php.stub')->up();
}

it('allows access to webhook pages by default without a configured Gate', function (): void {
    $plugin = WebhookPlugin::get();

    expect($plugin->getManageWebhooksPagesGate())->toBeNull()
        ->and(Webhooks::canAccess())->toBeTrue()
        ->and(WebhookHistory::canAccess())->toBeTrue();
});

it('uses the configured authorization callback for both webhook pages', function (): void {
    $plugin = WebhookPlugin::get();
    $plugin->authorizeUsing(fn (): bool => false);

    expect(Webhooks::canAccess())->toBeFalse()
        ->and(WebhookHistory::canAccess())->toBeFalse();

    $plugin->authorizeUsing(fn (): bool => true);

    expect(Webhooks::canAccess())->toBeTrue()
        ->and(WebhookHistory::canAccess())->toBeTrue();
});

it('uses the fluent page Gate for both webhook pages and composes it with the callback', function (): void {
    $plugin = WebhookPlugin::get();
    expect($plugin->authorizePagesUsing('manage-webhook-pages'))->toBe($plugin)
        ->and($plugin->getManageWebhooksPagesGate())->toBe('manage-webhook-pages');

    Gate::define('manage-webhook-pages', fn (?Authenticatable $user): bool => false);

    expect(Webhooks::canAccess())->toBeFalse()
        ->and(WebhookHistory::canAccess())->toBeFalse();

    Gate::define('manage-webhook-pages', fn (?Authenticatable $user): bool => true);
    expect(Webhooks::canAccess())->toBeTrue()
        ->and(WebhookHistory::canAccess())->toBeTrue();

    $plugin->authorizeUsing(fn (): bool => false);

    expect(Webhooks::canAccess())->toBeFalse()
        ->and(WebhookHistory::canAccess())->toBeFalse();
});

it('denies page access when the fluent page Gate is not defined', function (): void {
    WebhookPlugin::get()->authorizePagesUsing('undefined-webhook-pages');

    expect(Webhooks::canAccess())->toBeFalse()
        ->and(WebhookHistory::canAccess())->toBeFalse();
});

it('allows standalone custom replacement pages', function (): void {
    $plugin = WebhookPlugin::get();
    $plugin->customPageUsing(CustomWebhookManagementPage::class, CustomWebhookHistoryPage::class);

    expect($plugin->getWebhookPage())->toBe(CustomWebhookManagementPage::class)
        ->and($plugin->getWebhookHistoryPage())->toBe(CustomWebhookHistoryPage::class);
});

it('allows custom subclasses of built-in pages and applies the shared authorization policy', function (): void {
    $plugin = WebhookPlugin::get();
    $plugin->authorizePagesUsing('manage-webhook-pages');
    $plugin->customPageUsing(CustomBuiltInWebhookManagementPage::class, CustomBuiltInWebhookHistoryPage::class);

    expect($plugin->getWebhookPage())->toBe(CustomBuiltInWebhookManagementPage::class)
        ->and($plugin->getWebhookHistoryPage())->toBe(CustomBuiltInWebhookHistoryPage::class);

    Gate::define('manage-webhook-pages', fn (?Authenticatable $user): bool => false);

    expect(CustomBuiltInWebhookManagementPage::canAccess())->toBeFalse()
        ->and(CustomBuiltInWebhookHistoryPage::canAccess())->toBeFalse();

    Gate::define('manage-webhook-pages', fn (?Authenticatable $user): bool => true);

    expect(CustomBuiltInWebhookManagementPage::canAccess())->toBeTrue()
        ->and(CustomBuiltInWebhookHistoryPage::canAccess())->toBeTrue();

    $plugin->authorizeUsing(fn (): bool => false);

    expect(CustomBuiltInWebhookManagementPage::canAccess())->toBeFalse()
        ->and(CustomBuiltInWebhookHistoryPage::canAccess())->toBeFalse();
});

it('redirects from the history page when history is disabled', function (): void {
    Livewire::test(WebhookHistory::class)
        ->assertRedirect(Webhooks::getUrl());
});

it('redirects from the history page when logging is enabled without a client ID', function (array $queryParams): void {
    WebhookPlugin::get()->keepLogs();

    Livewire::withQueryParams($queryParams)
        ->test(WebhookHistory::class)
        ->assertRedirect(Webhooks::getUrl());
})->with([
    'missing client ID' => [[]],
    'empty client ID' => [['client_id' => '']],
]);

it('creates a webhook through the management form', function (): void {
    migrateWebhookHistoryTables();
    filament()->setServingStatus();
    WebhookPlugin::get()->includeModels([FilamentWebhookServerPageTestModel::class]);

    Livewire::test(Webhooks::class)
        ->fillForm([
            'name' => 'Form webhook',
            'description' => 'Created through Livewire',
            'url' => 'https://1.1.1.1/webhook',
            'method' => 'post',
            'model' => FilamentWebhookServerPageTestModel::class,
            'header' => [],
            'data_option' => 'summary',
            'events' => ['created'],
            'verifySsl' => true,
        ])
        ->call('create')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('filament_webhook_servers', [
        'name' => 'Form webhook',
        'url' => 'https://1.1.1.1/webhook',
        'model' => FilamentWebhookServerPageTestModel::class,
    ]);
});

it('accepts a private destination through the management form', function (): void {
    migrateWebhookHistoryTables();
    filament()->setServingStatus();
    WebhookPlugin::get()->includeModels([FilamentWebhookServerPageTestModel::class]);

    Livewire::test(Webhooks::class)
        ->fillForm([
            'name' => 'Private webhook',
            'description' => 'Private destination is accepted',
            'url' => 'http://127.0.0.1/admin',
            'method' => 'post',
            'model' => FilamentWebhookServerPageTestModel::class,
            'header' => [],
            'data_option' => 'summary',
            'events' => ['created'],
            'verifySsl' => true,
        ])
        ->call('create')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('filament_webhook_servers', [
        'name' => 'Private webhook',
        'url' => 'http://127.0.0.1/admin',
    ]);
});

it('rejects non-HTTP(S) URLs through the management form', function (): void {
    migrateWebhookHistoryTables();
    filament()->setServingStatus();
    WebhookPlugin::get()->includeModels([FilamentWebhookServerPageTestModel::class]);

    Livewire::test(Webhooks::class)
        ->fillForm([
            'name' => 'Invalid URL webhook',
            'description' => 'Should not be persisted',
            'url' => 'ftp://example.com/webhook',
            'method' => 'post',
            'model' => FilamentWebhookServerPageTestModel::class,
            'header' => [],
            'data_option' => 'summary',
            'events' => ['created'],
            'verifySsl' => true,
        ])
        ->call('create')
        ->assertHasErrors(['data.url']);

    $this->assertDatabaseCount('filament_webhook_servers', 0);
});

it('prunes histories older than 90 days and retains them after webhook deletion', function (): void {
    migrateWebhookHistoryTables();

    $webhook = FilamentWebhookServer::create([
        'name' => 'Example',
        'description' => 'History retention test',
        'url' => 'https://1.1.1.1/webhook',
        'method' => 'post',
        'model' => 'App\\Models\\Order',
        'data_option' => 'all',
        'verifySsl' => true,
        'events' => ['created'],
    ]);

    $oldHistory = new FilamentWebhookServerHistory([
        'webhook_client' => $webhook->id,
        'uuid' => 'history-older-than-90-days',
        'status_code' => 500,
        'attempt' => 3,
    ]);
    $oldHistory->created_at = now()->subDays(91);
    $oldHistory->save();

    $recentHistory = new FilamentWebhookServerHistory([
        'webhook_client' => $webhook->id,
        'uuid' => 'history-within-90-days',
        'status_code' => 200,
        'attempt' => 1,
    ]);
    $recentHistory->created_at = now()->subDays(89);
    $recentHistory->save();

    $webhook->delete();

    $this->artisan('filament-webhook-server:prune-history')->assertSuccessful();

    $this->assertDatabaseMissing('filament_webhook_server_histories', ['uuid' => 'history-older-than-90-days']);
    $this->assertDatabaseHas('filament_webhook_server_histories', [
        'uuid' => 'history-within-90-days',
        'webhook_client' => $webhook->id,
    ]);
});

it('schedules daily webhook history pruning', function (): void {
    $scheduledCommand = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains($event->command, 'filament-webhook-server:prune-history'));

    expect($scheduledCommand)->not->toBeNull();
});
