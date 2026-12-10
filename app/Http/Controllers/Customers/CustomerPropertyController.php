<?php

namespace App\Http\Controllers\Customers;

use App\Domain\Customers\Actions\LinkCustomerProperty;
use App\Domain\Organizations\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CustomerPropertyController extends Controller
{
    public function __construct(private readonly OrganizationContext $context) {}

    public function store(Request $request, Customer $customer, LinkCustomerProperty $link): RedirectResponse
    {
        Gate::authorize('update', $customer);
        $request->validate(['property_id' => ['required', 'uuid']]);

        $property = $link->link($this->membership($request), $customer, $request->string('property_id')->toString());

        return back()->with('success', "{$property->name} is gekoppeld aan {$customer->display_name}.");
    }

    public function destroy(Request $request, Customer $customer, string $property, LinkCustomerProperty $link): RedirectResponse
    {
        Gate::authorize('update', $customer);

        $link->unlink($this->membership($request), $customer, $property);

        return back()->with('success', 'De koppeling is verwijderd.');
    }

    private function membership(Request $request): OrganizationMember
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $membership = $this->context->resolve($user);
        abort_if($membership === null, 403);

        return $membership;
    }
}
