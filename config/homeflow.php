<?php

/*
|--------------------------------------------------------------------------
| HomeFlow domain configuration
|--------------------------------------------------------------------------
|
| Business settings that must not be hardcoded (CLAUDE.md: codekwaliteit).
|
*/

return [

    'invitations' => [
        // How long an organization invitation link stays valid (product decision, Sprint 1).
        'expire_hours' => (int) env('HOMEFLOW_INVITATION_EXPIRE_HOURS', 72),
    ],

];
