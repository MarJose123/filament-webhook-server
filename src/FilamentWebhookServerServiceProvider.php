<?php

declare(strict_types=1);

namespace Marjose123\FilamentWebhookServer;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Marjose123\FilamentWebhookServer\Commands\PruneWebhookHistoryCommand;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class FilamentWebhookServerServiceProvider extends PackageServiceProvider
{
    public static string $name = 'filament-webhook-server';

    public function configurePackage(Package $package): void
    {
        $package->name(static::$name)
            ->hasTranslations()
            ->hasRoute('api')
            ->hasMigrations([
                'create_filament-webhook-server_table',
                'create_filament_webhook_server_histories_table',
                'add_created_at_index_to_filament_webhook_server_histories_table',
            ])
            ->hasViews();
    }

    public function boot(): void
    {
        parent::boot();

        $manageWebhooksGate = 'manage-webhooks';

        if (! Gate::has($manageWebhooksGate)) {
            Gate::define($manageWebhooksGate, fn (): bool => false);
        }

        $this->commands([PruneWebhookHistoryCommand::class]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('filament-webhook-server:prune-history')->daily();
        });
    }
}
