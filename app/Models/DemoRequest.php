<?php

namespace App\Models;

use App\Domain\Marketing\Enums\Sector;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A demo request from the public marketing site (ADR 0018). Deleted automatically after the
 * retention period (homeflow.marketing.retention_days) by the scheduled `model:prune`.
 *
 * @property string $id
 * @property string $name
 * @property string $email
 * @property string $company
 * @property string|null $phone
 * @property Sector $sector
 * @property string|null $message
 * @property Carbon $created_at
 */
class DemoRequest extends Model
{
    use HasUuids, MassPrunable;

    /** @var list<string> */
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sector' => Sector::class,
        ];
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return DemoRequest::query()->where('created_at', '<', now()->subDays(config()->integer('homeflow.marketing.retention_days')));
    }
}
