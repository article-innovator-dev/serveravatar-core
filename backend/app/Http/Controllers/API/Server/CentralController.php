<?php

namespace App\Http\Controllers\API\Server;

use App\Http\Controllers\Controller;
use App\Http\Requests\Central\UpdateCentralEntryRequest;
use App\Http\Resources\CentralStatusResource;
use App\Services\ActivityLogger;
use App\Services\Central\CentralBranding;
use App\Services\Central\CentralEntry;
use App\Services\Central\CentralUser;
use App\Services\Central\FrontendBrandingCache;
use App\Services\Server\CentralTokenManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Enable, disable and query the central-management connection.
 *
 * These endpoints are for the OSS admin's own settings UI — they require a
 * normal authenticated session (Sanctum). The central panel itself uses
 * the same token via `Authorization: Bearer` with the CentralSystemGuard.
 */
class CentralController extends Controller
{
    public function __construct(
        private CentralTokenManager $tokens,
    ) {}

    /**
     * Generate and store a new central token, replacing any existing one.
     */
    public function enable(Request $request, ActivityLogger $log): JsonResponse
    {
        $result = $this->tokens->enable();

        $log->log('central.connected');

        return response()->json([
            'central_token' => $result['central_token'],
            'message' => __('errors/central.enabled'),
        ], 201);
    }

    /**
     * Return the current connection status. Never returns the raw token.
     */
    public function status(CentralEntry $entry): JsonResponse
    {
        return response()->json([
            'central' => [
                ...CentralStatusResource::make($this->tokens->status())->resolve(),
                'entry_hidden' => $entry->hidden(),
            ],
        ]);
    }

    /**
     * Take the Central entry out of the sidebar, or put it back, for every administrator.
     */
    public function updateEntry(UpdateCentralEntryRequest $request, CentralEntry $entry): JsonResponse
    {
        $entry->hide($request->boolean('hidden'));

        return response()->json(['central' => ['entry_hidden' => $entry->hidden()]]);
    }

    /**
     * Revoke the current token.
     */
    public function disable(ActivityLogger $log, CentralBranding $branding, CentralUser $account, FrontendBrandingCache $interface): JsonResponse
    {
        $this->tokens->disable();

        // The panel's own branding again, at once: the interface keeps its copy for an hour otherwise.
        $branding->forget();
        $account->resetName();
        $interface->forget();

        $log->log('central.disconnected');

        return response()->json([
            'message' => __('errors/central.disabled'),
        ]);
    }
}
