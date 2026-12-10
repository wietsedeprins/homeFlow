<?php

namespace App\Models;

use App\Domain\Customers\Enums\CustomerStatus;
use App\Domain\Customers\Enums\CustomerType;
use App\Support\Search;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A customer of one organization (tenant data). organization_id is never mass assignable:
 * it is set from the current organization context by App\Domain\Customers\Actions\CreateCustomer.
 *
 * @property string $id
 * @property string $organization_id
 * @property CustomerType $customer_type
 * @property string $display_name
 * @property string|null $company_name
 * @property string|null $vat_number
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $street
 * @property string|null $house_number
 * @property string|null $unit
 * @property string|null $postal_code
 * @property string|null $city
 * @property string|null $country_code
 * @property CustomerStatus $status
 * @property string|null $created_by_user_id
 * @property Carbon $created_at
 * @property Carbon|null $archived_at
 * @property-read Organization $organization
 */
#[Fillable(['customer_type', 'display_name', 'company_name', 'vat_number', 'email', 'phone', 'street', 'house_number', 'unit', 'postal_code', 'city', 'country_code'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, HasUuids;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'customer_type' => CustomerType::class,
            'status' => CustomerStatus::class,
            'archived_at' => 'datetime',
        ];
    }

    public function isArchived(): bool
    {
        return $this->status === CustomerStatus::Archived;
    }

    public function addressLine(): ?string
    {
        if ($this->street === null) {
            return null;
        }

        $number = $this->unit === null ? $this->house_number : "{$this->house_number} bus {$this->unit}";

        return "{$this->street} {$number}, {$this->postal_code} {$this->city}";
    }

    /**
     * Free-text search on name, company, e-mail, phone and city.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $like = Search::containsPattern($term);

        $query->where(fn (Builder $q) => $q
            ->whereRaw('lower(display_name) like ?', [$like])
            ->orWhereRaw('lower(company_name) like ?', [$like])
            ->orWhereRaw('lower(email) like ?', [$like])
            ->orWhereRaw('lower(phone) like ?', [$like])
            ->orWhereRaw('lower(city) like ?', [$like])
        );
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsToMany<Property, $this> */
    public function properties(): BelongsToMany
    {
        return $this->belongsToMany(Property::class, 'customer_properties')->withTimestamps();
    }
}
