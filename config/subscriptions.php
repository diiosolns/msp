<?php

return [
    // Decision D-40 (decided, Phase 9C): adding a branch, an active staff member or a client beyond the plan's
    // limit is refused ("block", default). Existing excess is grandfathered: records above the limit are kept and
    // stay editable; only further additions are refused. "report" only shows it on Platform → Subscription usage.
    'quota_enforcement' => env('MF_QUOTA_ENFORCEMENT', 'block'),
];
