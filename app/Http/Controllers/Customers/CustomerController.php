<?php

namespace App\Http\Controllers\Customers;

use App\Domain\Access\PropertyAccess;
use App\Domain\Customers\Actions\ArchiveCustomer;
use App\Domain\Customers\Actions\SaveCustomer;
use App\Domain\Customers\Enums\CustomerStatus;
use App\Domain\Customers\Enums\CustomerType;
use App\Domain\Organizations\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customers\CustomerRequest;
use App\Models\Customer;
use App\Models\OrganizationMember;
use App\Models\Property;
use App\Models\User;
use App\Support\Address\Country;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Customers of the current organization. Every query is scoped to the organization from the
 * context; route-bound customers of another organization get 404 through CustomerPolicy.
 */
class CustomerController extends Controller
{
    public function __construct(
        private readonly OrganizationContext $context,
        private readonly PropertyAccess $access,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Customer::class);
        $membership = $this->membership($request);

        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::enum(CustomerType::class)],
            'status' => ['nullable', Rule::enum(CustomerStatus::class)],
        ]);
        $status = $request->enum('status', CustomerStatus::class) ?? CustomerStatus::Active;
        $type = $request->enum('type', CustomerType::class);

        $customers = Customer::query()
            ->where('organization_id', $membership->organization_id)
            ->where('status', $status)
            ->when($type !== null, fn ($query) => $query->where('customer_type', $type))
            ->search($request->string('q')->toString())
            ->orderByRaw('lower(display_name)')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Customer $customer) => [
                'id' => $customer->id,
                'displayName' => $customer->display_name,
                'companyName' => $customer->company_name,
                'typeLabel' => $customer->customer_type->label(),
                'email' => $customer->email,
                'phone' => $customer->phone,
                'city' => $customer->city,
            ]);

        return Inertia::render('Customers/Index', [
            'customers' => $customers,
            'filters' => [
                'q' => $request->string('q')->toString(),
                'type' => $type->value ?? '',
                'status' => $status->value,
            ],
            'typeOptions' => CustomerType::options(),
            'can' => ['create' => Gate::allows('create', Customer::class)],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Customer::class);

        return Inertia::render('Customers/Form', [
            'customer' => null,
            ...$this->formOptions(),
        ]);
    }

    public function store(CustomerRequest $request, SaveCustomer $save): RedirectResponse
    {
        Gate::authorize('create', Customer::class);

        $customer = $save->create($this->membership($request), $request->details());

        return redirect()->route('customers.show', $customer)->with('success', 'De klant is aangemaakt.');
    }

    public function show(Request $request, Customer $customer): Response
    {
        Gate::authorize('view', $customer);
        $membership = $this->membership($request);

        // Only linked properties the organization can still access (a link never gives access).
        $properties = $this->access->sharedWith($membership)
            ->whereHas('customers', fn ($query) => $query->whereKey($customer->id))
            ->orderBy('name')
            ->get();

        $canUpdate = Gate::allows('update', $customer);
        $linkable = [];

        if ($canUpdate) {
            $linkable = array_values($this->access->sharedWith($membership)
                ->whereNotIn('properties.id', $properties->modelKeys())
                ->orderBy('name')
                ->limit(500)
                ->get()
                ->map(fn (Property $property) => [
                    'value' => $property->id,
                    'label' => "{$property->name} — {$property->addressLine()}",
                ])
                ->all());
        }

        return Inertia::render('Customers/Show', [
            'customer' => [
                ...$this->customerData($customer),
                'typeLabel' => $customer->customer_type->label(),
                'address' => $customer->addressLine(),
                'isArchived' => $customer->isArchived(),
                'archivedAt' => $customer->archived_at?->toIso8601String(),
            ],
            'properties' => array_values($properties->map(fn (Property $property) => [
                'id' => $property->id,
                'name' => $property->name,
                'address' => $property->addressLine(),
            ])->all()),
            'linkableProperties' => $linkable,
            'can' => [
                'update' => $canUpdate,
                'archive' => Gate::allows('archive', $customer),
                'restore' => Gate::allows('restore', $customer),
                'createProperty' => $canUpdate && $this->access->canRegisterFor($membership),
            ],
        ]);
    }

    public function edit(Customer $customer): Response
    {
        Gate::authorize('update', $customer);

        return Inertia::render('Customers/Form', [
            'customer' => $this->customerData($customer),
            ...$this->formOptions(),
        ]);
    }

    public function update(CustomerRequest $request, Customer $customer, SaveCustomer $save): RedirectResponse
    {
        Gate::authorize('update', $customer);

        $save->update($this->user($request), $customer, $request->details());

        return redirect()->route('customers.show', $customer)->with('success', 'De klant is bijgewerkt.');
    }

    public function archive(Request $request, Customer $customer, ArchiveCustomer $archive): RedirectResponse
    {
        Gate::authorize('archive', $customer);

        $archive->archive($this->user($request), $customer);

        return redirect()->route('customers.show', $customer)->with('success', 'De klant is gearchiveerd.');
    }

    public function restore(Request $request, Customer $customer, ArchiveCustomer $archive): RedirectResponse
    {
        Gate::authorize('restore', $customer);

        $archive->restore($this->user($request), $customer);

        return redirect()->route('customers.show', $customer)->with('success', 'De klant is hersteld.');
    }

    /**
     * @return array<string, string|null>
     */
    private function customerData(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'customer_type' => $customer->customer_type->value,
            'display_name' => $customer->display_name,
            'company_name' => $customer->company_name,
            'vat_number' => $customer->vat_number,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'street' => $customer->street,
            'house_number' => $customer->house_number,
            'unit' => $customer->unit,
            'postal_code' => $customer->postal_code,
            'city' => $customer->city,
            'country_code' => $customer->country_code,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'typeOptions' => CustomerType::options(),
            'countryOptions' => Country::options(),
        ];
    }

    private function membership(Request $request): OrganizationMember
    {
        $membership = $this->context->resolve($this->user($request));
        abort_if($membership === null, 403);

        return $membership;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
