<?php

return [
    'allow_unchanged_password_ballots' => env('ELECTION_ALLOW_UNCHANGED_PASSWORD_BALLOTS', false),

    /*
    |--------------------------------------------------------------------------
    | Single-candidate approval rules
    |--------------------------------------------------------------------------
    |
    | A position with exactly one approved candidate is decided by a Yes/No
    | approval vote. An election officer must confirm which rule applies
    | before such a poll can be scheduled; the confirmed rule is frozen into
    | the ballot definition when voting opens.
    |
    */

    'approval_rules' => [
        'at_least_60_percent_of_valid_votes' => [
            'label' => '60% or more of valid votes',
            'description' => 'Single candidates are approved with 60% or more of valid votes (Yes as a share of Yes and No). Below 60% is not approved.',
            'selectable' => true,
        ],
        // Kept so that elections confirmed under earlier rules can still be read.
        'more_than_60_percent_of_valid_votes' => [
            'label' => 'More than 60% of valid votes',
            'description' => 'Single candidates need more than 60% of valid votes to be approved. Exactly 60% or less is not approved.',
            'selectable' => false,
        ],
        'majority_of_valid_votes' => [
            'label' => 'More than 50% of valid votes',
            'description' => 'Single candidates need more than 50% of valid votes to be approved. Ties and results at exactly 50% are not approved.',
            'selectable' => false,
        ],
    ],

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

    /*
    |--------------------------------------------------------------------------
    | Voter sign-in limits
    |--------------------------------------------------------------------------
    |
    | Attempts are counted per member (email address or pending sign-in) and,
    | more generously, per network, because many voters can share one public
    | IP address. Each emailed code also allows only a few wrong guesses
    | before the voter must sign in again for a new code.
    |
    */

    'sign_in_limits' => [
        'per_member_per_minute' => max(1, (int) env('ELECTION_SIGN_IN_PER_MEMBER_PER_MINUTE', 10)),
        'per_network_per_minute' => max(1, (int) env('ELECTION_SIGN_IN_PER_NETWORK_PER_MINUTE', 120)),
        'code_attempts' => max(1, (int) env('ELECTION_LOGIN_CODE_ATTEMPTS', 5)),
    ],

    'live_standings_batch_size' => max(1, (int) env('ELECTION_LIVE_STANDINGS_BATCH_SIZE', 1)),
];
