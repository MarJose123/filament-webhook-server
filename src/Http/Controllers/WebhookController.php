<?php

namespace Marjose123\FilamentWebhookServer\Http\Controllers;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Marjose123\FilamentWebhookServer\Models\FilamentWebhookServer;
use Symfony\Component\HttpFoundation\Response as ResponseAlias;
use Throwable;

class WebhookController extends BaseController
{
    public function create(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string'],
            'description' => ['required', 'string'],
            'url' => ['required', 'url', 'url:http,https'],
            'method' => ['required', 'string', 'in:get,post'],
            'model' => ['required', 'string'],
            'header' => $this->headerRules(),
            'header.*' => ['string', 'regex:/^[\x20\x09\x21-\x7E\x80-\xFF]*$/D'],
            'data_option' => ['required', 'string', 'in:all,summary,custom'],
            'verifySsl' => ['required', 'boolean'],
            'events' => ['required', 'array'],
            'events.*' => ['required', 'string', 'min:1', 'in:created,updated,deleted,restored,forceDeleted'],
        ]);
        $validated['header'] ??= [];
        $validated['header'] = $validated['header'] === [] ? [] : (object) $validated['header'];

        try {
            $webhook = FilamentWebhookServer::create($validated);

            return new JsonResponse([
                'message' => 'Webhook created!',
                'webhook_id' => $webhook->id,
            ], ResponseAlias::HTTP_CREATED);
        } catch (Throwable) {
            return new JsonResponse([
                'error' => [
                    'message' => 'Unable to create webhook.',
                ],
            ], ResponseAlias::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function get()
    {
        try {
            return new JsonResponse(FilamentWebhookServer::query()->get()->makeHidden('header'), ResponseAlias::HTTP_OK);
        } catch (Throwable) {
            return new JsonResponse([
                'error' => [
                    'message' => 'Unable to retrieve webhooks.',
                ],
            ], ResponseAlias::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string'],
            'description' => ['sometimes', 'required', 'string'],
            'url' => ['sometimes', 'required', 'url:http,https'],
            'method' => ['sometimes', 'required', 'string', 'in:get,post'],
            'model' => ['sometimes', 'required', 'string'],
            'header' => $this->headerRules(),
            'header.*' => ['string', 'regex:/^[\x20\x09\x21-\x7E\x80-\xFF]*$/D'],
            'data_option' => ['sometimes', 'required', 'string', 'in:all,summary,custom'],
            'verifySsl' => ['sometimes', 'required', 'boolean'],
            'events' => ['sometimes', 'required', 'array'],
            'events.*' => ['sometimes', 'required', 'string', 'min:1', 'in:created,updated,deleted,restored,forceDeleted'],
        ]);
        if (array_key_exists('header', $validated)) {
            $validated['header'] ??= [];
            $validated['header'] = $validated['header'] === [] ? [] : (object) $validated['header'];
        }

        try {
            $webhook = FilamentWebhookServer::findOrFail($id);
            $webhook->update($validated);

            return new JsonResponse(['message' => 'Webhook updated!'], ResponseAlias::HTTP_OK);
        } catch (Throwable) {
            return new JsonResponse([
                'error' => [
                    'message' => 'Unable to update webhook.',
                ],
            ], ResponseAlias::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function delete($id)
    {
        try {
            $webhook = FilamentWebhookServer::findOrFail($id);
            $webhook->delete();

            return new JsonResponse(['message' => 'Webhook deleted!'], ResponseAlias::HTTP_OK);
        } catch (Throwable) {
            return new JsonResponse([
                'error' => [
                    'message' => 'Unable to delete webhook.',
                ],
            ], ResponseAlias::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    private function headerRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'array',
            function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_array($value)) {
                    return;
                }

                foreach (array_keys($value) as $name) {
                    if (! preg_match('/^[a-zA-Z0-9\'`#$%&*+.^_|~!-]+$/D', (string) $name)) {
                        $fail("The {$attribute} field must contain valid HTTP header names.");

                        return;
                    }
                }
            },
        ];
    }
}
