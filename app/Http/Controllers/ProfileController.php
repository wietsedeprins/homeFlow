<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * Profile page. Updates go through Fortify's routes (user-profile-information.update,
 * user-password.update), which use the actions in App\Actions\Fortify.
 */
class ProfileController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('Settings/Profile');
    }
}
