<?php

namespace App\Http\Controllers\Assets;

use App\Domain\Access\PropertyAccess;
use App\Domain\Assets\Actions\ArchiveAsset;
use App\Domain\Assets\Actions\SaveAsset;
use App\Domain\Assets\Enums\AssetStatus;
use App\Domain\Documents\DocumentAccess;
use App\Domain\WorkOrders\WorkOrderAccess;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Maintenance\MaintenanceController;
use App\Http\Controllers\QrCodes\AssetQrCodeController;
use App\Http\Controllers\WorkOrders\WorkOrderController;
use App\Http\Requests\Assets\AssetRequest;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetCategoryField;
use App\Models\Document;
use App\Models\Property;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Installations of a property. Bound with scoped bindings, so an installation of another
 * property gives 404; access follows the property through AssetPolicy.
 */
class AssetController extends Controller
{
    public function create(Property $property): Response
    {
        Gate::authorize('create', [Asset::class, $property]);

        return Inertia::render('Assets/Form', [
            'property' => ['id' => $property->id, 'name' => $property->name],
            'asset' => null,
            ...$this->formOptions(null),
        ]);
    }

    public function store(AssetRequest $request, Property $property, SaveAsset $save): RedirectResponse
    {
        $category = $request->category();
        abort_if($category === null, 422);

        $asset = $save->create($this->user($request), $property, $category, $request->details(), $request->fieldValues());

        return redirect()->route('properties.assets.show', [$property, $asset])->with('success', 'De installatie is toegevoegd.');
    }

    public function show(Request $request, Property $property, Asset $asset, DocumentAccess $documents, PropertyAccess $access, WorkOrderAccess $workOrders): Response
    {
        Gate::authorize('view', $asset);
        $user = $this->user($request);

        $asset->load('category.fields');

        return Inertia::render('Assets/Show', [
            'property' => ['id' => $property->id, 'name' => $property->name, 'isArchived' => $property->isArchived()],
            'asset' => [
                'id' => $asset->id,
                'name' => $asset->name,
                'categoryName' => $asset->category->name,
                'description' => $asset->description,
                'brand' => $asset->brand,
                'model' => $asset->model,
                'serialNumber' => $asset->serial_number,
                'installationDate' => $asset->installation_date?->toDateString(),
                'warrantyUntil' => $asset->warranty_until?->toDateString(),
                'hasValidWarranty' => $asset->hasValidWarranty(),
                'statusLabel' => $asset->status->label(),
                'status' => $asset->status->value,
                'isArchived' => $asset->isArchived(),
                'archivedAt' => $asset->archived_at?->toIso8601String(),
                'fields' => array_values($asset->category->fields
                    ->map(fn (AssetCategoryField $field) => [
                        'label' => $field->label,
                        'value' => $field->display($asset->field_values[$field->field_key] ?? null),
                    ])
                    ->filter(fn (array $field) => $field['value'] !== null)
                    ->all()),
            ],
            'documents' => array_values($documents->visible($user, $property)
                ->where('asset_id', $asset->id)
                ->orderByRaw('archived_at is not null')
                ->orderByDesc('created_at')
                ->get()
                ->map(fn (Document $document) => $document->toSummary())
                ->all()),
            // The QR code (and its token) only for whoever may manage it.
            'qrCode' => Gate::allows('manageQrCode', $asset) ? AssetQrCodeController::summary($asset) : null,
            'maintenanceTasks' => MaintenanceController::openTasks($property, $asset),
            'workOrders' => WorkOrderController::forProperty($workOrders, $user, $property, $asset),
            'can' => [
                'createWorkOrder' => $workOrders->canCreate($user, $property) && ! $asset->isArchived(),
                'createMaintenancePlan' => $access->canEdit($user, $property) && ! $asset->isArchived(),
                'manageQrCode' => Gate::allows('manageQrCode', $asset),
                'issueQrCode' => Gate::allows('issueQrCode', $asset),
                'createDocument' => $access->canEdit($user, $property) && ! $asset->isArchived(),
                'update' => Gate::allows('update', $asset),
                'archive' => Gate::allows('archive', $asset),
                'restore' => Gate::allows('restore', $asset),
            ],
        ]);
    }

    public function edit(Property $property, Asset $asset): Response
    {
        Gate::authorize('update', $asset);

        return Inertia::render('Assets/Form', [
            'property' => ['id' => $property->id, 'name' => $property->name],
            'asset' => [
                'id' => $asset->id,
                'asset_category_id' => $asset->asset_category_id,
                'name' => $asset->name,
                'description' => $asset->description ?? '',
                'brand' => $asset->brand ?? '',
                'model' => $asset->model ?? '',
                'serial_number' => $asset->serial_number ?? '',
                'installation_date' => $asset->installation_date?->toDateString() ?? '',
                'warranty_until' => $asset->warranty_until?->toDateString() ?? '',
                'status' => $asset->status->value,
                'field_values' => $asset->field_values,
            ],
            ...$this->formOptions($asset),
        ]);
    }

    public function update(AssetRequest $request, Property $property, Asset $asset, SaveAsset $save): RedirectResponse
    {
        $category = $request->category();
        abort_if($category === null, 422);

        $save->update($this->user($request), $asset, $category, $request->details(), $request->fieldValues());

        return redirect()->route('properties.assets.show', [$property, $asset])->with('success', 'De installatie is bijgewerkt.');
    }

    public function archive(Request $request, Property $property, Asset $asset, ArchiveAsset $archive): RedirectResponse
    {
        Gate::authorize('archive', $asset);

        $archive->archive($this->user($request), $asset);

        return redirect()->route('properties.assets.show', [$property, $asset])->with('success', 'De installatie is gearchiveerd.');
    }

    public function restore(Request $request, Property $property, Asset $asset, ArchiveAsset $archive): RedirectResponse
    {
        Gate::authorize('restore', $asset);

        $archive->restore($this->user($request), $asset);

        return redirect()->route('properties.assets.show', [$property, $asset])->with('success', 'De installatie is hersteld.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(?Asset $asset): array
    {
        $categories = AssetCategory::query()
            ->with('fields')
            ->where(fn ($query) => $query->where('is_active', true)->when($asset !== null, fn ($q) => $q->orWhere('id', $asset?->asset_category_id)))
            ->orderBy('sort_order')
            ->get();

        return [
            'categories' => array_values($categories->map(fn (AssetCategory $category) => $category->toFormDefinition())->all()),
            'statusOptions' => AssetStatus::options(),
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
