<?php

return [
    'allow_unchanged_password_ballots' => env('ELECTION_ALLOW_UNCHANGED_PASSWORD_BALLOTS', false),

    /*
    |--------------------------------------------------------------------------
    | Live monitoring
    |--------------------------------------------------------------------------
    |
    | The refresh interval options the super admin may choose for live
    | participation, standings and audit views. Provisional standings are
    | released in whole batches of accepted ballots, so consecutive updates
    | never isolate a single ballot.
    |
    */

    'refresh_interval_options' => [1, 2, 5, 10, 15, 30, 60],

    'default_refresh_interval_seconds' => 1,

    'live_standings_batch_size' => max(1, (int) env('ELECTION_LIVE_STANDINGS_BATCH_SIZE', 5)),
];
