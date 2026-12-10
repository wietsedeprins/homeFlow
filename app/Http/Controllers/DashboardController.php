<?php

namespace App\Http\Controllers;

use App\Domain\Home\HomeOverview;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * The Home dashboard: the user's own properties and invitations. The current organization and
     * the user's organizations come from the shared props.
     */
    public function __invoke(Request $request, HomeOverview $overview): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return Inertia::render('Dashboard', [
            'homes' => $overview->homes($user),
            'invitations' => $overview->invitations($user),
        ]);
    }
}
