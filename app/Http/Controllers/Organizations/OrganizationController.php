<?php

namespace App\Http\Controllers\Organizations;

use App\Domain\Organizations\Actions\CreateOrganization;
use App\Domain\Organizations\Actions\UpdateOrganization;
use App\Domain\Organizations\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\StoreOrganizationRequest;
use App\Http\Requests\Organizations\UpdateOrganizationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationController extends Controller
{
    use ResolvesCurrentMembership;

    public function create(): Response
    {
        return Inertia::render('Organizations/Create');
    }

    public function store(StoreOrganizationRequest $request, CreateOrganization $create, OrganizationContext $context): RedirectResponse
    {
        $user = $this->currentUser($request);
        $organization = $create->handle($user, $request->details());
        $context->switchTo($user, $organization);

        return redirect()->route('dashboard')->with('success', "Organisatie {$organization->name} is aangemaakt.");
    }

    public function edit(Request $request): Response
    {
        $membership = $this->currentMembership($request);
        $organization = $membership->organization;

        return Inertia::render('Organizations/Settings', [
            'organization' => [
                'name' => $organization->name,
                'legal_name' => $organization->legal_name,
                'vat_number' => $organization->vat_number,
                'country_code' => $organization->country_code,
            ],
            'canUpdate' => $membership->role->canUpdateOrganization(),
        ]);
    }

    public function update(UpdateOrganizationRequest $request, UpdateOrganization $update): RedirectResponse
    {
        $membership = $this->currentMembership($request);
        $update->handle($this->currentUser($request), $membership->organization, $request->details());

        return back()->with('success', 'De gegevens van de organisatie zijn bijgewerkt.');
    }
}
