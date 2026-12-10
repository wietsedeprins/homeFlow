<?php

namespace App\Domain\QrCodes\Actions;

use App\Domain\Access\PropertyAccess;
use App\Models\Asset;
use App\Models\AssetQrCode;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Create, renew and revoke the QR code of an installation (ADR 0010). Authorization: AssetPolicy.
 * The token is 32 bytes from a cryptographically secure generator, never derived from an id.
 */
class ManageQrCode
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    /** A new code; an existing active code is revoked first, so the old sticker stops working. */
    public function issue(User $actor, Asset $asset): AssetQrCode
    {
        return DB::transaction(function () use ($actor, $asset) {
            // Serializes concurrent requests for the same installation.
            Asset::query()->whereKey($asset->id)->lockForUpdate()->first();

            $previous = AssetQrCode::query()->where('asset_id', $asset->id)->active()->first();
            if ($previous !== null) {
                $this->revokeCode($actor, $previous, 'renewed');
            }

            $token = self::newToken();
            $organization = $this->access->actingOrganization($actor, $asset->property);

            $code = new AssetQrCode;
            $code->asset_id = $asset->id;
            $code->property_id = $asset->property_id;
            $code->token_hash = AssetQrCode::hashToken($token);
            $code->token_encrypted = $token;
            $code->created_by_user_id = $actor->id;
            $code->created_by_organization_id = $organization?->id;
            $code->save();

            // Never the token itself in the log.
            $this->audit->record(AuditEvent::QR_CODE_CREATED, $actor, $organization, $code, [
                'asset_id' => $asset->id,
                'property_id' => $asset->property_id,
                'renewed' => $previous !== null,
            ]);

            return $code;
        });
    }

    public function revoke(User $actor, Asset $asset): void
    {
        DB::transaction(function () use ($actor, $asset) {
            $code = AssetQrCode::query()->where('asset_id', $asset->id)->active()->lockForUpdate()->first();

            if ($code !== null) {
                $this->revokeCode($actor, $code, 'revoked');
            }
        });
    }

    /** 43 URL-safe characters (256 bits). */
    public static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private function revokeCode(User $actor, AssetQrCode $code, string $reason): void
    {
        $code->revoked_at = now();
        $code->revoked_by_user_id = $actor->id;
        $code->save();

        $this->audit->record(AuditEvent::QR_CODE_REVOKED, $actor, $this->access->actingOrganization($actor, $code->asset->property), $code, [
            'asset_id' => $code->asset_id,
            'property_id' => $code->property_id,
            'reason' => $reason,
        ]);
    }
}
