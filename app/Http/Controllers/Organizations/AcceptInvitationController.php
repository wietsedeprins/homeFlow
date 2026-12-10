<?php

namespace App\Http\Controllers\Organizations;

use App\Domain\Organizations\Actions\AcceptInvitation;
use App\Domain\Organizations\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AcceptInvitationController extends Controller
{
    use ResolvesCurrentMembership;

    /**
     * Public page behind the link in the invitation e-mail. Shows the organization only for a
     * valid, open invitation; for anything else it reveals nothing.
     */
    public function show(Request $request, string $token): Response
    {
        $invitation = OrganizationInvitation::query()
            ->where('token_hash', OrganizationInvitation::hashToken($token))
            ->with('organization')
            ->first();

        if ($invitation === null || ! $invitation->isPending()) {
            return Inertia::render('Invitations/Show', ['state' => 'invalid', 'token' => $token]);
        }

        $user = $request->user();
        $state = match (true) {
            ! $user instanceof User => 'guest',
            Str::lower($user->email) !== Str::lower($invitation->email) => 'wrong_account',
            ! $user->hasVerifiedEmail() => 'unverified',
            default => 'ready',
        };

        // Bring the user back here after signing in, registering or verifying their address.
        if (in_array($state, ['guest', 'unverified'], true)) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return Inertia::render('Invitations/Show', [
            'state' => $state,
            'token' => $token,
            'invitation' => [
                'organizationName' => $invitation->organization->name,
                'roleLabel' => $invitation->role->label(),
                'email' => $this->maskEmail($invitation->email),
                'expiresAt' => $invitation->expires_at->toIso8601String(),
            ],
        ]);
    }

    public function store(Request $request, string $token, AcceptInvitation $accept, OrganizationContext $context): RedirectResponse
    {
        $user = $this->currentUser($request);
        $membership = $accept->handle($user, $token);

        $context->switchTo($user, $membership->organization);

        return redirect()->route('dashboard')->with('success', "Welkom bij {$membership->organization->name}!");
    }

    /** "jan.peeters@example.com" -> "j*********@example.com" */
    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return Str::substr($local, 0, 1).str_repeat('*', max(Str::length($local) - 1, 1)).'@'.$domain;
    }
}
