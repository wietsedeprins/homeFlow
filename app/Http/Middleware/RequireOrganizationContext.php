<?php

namespace App\Http\Middleware;

use App\Domain\Organizations\OrganizationContext;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Routes behind this middleware need an organization in which the user is an active member.
 */
class RequireOrganizationContext
{
    public function __construct(private readonly OrganizationContext $context) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $membership = $user instanceof User ? $this->context->resolve($user) : null;

        if ($membership === null) {
            return redirect()
                ->route('organizations.create')
                ->with('error', 'Je bent geen lid van een organisatie. Maak er een aan of vraag een uitnodiging.');
        }

        return $next($request);
    }
}
