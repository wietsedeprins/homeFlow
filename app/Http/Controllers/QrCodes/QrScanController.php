<?php

namespace App\Http\Controllers\QrCodes;

use App\Http\Controllers\Controller;
use App\Models\AssetQrCode;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public QR landing page (ADR 0010). Without login it shows only that this is a HomeFlow
 * installation and its category: no address, names, serial numbers or documents. Opening the
 * installation needs login and the normal policy check.
 */
class QrScanController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $code = $this->resolve($token);

        if ($code === null) {
            return $this->invalid($request);
        }

        // Privacy-friendly: only a counter and the last time, no IP address or device data.
        AssetQrCode::query()->whereKey($code->id)->update([
            'scan_count' => DB::raw('scan_count + 1'),
            'last_scanned_at' => now(),
        ]);

        return Inertia::render('QrCodes/Scan', [
            'valid' => true,
            'categoryName' => $code->asset->category->name,
            'openUrl' => route('qr.open', ['token' => $token]),
            'isLoggedIn' => $request->user() !== null,
        ])->toResponse($request);
    }

    /** Needs login (the login page brings the user back here) and access to the installation. */
    public function open(Request $request, string $token): Response|RedirectResponse
    {
        $code = $this->resolve($token);
        $user = $request->user();

        if ($code === null) {
            return $this->invalid($request);
        }

        if (! $user instanceof User || Gate::forUser($user)->denies('view', $code->asset)) {
            return Inertia::render('QrCodes/Scan', [
                'valid' => true,
                'noAccess' => true,
                'categoryName' => $code->asset->category->name,
                'openUrl' => null,
                'isLoggedIn' => true,
            ])->toResponse($request)->setStatusCode(403);
        }

        return redirect()->route('properties.assets.show', [$code->property_id, $code->asset_id]);
    }

    /** Active code of an installation that is in use on an active property, or null. */
    private function resolve(string $token): ?AssetQrCode
    {
        $code = AssetQrCode::query()
            ->with(['asset.category', 'asset.property'])
            ->where('token_hash', AssetQrCode::hashToken($token))
            ->active()
            ->first();

        if ($code === null || $code->asset->isArchived() || $code->asset->property->isArchived()) {
            return null;
        }

        return $code;
    }

    private function invalid(Request $request): Response
    {
        return Inertia::render('QrCodes/Scan', ['valid' => false])->toResponse($request)->setStatusCode(404);
    }
}
