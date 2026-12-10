<?php

namespace App\Http\Controllers\Properties;

use App\Domain\Properties\Actions\AcceptPropertyInvitation;
use App\Http\Controllers\Controller;
use App\Models\PropertyInvitation;
use App\Models\User;
use App\Support\MasksEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AcceptPropertyInvitationController extends Controller
{
    /**
     * Public page behind the e-mail link. Shows the property name and role only for a valid,
     * open invitation, never the address.
     */
    public function show(Request $request, string $token): Response
    {
        $invitation = PropertyInvitation::query()
            ->where('token_hash', PropertyInvitation::hashToken($token))
            ->with('property')
            ->first();

        if ($invitation === null || ! $invitation->isPending()) {
            return Inertia::render('Properties/Invitation', ['state' => 'invalid', 'token' => $token]);
        }

        $user = $request->user();
        $state = match (true) {
            ! $user instanceof User => 'guest',
            Str::lower($user->email) !== Str::lower($invitation->email) => 'wrong_account',
            ! $user->hasVerifiedEmail() => 'unverified',
            default => 'ready',
        };

        if (in_array($state, ['guest', 'unverified'], true)) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return Inertia::render('Properties/Invitation', [
            'state' => $state,
            'token' => $token,
            'invitation' => [
                'propertyName' => $invitation->property->name,
                'roleLabel' => $invitation->role->label(),
                'email' => MasksEmail::mask($invitation->email),
                'expiresAt' => $invitation->expires_at->toIso8601String(),
            ],
        ]);
    }

    public function store(Request $request, string $token, AcceptPropertyInvitation $accept): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $property = $accept->handle($user, $token);

        return redirect()->route('properties.show', $property)->with('success', "Je hebt nu toegang tot {$property->name}.");
    }
}
