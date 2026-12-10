<?php

namespace App\Domain\Billing\Actions;

use App\Domain\Access\PropertyAccess;
use App\Domain\Organizations\Enums\OrganizationPermission;
use App\Domain\WorkOrders\WorkOrderAccess;
use App\Models\Asset;
use App\Models\Customer;
use App\Models\OrganizationMember;
use App\Models\Property;
use App\Models\WorkOrder;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use RuntimeException;
use ZipArchive;

/**
 * Export of the organization's own data as a ZIP with CSV files (BILL-006, ADR 0014). Allowed in
 * every billing state, also read-only. Contains only what the organization may see today:
 * its customers, the properties shared with it, their installations and its work orders.
 * Document files are not included.
 */
class ExportOrganizationData
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly WorkOrderAccess $workOrders,
        private readonly AuditLogger $audit,
    ) {}

    /** Writes the ZIP to a temporary file and returns its path; the caller deletes it. */
    public function handle(OrganizationMember $actor): string
    {
        if (! $actor->isActive() || ! $actor->role->can(OrganizationPermission::ManageBilling)) {
            throw new AuthorizationException('Alleen een eigenaar of beheerder kan de gegevens exporteren.');
        }

        $organization = $actor->organization;
        $properties = $this->access->sharedWith($actor)->orderBy('name')->get()
            ->concat($this->access->archivedStewardedBy($actor)->orderBy('name')->get())
            ->unique('id')
            ->values();

        $customers = Customer::query()->where('organization_id', $organization->id)->orderBy('display_name')->get();
        $assets = Asset::query()->with(['category', 'property'])->whereIn('property_id', $properties->pluck('id'))->orderBy('name')->get();
        $workOrders = $this->workOrders->visibleFor($actor)->with('property')->orderBy('number')->get();

        $path = tempnam(sys_get_temp_dir(), 'homeflow-export-');

        if ($path === false) {
            throw new RuntimeException('Could not create a temporary file.');
        }

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the export.');
        }

        $zip->addFromString('klanten.csv', self::csv(
            ['Naam', 'Bedrijf', 'Btw-nummer', 'E-mail', 'Telefoon', 'Straat', 'Nummer', 'Bus', 'Postcode', 'Gemeente', 'Land', 'Status'],
            $customers->map(fn (Customer $c) => [
                $c->display_name, $c->company_name, $c->vat_number, $c->email, $c->phone, $c->street, $c->house_number,
                $c->unit, $c->postal_code, $c->city, $c->country_code, $c->isArchived() ? 'gearchiveerd' : 'actief',
            ]),
        ));
        $zip->addFromString('woningen.csv', self::csv(
            ['Naam', 'Straat', 'Nummer', 'Bus', 'Postcode', 'Gemeente', 'Land', 'Type', 'Bouwjaar', 'Gearchiveerd'],
            $properties->map(fn (Property $p) => [
                $p->name, $p->street, $p->house_number, $p->unit, $p->postal_code, $p->city, $p->country_code,
                $p->property_type->label(), $p->construction_year, $p->isArchived() ? 'ja' : 'nee',
            ]),
        ));
        $zip->addFromString('installaties.csv', self::csv(
            ['Woning', 'Categorie', 'Naam', 'Merk', 'Model', 'Serienummer', 'Installatiedatum', 'Garantie tot', 'Status', 'Gearchiveerd'],
            $assets->map(fn (Asset $a) => [
                $a->property->name, $a->category->name, $a->name, $a->brand, $a->model, $a->serial_number,
                $a->installation_date?->toDateString(), $a->warranty_until?->toDateString(), $a->status->label(), $a->isArchived() ? 'ja' : 'nee',
            ]),
        ));
        $zip->addFromString('werkorders.csv', self::csv(
            ['Nummer', 'Titel', 'Status', 'Prioriteit', 'Woning', 'Gepland op', 'Uitgevoerd op', 'Verslag'],
            $workOrders->map(fn (WorkOrder $w) => [
                $w->reference(), $w->title, $w->status->label(), $w->priority->label(), $w->property->name,
                $w->scheduled_on?->toDateString(), $w->completed_at?->toIso8601String(), $w->report,
            ]),
        ));
        $zip->close();

        // Counts only: the export itself holds personal data.
        $this->audit->record(AuditEvent::BILLING_EXPORT_DOWNLOADED, $actor->user, $organization, $organization, [
            'customers' => $customers->count(),
            'properties' => $properties->count(),
            'assets' => $assets->count(),
            'work_orders' => $workOrders->count(),
        ]);

        return $path;
    }

    /**
     * RFC 4180 CSV with a UTF-8 BOM (for Excel) and protection against formula injection.
     *
     * @param  list<string>  $header
     * @param  iterable<array<int, string|int|null>>  $rows
     */
    public static function csv(array $header, iterable $rows): string
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            throw new RuntimeException('Could not write CSV.');
        }

        fwrite($handle, "\u{FEFF}");
        fputcsv($handle, $header, ';', '"', '');

        foreach ($rows as $row) {
            fputcsv($handle, array_map(self::cell(...), $row), ';', '"', '');
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv === false ? '' : $csv;
    }

    private static function cell(string|int|null $value): string
    {
        $value = (string) $value;

        // A leading =, +, -, @, tab or CR makes spreadsheets run the cell as a formula.
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
