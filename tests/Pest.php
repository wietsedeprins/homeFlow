<?php

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\Organizations\Notifications\OrganizationInvitationNotification;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Property;
use App\Models\PropertyAccessGrant;
use App\Models\PropertyOwnership;
use App\Models\User;
use Database\Factories\UserFactory;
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
    // Owners and admins must use two-factor authentication (ADR 0016).
    $user ??= in_array($role, OrganizationRole::requiringTwoFactor(), true)
        ? User::factory()->withTwoFactor()->create()
        : User::factory()->create();

    if (in_array($role, OrganizationRole::requiringTwoFactor(), true) && ! $user->hasConfirmedTwoFactor()) {
        $user->forceFill([
            'two_factor_secret' => encrypt(UserFactory::TEST_TWO_FACTOR_SECRET),
            'two_factor_recovery_codes' => encrypt(json_encode(['testcode-0001', 'testcode-0002'], JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ])->save();
    }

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

/**
 * Create a property owned by the given (or a new) verified user. Returns [property, owner].
 *
 * @return array{0: Property, 1: User}
 */
function propertyWithOwner(?User $owner = null): array
{
    $owner ??= User::factory()->create();
    $property = Property::factory()->create(['created_by_user_id' => $owner->id]);
    PropertyOwnership::factory()->for($property)->for($owner)->create();

    return [$property, $owner];
}

/**
 * Give the organization an accepted, active grant on the property.
 */
function shareWith(
    Property $property,
    Organization $organization,
    AccessPermission $permission = AccessPermission::View,
): PropertyAccessGrant {
    return PropertyAccessGrant::factory()->for($property)->create([
        'grantee_organization_id' => $organization->id,
        'permission' => $permission,
    ]);
}

/**
 * The plain token from the last (faked) mail of the given notification class to the address.
 *
 * @param  class-string  $notification
 */
function sentToken(string $notification, string $email): string
{
    $token = null;

    Notification::assertSentOnDemand(
        $notification,
        function ($sent, array $channels, object $notifiable) use ($email, &$token) {
            if ($notifiable->routes['mail'] !== $email) {
                return false;
            }

            $url = $sent->toMail($notifiable)->actionUrl;
            $token = basename((string) parse_url($url, PHP_URL_PATH));

            return true;
        },
    );

    return (string) $token;
}
