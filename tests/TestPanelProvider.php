<?php

namespace Marjose123\FilamentWebhookServer\Tests;

use Filament\Panel;
use Filament\PanelProvider;
use Marjose123\FilamentWebhookServer\WebhookPlugin;

class TestPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('test')
            ->path('test')
            ->plugins([
                WebhookPlugin::make()->enableApiRoutes(),
            ]);
    }
}
