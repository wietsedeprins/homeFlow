<?php

use Illuminate\Support\Facades\Route;

/*
 * SECURITY.md §5: private files may never be reachable through a public or
 * framework-generated URL. Downloads must pass through a policy-checked controller.
 */

it('does not serve the private local disk through the built-in file route', function () {
    expect(config('filesystems.disks.local.serve'))->toBeFalse()
        ->and(Route::has('storage.local'))->toBeFalse()
        ->and(Route::has('storage.local.upload'))->toBeFalse();
});
