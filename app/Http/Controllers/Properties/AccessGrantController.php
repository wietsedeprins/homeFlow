<?php

namespace App\Http\Controllers\Properties;

use App\Domain\Access\Actions\GrantOrganizationAccess;
use App\Domain\Access\Actions\RevokeAccessGrant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Properties\GrantAccessRequest;
use App\Models\Property;
use App\Models\PropertyAccessGrant;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AccessGrantController extends Controller
{
    public function store(GrantAccessRequest $request, Property $property, GrantOrganizationAccess $grantAccess): RedirectResponse
    {
        Gate::authorize('manageAccess', $property);

        $grant = $grantAccess->handle(
            $this->user($request),
            $property,
            $request->string('email')->toString(),
            $request->permission(),
            $request->expiresAt(),
        );

        return back()->with('success', "Uitnodiging om de woning te delen verstuurd naar {$grant->invited_email}.");
    }

    public function destroy(Request $request, Property $property, PropertyAccessGrant $accessGrant, RevokeAccessGrant $revoke): RedirectResponse
    {
        Gate::authorize('manageAccess', $property);

        $revoke->handle($this->user($request), $accessGrant);

        return back()->with('success', 'De toegang is ingetrokken.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
