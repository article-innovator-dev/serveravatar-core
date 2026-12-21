<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Services\Central\PanelBranding;
use Illuminate\Http\JsonResponse;

class BrandingController extends Controller
{
    /**
     * The panel's branding, Central's where Central publishes it. `source` says which (`central` | `panel`).
     */
    public function index(PanelBranding $branding): JsonResponse
    {
        return response()->json(['branding' => $branding->all()]);
    }
}
