<?php

use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\Organizations\Notifications\OrganizationInvitationNotification;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests run against the Laravel application and a real PostgreSQL
| test database (see phpunit.xml), refreshed per test.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * Create (or reuse) a verified user with an active membership in the organization.
 */
function memberOf(
    Organization $organization,
    OrganizationRole $role = OrganizationRole::Owner,
    ?User $user = null,
): User {
    $user ??= User::factory()->create();

    OrganizationMember::factory()
        ->for($organization)
        ->for($user)
        ->role($role)
        ->create();

    return $user;
}

/**
 * The plain invitation token from the (faked) invitation e-mail sent to the address.
 */
function sentInvitationToken(string $email): string
{
    $token = null;

    Notification::assertSentOnDemand(
        OrganizationInvitationNotification::class,
        function ($notification, array $channels, object $notifiable) use ($email, &$token) {
            if ($notifiable->routes['mail'] !== $email) {
                return false;
            }

            $url = $notification->toMail($notifiable)->actionUrl;
            $token = basename((string) parse_url($url, PHP_URL_PATH));

            return true;
        },
    );

    return (string) $token;
}
