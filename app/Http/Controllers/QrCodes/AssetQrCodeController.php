<?php

namespace App\Http\Controllers\QrCodes;

use App\Domain\QrCodes\Actions\ManageQrCode;
use App\Domain\QrCodes\QrCodeImage;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetQrCode;
use App\Models\Property;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The QR code of an installation, for whoever may edit the property (AssetPolicy). Scoped
 * bindings: an installation of another property gives 404.
 */
class AssetQrCodeController extends Controller
{
    public function store(Request $request, Property $property, Asset $asset, ManageQrCode $manage): RedirectResponse
    {
        Gate::authorize('issueQrCode', $asset);

        $renewed = $asset->activeQrCode()->exists();
        $manage->issue($this->user($request), $asset);

        return redirect()->route('properties.assets.show', [$property, $asset])
            ->with('success', $renewed ? 'Er is een nieuwe QR-code gemaakt. De oude werkt niet meer.' : 'De QR-code is aangemaakt.');
    }

    public function destroy(Request $request, Property $property, Asset $asset, ManageQrCode $manage): RedirectResponse
    {
        Gate::authorize('manageQrCode', $asset);

        $manage->revoke($this->user($request), $asset);

        return redirect()->route('properties.assets.show', [$property, $asset])->with('success', 'De QR-code is ingetrokken en werkt niet meer.');
    }

    public function svg(Property $property, Asset $asset): HttpResponse
    {
        Gate::authorize('manageQrCode', $asset);
        $code = $this->activeCode($asset);

        return response(QrCodeImage::svg($code->url(), 1024), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="qr-'.Str::slug($asset->name).'.svg"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function print(Property $property, Asset $asset): Response
    {
        Gate::authorize('manageQrCode', $asset);
        $code = $this->activeCode($asset);
        $asset->load('category');

        return Inertia::render('QrCodes/Print', [
            'property' => ['id' => $property->id],
            'asset' => ['id' => $asset->id, 'name' => $asset->name, 'categoryName' => $asset->category->name],
            'qr' => ['image' => QrCodeImage::dataUri($code->url(), 640)],
        ]);
    }

    /**
     * For the installation page (only for users allowed to manage it).
     *
     * @return array<string, mixed>|null
     */
    public static function summary(Asset $asset): ?array
    {
        $code = $asset->activeQrCode;

        return $code === null ? null : [
            'image' => QrCodeImage::dataUri($code->url()),
            'url' => $code->url(),
            'createdAt' => $code->created_at->toIso8601String(),
            'scanCount' => $code->scan_count,
            'lastScannedAt' => $code->last_scanned_at?->toIso8601String(),
        ];
    }

    private function activeCode(Asset $asset): AssetQrCode
    {
        $code = $asset->activeQrCode;
        abort_if($code === null, 404);

        return $code;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
