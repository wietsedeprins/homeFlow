<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A limit of a plan (key from PlanLimit). A null limit_value means unlimited.
 *
 * @property string $id
 * @property string $plan_id
 * @property string $key
 * @property int|null $limit_value
 */
class PlanFeature extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['limit_value' => 'integer'];
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
