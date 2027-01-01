<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Marjose123\FilamentWebhookServer\ApiResponseBuilder;

class FilamentWebhookPayloadTestModel extends Model
{
    public function toWebhookPayload(): array
    {
        return ['external_id' => 'order-123'];
    }
}

class FilamentWebhookPayloadPlainModel extends Model {}

it('builds summary payloads using the UUID when the model has no ID', function (): void {
    $model = new FilamentWebhookPayloadPlainModel;
    $model->setRawAttributes([
        'uuid' => 'order-uuid',
        'created_at' => '2025-03-01 10:00:00',
        'updated_at' => '2025-03-02 11:00:00',
    ]);

    $payload = ApiResponseBuilder::create()
        ->setModel($model)
        ->setDataOption('summary')
        ->setEvent('created')
        ->setModule('Order')
        ->generate();

    expect($payload->event)->toBe('created')
        ->and($payload->module)->toBe('Order')
        ->and($payload->data['id'])->toBe('order-uuid')
        ->and($payload->data['created_at']->toDateTimeString())->toBe('2025-03-01 10:00:00')
        ->and($payload->data['updated_at']->toDateTimeString())->toBe('2025-03-02 11:00:00');
});

it('builds all-data payloads from model attributes', function (): void {
    $model = new FilamentWebhookPayloadPlainModel;
    $model->setRawAttributes(['id' => 17, 'status' => 'paid']);

    $payload = ApiResponseBuilder::create()
        ->setModel($model)
        ->setDataOption('all')
        ->generate();

    expect($payload->data)->toEqual((object) ['id' => 17, 'status' => 'paid']);
});

it('uses custom payloads when available and an empty array when absent', function (): void {
    $customPayload = ApiResponseBuilder::create()
        ->setModel(new FilamentWebhookPayloadTestModel)
        ->setDataOption('custom')
        ->generate();
    $emptyPayload = ApiResponseBuilder::create()
        ->setModel(new FilamentWebhookPayloadPlainModel)
        ->setDataOption('custom')
        ->generate();

    expect($customPayload->data)->toEqual((object) ['external_id' => 'order-123'])
        ->and($emptyPayload->data)->toBe([]);
});
