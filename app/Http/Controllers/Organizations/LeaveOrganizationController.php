<?php

namespace App\Http\Controllers\Organizations;

use App\Domain\Organizations\Actions\LeaveOrganization;
use App\Domain\Organizations\OrganizationContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LeaveOrganizationController extends Controller
{
    use ResolvesCurrentMembership;

    public function __invoke(Request $request, LeaveOrganization $leave, OrganizationContext $context): RedirectResponse
    {
        $membership = $this->currentMembership($request);
        $name = $membership->organization->name;

        $leave->handle($membership);

        $request->session()->forget(OrganizationContext::SESSION_KEY);
        $context->refresh();

        return redirect()->route('dashboard')->with('success', "Je hebt {$name} verlaten.");
    }
}
