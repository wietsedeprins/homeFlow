<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A QR code on an installation (ADR 0010). Only the hash of the token is searchable; the token is
 * kept encrypted so the sticker can be printed again. Nothing is mass assignable.
 *
 * @property string $id
 * @property string $asset_id
 * @property string $property_id
 * @property string $token_hash
 * @property string $token_encrypted Plain token after decryption (encrypted cast).
 * @property int $scan_count
 * @property Carbon|null $last_scanned_at
 * @property string|null $created_by_user_id
 * @property string|null $created_by_organization_id
 * @property Carbon $created_at
 * @property Carbon|null $revoked_at
 * @property string|null $revoked_by_user_id
 * @property-read Asset $asset
 */
class AssetQrCode extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @var list<string> */
    protected $hidden = ['token_hash', 'token_encrypted'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token_encrypted' => 'encrypted',
            'scan_count' => 'integer',
            'last_scanned_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function token(): string
    {
        return $this->token_encrypted;
    }

    public function url(): string
    {
        return route('qr.show', ['token' => $this->token()]);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('revoked_at');
    }

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }
}
