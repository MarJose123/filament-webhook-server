<?php

declare(strict_types=1);

namespace Marjose123\FilamentWebhookServer\Concern;

use Closure;
use Illuminate\Support\Facades\Gate;

trait CanAuthorizePages
{
    protected ?Closure $authorizationCallback = null;

    protected ?string $manageWebhooksPagesGate = null;

    public function authorizePagesUsing(string $gate): static
    {
        $this->manageWebhooksPagesGate = $gate;

        return $this;
    }

    public function getManageWebhooksPagesGate(): ?string
    {
        return $this->manageWebhooksPagesGate;
    }

    public function authorizeUsing(Closure $callback): static
    {
        $this->authorizationCallback = $callback;

        return $this;
    }

    public function canAccessPages(): bool
    {
        $pageGate = $this->getManageWebhooksPagesGate();

        return ($this->authorizationCallback === null || ($this->authorizationCallback)())
            && ($pageGate === null || (Gate::has($pageGate) && Gate::allows($pageGate)));
    }
}
