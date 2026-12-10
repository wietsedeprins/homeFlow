<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        // The current organization and the user's organizations come from the shared props.
        return Inertia::render('Dashboard');
    }
}
