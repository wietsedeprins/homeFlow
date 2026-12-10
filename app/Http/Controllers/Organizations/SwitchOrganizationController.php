<?php

namespace App\Http\Controllers\Organizations;

use App\Domain\Organizations\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SwitchOrganizationController extends Controller
{
    use ResolvesCurrentMembership;

    public function __invoke(Request $request, Organization $organization, OrganizationContext $context): RedirectResponse
    {
        // 404 rather than 403: do not confirm that an organization the user is not in exists.
        abort_unless($context->switchTo($this->currentUser($request), $organization), 404);

        return redirect()->route('dashboard')->with('success', "Je werkt nu in {$organization->name}.");
    }
}
