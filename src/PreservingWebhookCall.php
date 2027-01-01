<?php

namespace Marjose123\FilamentWebhookServer;

use Illuminate\Support\Str;
use Spatie\WebhookServer\Exceptions\InvalidBackoffStrategy;
use Spatie\WebhookServer\Exceptions\InvalidSigner;
use Spatie\WebhookServer\Exceptions\InvalidWebhookJob;
use Spatie\WebhookServer\WebhookCall;

class PreservingWebhookCall extends WebhookCall
{
    /**
     * @throws InvalidBackoffStrategy
     * @throws InvalidWebhookJob
     * @throws InvalidSigner
     */
    public static function create(): self
    {
        $config = config('webhook-server');
        $jobClass = $config['webhook_job'];

        return (new static)
            ->useJob($jobClass)
            ->uuid(Str::uuid())
            ->onQueue($config['queue'])
            ->onConnection($config['connection'] ?? null)
            ->useHttpVerb($config['http_verb'])
            ->maximumTries($config['tries'])
            ->useBackoffStrategy($config['backoff_strategy'])
            ->timeoutInSeconds($config['timeout_in_seconds'])
            ->signUsing($config['signer'])
            ->withHeaders($config['headers'])
            ->withTags($config['tags'])
            ->verifySsl($config['verify_ssl'])
            ->throwExceptionOnFailure($config['throw_exception_on_failure'])
            ->useProxy($config['proxy']);
    }

    public function withHeaders(array $headers): self
    {
        foreach ($headers as $name => $value) {
            // array_merge renumbers numeric keys, which are valid HTTP header names.
            $this->headers[$name] = $value;
        }

        return $this;
    }
}
