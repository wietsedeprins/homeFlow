<?php

namespace App\Domain\Assets\Actions;

use App\Domain\Access\PropertyAccess;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Property;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;

/**
 * Create and update installations. Authorization happens before this action (AssetPolicy).
 */
class SaveAsset
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $details  Validated by AssetRequest.
     * @param  array<array-key, mixed>  $fieldValues  Validated with the category's field rules.
     */
    public function create(User $actor, Property $property, AssetCategory $category, array $details, array $fieldValues): Asset
    {
        $organization = $this->access->actingOrganization($actor, $property);

        $asset = new Asset($details);
        $asset->property_id = $property->id;
        $asset->asset_category_id = $category->id;
        $asset->field_values = $category->castFieldValues($fieldValues);
        $asset->created_by_user_id = $actor->id;
        $asset->created_by_organization_id = $organization?->id;
        $asset->save();

        $this->audit->record(AuditEvent::ASSET_CREATED, $actor, $organization, $asset, [
            'property_id' => $property->id,
            'category' => $category->slug,
        ]);

        return $asset;
    }

    /**
     * @param  array<string, mixed>  $details  Validated by AssetRequest.
     * @param  array<array-key, mixed>  $fieldValues  Validated with the category's field rules.
     */
    public function update(User $actor, Asset $asset, AssetCategory $category, array $details, array $fieldValues): Asset
    {
        $asset->fill($details);
        $asset->asset_category_id = $category->id;
        $asset->field_values = $category->castFieldValues($fieldValues);
        $changed = array_keys($asset->getDirty());

        if ($changed !== []) {
            $asset->save();
            // Field names only, no values (serial numbers and descriptions can be personal).
            $this->audit->record(AuditEvent::ASSET_UPDATED, $actor, $this->access->actingOrganization($actor, $asset->property), $asset, [
                'property_id' => $asset->property_id,
                'fields' => $changed,
            ]);
        }

        return $asset;
    }
}
