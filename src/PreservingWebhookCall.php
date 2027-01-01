<?php

namespace Marjose123\FilamentWebhookServer;

use Spatie\WebhookServer\WebhookCall;

class PreservingWebhookCall extends WebhookCall
{
    public function withHeaders(array $headers): self
    {
        foreach ($headers as $name => $value) {
            // array_merge renumbers numeric keys, which are valid HTTP header names.
            $this->headers[$name] = $value;
        }

        return $this;
    }
}
