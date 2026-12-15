<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Providers\AdminProviderPage;
use App\Domain\Providers\Exceptions\ProviderChangeRefused;
use App\Domain\Providers\ManageProviders;
use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProviderModelRequest;
use App\Http\Requests\Admin\ProviderRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → AI Providers (HLD A7 row 7, B5.5): Overview, Configuration and Monitoring. Saves answer
 * JSON and the page reloads its props afterwards; the key is write-only and never sent back.
 */
class ProviderController extends Controller
{
    public function __construct(private ManageProviders $manage) {}

    public function show(Request $request, AdminProviderPage $page): Response
    {
        $model = $request->query('model');

        return Inertia::render('admin/Providers', $page->props(
            is_string($request->query('tab')) ? $request->query('tab') : null,
            is_string($request->query('range')) ? $request->query('range') : null,
            is_numeric($model) ? (int) $model : null,
            is_string($request->query('per')) ? $request->query('per') : null,
        ));
    }

    public function storeProvider(ProviderRequest $request): JsonResponse
    {
        $this->manage->saveProvider($this->admin($request), null, $this->providerFields($request), $request->string('api_key')->value());

        return response()->json(['message' => 'Provider added.']);
    }

    public function updateProvider(ProviderRequest $request, AiProvider $provider): JsonResponse
    {
        $this->manage->saveProvider($this->admin($request), $provider, $this->providerFields($request), $request->string('api_key')->value());

        return response()->json(['message' => 'Provider saved.']);
    }

    public function storeModel(ProviderModelRequest $request): JsonResponse
    {
        return $this->attempt(function () use ($request): JsonResponse {
            $this->manage->saveModel($this->admin($request), null, $request->fields());

            return response()->json(['message' => 'Model added.']);
        });
    }

    public function updateModel(ProviderModelRequest $request, AiProviderModel $model): JsonResponse
    {
        return $this->attempt(function () use ($request, $model): JsonResponse {
            $this->manage->saveModel($this->admin($request), $model, $request->fields());

            return response()->json(['message' => 'Model saved.']);
        });
    }

    public function setProviderEnabled(Request $request, AiProvider $provider): JsonResponse
    {
        $enabled = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $this->manage->setProviderEnabled($this->admin($request), $provider, $enabled);

        return response()->json(['message' => $enabled ? 'Provider turned on.' : 'Provider turned off.']);
    }

    public function setModelEnabled(Request $request, AiProviderModel $model): JsonResponse
    {
        $enabled = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $this->manage->setModelEnabled($this->admin($request), $model, $enabled);

        return response()->json(['message' => $enabled ? 'Model turned on.' : 'Model turned off.']);
    }

    public function activateModel(Request $request, AiProviderModel $model): JsonResponse
    {
        return $this->attempt(function () use ($request, $model): JsonResponse {
            $this->manage->setActiveModel($this->admin($request), $model);

            return response()->json(['message' => 'This model now serves generations.']);
        });
    }

    /** One tiny real request; a failed test is a normal answer (ok: false), not a server error. */
    public function test(Request $request, AiProvider $provider): JsonResponse
    {
        return $this->attempt(function () use ($request, $provider): JsonResponse {
            $result = $this->manage->testConnection($this->admin($request), $provider);

            return response()->json([
                'ok' => $result->ok,
                'latency_ms' => $result->latencyMs,
                'message' => $result->ok
                    ? "Connection works ({$result->latencyMs} ms)."
                    : 'The test failed: '.($result->errorClass->value ?? 'unknown error').($result->httpStatus === null ? '' : " (HTTP {$result->httpStatus})").'.',
            ]);
        });
    }

    /**
     * @return array{label: string, priority: int, is_enabled: bool}
     */
    private function providerFields(ProviderRequest $request): array
    {
        return [
            'label' => trim($request->string('label')->value()),
            'priority' => $request->integer('priority'),
            'is_enabled' => $request->boolean('is_enabled'),
        ];
    }

    /** A refusal from the domain is a 422 with its readable message. */
    private function attempt(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (ProviderChangeRefused $refusal) {
            return response()->json(['message' => $refusal->getMessage()], 422);
        }
    }

    private function admin(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
