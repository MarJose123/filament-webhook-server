# Send webhooks from your filament apps

[![Latest Version on Packagist](https://img.shields.io/packagist/v/marjose123/filament-webhook-server.svg?style=flat-square)](https://packagist.org/packages/marjose123/filament-webhook-server)
[![Total Downloads](https://img.shields.io/packagist/dt/marjose123/filament-webhook-server.svg?style=flat-square)](https://packagist.org/packages/marjose123/filament-webhook-server)

## Screenshots
![image1](.art/filament-webhook-server2.png)
![image2](.art/filament-webhook-server1.png)

This package adds Filament pages for managing webhook subscriptions and queues HTTP deliveries when selected Eloquent models change. Deliveries use [spatie/laravel-webhook-server](https://github.com/spatie/laravel-webhook-server).


## Installation

You can install the package via composer:

```bash
composer require marjose123/filament-webhook-server
```

You can publish and run the migrations with:

```bash
php artisan vendor:publish --tag="filament-webhook-server-migrations"
php artisan migrate
```

Register the plugin in your Filament panel:
```php
use Filament\Panel;
use Marjose123\FilamentWebhookServer\WebhookPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugins([
            WebhookPlugin::make()
                ->keepLogs()
                ->enableApiRoutes(),
        ]);
}
```

## Usage

Add the options below to the same `WebhookPlugin::make()` instance registered in your panel.

Models found under `app/Models` are discovered automatically and appear in the webhook form. Use `includeModels()` to add models outside that directory, and `excludedModels()` to omit discovered models:

```php
WebhookPlugin::make()
    ->includeModels([\App\Domain\Billing\Invoice::class])
    ->excludedModels([\App\Models\AuditRecord::class]);
```

The plugin registers its management pages in the panel. `keepLogs()` enables delivery history, and `polling(10)` refreshes the history table every 10 seconds. Other navigation options include `icon()`, `navigationGroup()`, and `sort()`.

The built-in `Webhooks` and `WebhookHistory` pages are open by default. Each page's `canAccess()` method applies the plugin's optional page Gate and authorization callback; if both are configured, both must allow access:

```php
WebhookPlugin::make()
    ->authorizePagesUsing('manage-webhook-pages')
    ->authorizeUsing(fn (): bool => auth()->user()?->isAdmin() ?? false);
```

Custom page classes passed to `customPageUsing()` do not need to extend a package base class. A standalone replacement page does not inherit the built-in pages' authorization, so implement its own access checks when needed.

The page Gate and API Gate are independent. API routes are disabled by default; when enabled, they always use `web` and `auth:sanctum` middleware and use `can:manage-webhooks` by default. The package defines that Gate as deny-by-default if the host application has not defined it. Define the Gate in your application to grant access:

```php
use App\Models\User;
use Illuminate\Support\Facades\Gate;

Gate::define('manage-webhooks', fn (User $user): bool => $user->isAdmin());
```

Use `authorizePagesUsing()` and/or `authorizeUsing()` to restrict the built-in pages. You can also replace the default API `can` middleware with another Gate and add middleware. Add these calls to the panel's plugin chain:

```php
WebhookPlugin::make()
    ->authorizePagesUsing('manage-webhook-pages')
    ->authorizeUsing(fn (): bool => auth()->user()?->isAdmin() ?? false)
    ->enableApiRoutes()
    ->apiMiddlewareUsing(['can:custom-manage-webhooks', 'throttle:api']);
```

`apiMiddlewareUsing()` replaces the default optional API middleware, including `can:manage-webhooks`, but cannot remove the required `web` or `auth:sanctum` middleware. An undefined custom ability denies access. `authorizePagesUsing()` sets the optional page Gate; if it is unset, pages remain open unless an authorization callback is configured. If a page Gate is set but not defined, page access is denied.

Define any custom Gate abilities used above in your application:

```php
use App\Models\User;
use Illuminate\Support\Facades\Gate;

Gate::define('custom-manage-webhooks', fn (User $user): bool => $user->isAdmin());
Gate::define('manage-webhook-pages', fn (User $user): bool => $user->isAdmin());
```

### API

Enable the API with `enableApiRoutes()`. Every endpoint requires a Sanctum-authenticated user and the configured API middleware. The routes are:

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/webhook-server/api` | List webhook subscriptions |
| `POST` | `/webhook-server/api` | Create a subscription |
| `PATCH` | `/webhook-server/api/{id}` | Update a subscription |
| `DELETE` | `/webhook-server/api/{id}` | Delete a subscription |

Create requests require `name`, `description`, `url`, `method`, `model`, `data_option`, `verifySsl`, and `events`. `method` must be `get` or `post`; `data_option` must be `summary`, `all`, or `custom`; events can be `created`, `updated`, `deleted`, `restored`, or `forceDeleted`. `header` is optional and accepts a map of header names to values. Updates accept the same fields optionally.

Example create body:

```json
{
  "name": "Order notifications",
  "description": "Notify the order service when an order is created",
  "url": "https://hooks.example.com/orders",
  "method": "post",
  "model": "App\\Models\\Order",
  "header": {
    "X-Source": "store"
  },
  "data_option": "summary",
  "verifySsl": true,
  "events": ["created"]
}
```

Webhook deliveries are queued after the model transaction commits. Configure an asynchronous Laravel queue connection and run a queue worker to send them in the background; the `sync` connection executes deliveries inline after commit.

The API and Filament form validate that `url` is a syntactically valid HTTP or HTTPS URL. This validation does not restrict the destination: private and internal services are still reachable, so only configure trusted destinations. Redirect behavior is determined by the configured HTTP client.

When webhook logging is enabled, history older than 90 days is pruned daily by the package scheduler. Run Laravel's scheduler (`schedule:run` from cron or `schedule:work`) for automatic cleanup. Deleting a webhook retains its history until the normal retention cleanup removes it.

## Webhook payload Structure

Each delivery sends a JSON array containing one event object. The `data` value depends on the subscription's selected data option: `summary` includes the model ID (or UUID) and timestamps, `all` includes the model's attributes, and `custom` uses the model's `toWebhookPayload()` method.

```json
[
  {
    "event": "created",
    "module": "Order",
    "triggered_at": "2023-01-18T05:07:37.748031Z",
    "data": {
      "id": 34,
      "created_at": "2023-01-18T05:07:37.000000Z",
      "updated_at": "2023-01-18T05:07:37.000000Z"
    }
  }
]
```

For `custom`, define `toWebhookPayload()` on the model. The package's `Webhookable` interface can be implemented to formalize that method's contract:

```php
use Illuminate\Database\Eloquent\Model;
use Marjose123\FilamentWebhookServer\Interface\Webhookable;

class Order extends Model implements Webhookable
{
    public function toWebhookPayload(): array
    {
        return ['order_number' => $this->order_number];
    }
}
```

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Please see [CONTRIBUTING](.github/CONTRIBUTING.md) for details.

## Security Vulnerabilities

Please review [our security policy](../../security/policy) on how to report security vulnerabilities.

## Credits

- [Marjose123](https://github.com/MarJose123)
- [All Contributors](../../contributors)

## License

The MIT License (MIT). Please see the [License File](LICENSE.md) for more information.
