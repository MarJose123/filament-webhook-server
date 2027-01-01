<?php

namespace Marjose123\FilamentWebhookServer\Commands;

use Illuminate\Console\Command;
use Marjose123\FilamentWebhookServer\Models\FilamentWebhookServerHistory;

class PruneWebhookHistoryCommand extends Command
{
    protected $signature = 'filament-webhook-server:prune-history';

    protected $description = 'Delete webhook delivery history older than 90 days.';

    public function handle(): int
    {
        $deleted = FilamentWebhookServerHistory::query()
            ->where('created_at', '<', now()->subDays(90))
            ->delete();

        $this->components->info("Pruned {$deleted} webhook history records.");

        return self::SUCCESS;
    }
}
