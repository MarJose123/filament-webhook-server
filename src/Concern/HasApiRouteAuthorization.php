<?php

declare(strict_types=1);

namespace Marjose123\FilamentWebhookServer\Concern;

trait HasApiRouteAuthorization
{
    /** @var array<int, string> */
    protected array $apiMiddleware = ['can:manage-webhooks'];

    /** @param array<int, string> $middleware */
    public function apiMiddlewareUsing(array $middleware): static
    {
        $this->apiMiddleware = $middleware;

        return $this;
    }

    /** @return array<int, string> */
    public function getApiRouteMiddleware(): array
    {
        return array_merge([
            'web',
            'auth:sanctum',
        ], $this->apiMiddleware);
    }
}
