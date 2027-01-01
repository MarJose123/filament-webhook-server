<?php

namespace Marjose123\FilamentWebhookServer\Listeners;

use Exception;
use Marjose123\FilamentWebhookServer\Models\FilamentWebhookServerHistory;
use Marjose123\FilamentWebhookServer\WebhookPlugin;
use Spatie\WebhookServer\Events\FinalWebhookCallFailedEvent;

class WebhookFailedListener
{
    public function __construct() {}

    public function handle(FinalWebhookCallFailedEvent $event): void
    {
        if (WebhookPlugin::get()->canKeepLogs()) {
            try {
                FilamentWebhookServerHistory::create([
                    'webhook_client' => $event->meta['webhookClient'],
                    'uuid' => $event->uuid,
                    'status_code' => $event->response?->getStatusCode(),
                    'errorMessage' => $event->response?->getReasonPhrase() ?? 'Webhook delivery failed without an HTTP response.',
                    'errorType' => $event->errorType,
                    'attempt' => $event->attempt,
                ]);
            } catch (Exception $exception) {
                logger()->error('Failed to save webhook history: ', [
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }
}
