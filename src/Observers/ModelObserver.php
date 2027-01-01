<?php

namespace Marjose123\FilamentWebhookServer\Observers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Marjose123\FilamentWebhookServer\HookJobProcess;
use Marjose123\FilamentWebhookServer\Models\FilamentWebhookServer;
use ReflectionClass as RC;

class ModelObserver
{
    public function created(Model $model): void
    {
        $module = ucfirst((new RC($model))->getShortName());
        /*
         * Search on the DB that want to receive webhook from this model
         */
        $search = FilamentWebhookServer::query()->whereJsonContains('events', ['created'])
            ->where(function (Builder $query) use ($module, $model): void {
                $query->where('model', '=', $module);
                $query->orWhere('model', '=', class_basename($model));
                $query->orWhere('model', '=', $model::class);
            })->get();
        /*
         * Send to Job Process
         */
        (new HookJobProcess($search, $model, 'created', $module))->send();
    }

    public function updated(Model $model): void
    {
        $module = ucfirst((new RC($model))->getShortName());
        /*
         * Search on the DB that want to receive webhook from this model
         */
        $search = FilamentWebhookServer::query()->whereJsonContains('events', ['updated'])
            ->where(function (Builder $query) use ($module, $model): void {
                $query->where('model', '=', $module);
                $query->orWhere('model', '=', class_basename($model));
                $query->orWhere('model', '=', $model::class);
            })->get();
        /*
         * Send to Job Process
         */
        (new HookJobProcess($search, $model, 'updated', $module))->send();
    }

    public function deleted(Model $model): void
    {
        $module = ucfirst((new RC($model))->getShortName());
        /*
         * Search on the DB that want to receive webhook from this model
         */
        $search = FilamentWebhookServer::query()->whereJsonContains('events', ['deleted'])
            ->where(function (Builder $query) use ($module, $model): void {
                $query->where('model', '=', $module);
                $query->orWhere('model', '=', class_basename($model));
                $query->orWhere('model', '=', $model::class);
            })->get();
        /*
         * Send to Job Process
         */
        (new HookJobProcess($search, $model, 'deleted', $module))->send();
    }

    public function restored(Model $model): void
    {
        $module = ucfirst((new RC($model))->getShortName());
        /*
         * Search on the DB that want to receive webhook from this model
         */
        $search = FilamentWebhookServer::query()->whereJsonContains('events', ['restored'])
            ->where(function (Builder $query) use ($module, $model): void {
                $query->where('model', '=', $module);
                $query->orWhere('model', '=', class_basename($model));
                $query->orWhere('model', '=', $model::class);
            })->get();
        /*
         * Send to Job Process
         */
        (new HookJobProcess($search, $model, 'restored', $module))->send();
    }

    public function forceDeleted(Model $model): void
    {
        $module = ucfirst((new RC($model))->getShortName());
        $search = FilamentWebhookServer::query()->whereJsonContains('events', ['forceDeleted'])
            ->where(function (Builder $query) use ($module, $model): void {
                $query->where('model', '=', $module);
                $query->orWhere('model', '=', class_basename($model));
                $query->orWhere('model', '=', $model::class);
            })->get();

        (new HookJobProcess($search, $model, 'forceDeleted', $module))->send();
    }
}
