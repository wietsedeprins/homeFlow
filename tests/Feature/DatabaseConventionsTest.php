<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('runs the test suite on PostgreSQL', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql');
});

it('uses UUID primary keys for users', function () {
    $user = User::factory()->create();

    expect(Str::isUuid($user->getKey()))->toBeTrue();
});
