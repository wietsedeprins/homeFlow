<?php

namespace App\Http\Controllers\Home;

use App\Domain\Properties\Actions\AcceptPropertyInvitation;
use App\Domain\Properties\Actions\DeclinePropertyInvitation;
use App\Http\Controllers\Controller;
use App\Models\PropertyInvitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Accept or decline a property invitation from the Home dashboard. Only invitations that are open
 * for the user's verified e-mail address are found; every other id answers 404.
 */
class HomeInvitationController extends Controller
{
    public function accept(Request $request, string $invitation, AcceptPropertyInvitation $accept): RedirectResponse
    {
        $user = $this->user($request);
        $property = $accept->handleInvitation($user, $this->find($user, $invitation));

        return redirect()->route('properties.show', $property)->with('success', "Je hebt nu toegang tot {$property->name}.");
    }

    public function decline(Request $request, string $invitation, DeclinePropertyInvitation $decline): RedirectResponse
    {
        $user = $this->user($request);
        $decline->handle($user, $this->find($user, $invitation));

        return redirect()->route('dashboard')->with('success', 'Je hebt de uitnodiging geweigerd.');
    }

    private function find(User $user, string $id): PropertyInvitation
    {
        return PropertyInvitation::query()->pendingFor($user)->findOrFail($id);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
