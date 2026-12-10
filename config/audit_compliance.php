<?php
return [
    // Monitoring window; these indicators do NOT certify regulatory compliance.
    'review_days' => (int) env('AUDIT_REVIEW_DAYS', 30),
    'max_export_rows' => (int) env('AUDIT_MAX_EXPORT_ROWS', 10000),
];
