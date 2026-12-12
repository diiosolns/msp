<?php

return [
    // Phase 8 (decision D-40): what happens when an institution adds a branch, an active staff member or a client
    // beyond its plan's limit. "report" (default) only shows it on Platform → Subscription usage; "block" refuses the
    // addition. Existing records are never removed or deactivated.
    'quota_enforcement' => env('MF_QUOTA_ENFORCEMENT', 'report'),
];
