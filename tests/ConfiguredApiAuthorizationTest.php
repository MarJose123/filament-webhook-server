<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Gate;
use Marjose123\FilamentWebhookServer\Pages\WebhookHistory;
use Marjose123\FilamentWebhookServer\Pages\Webhooks;
use Marjose123\FilamentWebhookServer\Tests\TestCase;
use Marjose123\FilamentWebhookServer\WebhookPlugin;

class ConfiguredApiAuthorizationTest extends TestCase
{
    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $app->instance(WebhookPlugin::class, (new WebhookPlugin)
            ->apiMiddlewareUsing(['can:custom-manage-webhooks', SubstituteBindings::class]));
    }

    public function test_custom_api_middleware_replaces_the_default_without_removing_required_middleware(): void
    {
        $plugin = WebhookPlugin::get();
        self::assertSame($plugin, $plugin->apiMiddlewareUsing([
            'can:custom-manage-webhooks',
            SubstituteBindings::class,
        ]));

        $route = app('router')->getRoutes()->match(Request::create('/webhook-server/api', 'GET'));

        self::assertContains('web', $route->gatherMiddleware());
        self::assertContains('auth:sanctum', $route->gatherMiddleware());
        self::assertContains('can:custom-manage-webhooks', $route->gatherMiddleware());
        self::assertNotContains('can:manage-webhooks', $route->gatherMiddleware());
        self::assertContains(SubstituteBindings::class, $route->gatherMiddleware());
    }

    public function test_custom_can_middleware_denies_undefined_abilities_and_allows_defined_abilities(): void
    {
        $plugin = WebhookPlugin::get();
        self::assertFalse(Gate::has('custom-manage-webhooks'));

        Gate::define('manage-webhooks', fn (): bool => true);
        $this->actingAs(new class extends Authenticatable {}, 'sanctum');

        $this->postJson('/webhook-server/api', [])->assertForbidden();

        Gate::define('custom-manage-webhooks', fn (): bool => true);

        $this->postJson('/webhook-server/api', [])->assertUnprocessable();
    }

    public function test_page_gate_is_independent_from_api_gate(): void
    {
        WebhookPlugin::get()->authorizePagesUsing('custom-manage-webhook-pages');
        Gate::define('custom-manage-webhook-pages', fn (?Authenticatable $user): bool => true);

        self::assertTrue(Webhooks::canAccess());
        self::assertTrue(WebhookHistory::canAccess());

        $this->actingAs(new class extends Authenticatable {}, 'sanctum');
        $this->postJson('/webhook-server/api', [])->assertForbidden();

        Gate::define('custom-manage-webhook-pages', fn (?Authenticatable $user): bool => false);
        Gate::define('custom-manage-webhooks', fn (): bool => true);

        self::assertFalse(Webhooks::canAccess());
        self::assertFalse(WebhookHistory::canAccess());
        $this->postJson('/webhook-server/api', [])->assertUnprocessable();
    }
}
