<?php

return [
    // Configure these permission codes in your existing role/permission system.
    'view_permission' => 'reports.view',
    'export_permission' => 'reports.export',
    // Optional per-report permissions. Null means the general reports.view permission suffices.
    'report_permissions' => [
        'portfolio' => null, 'arrears' => null, 'savings' => null,
        'accounting' => 'reports.accounting.view',
        'regulatory' => 'reports.regulatory.view',
        'clients' => 'reports.clients.view',
        'branches' => null,
    ],
    'max_csv_rows' => 100000,
    'max_xlsx_rows' => 20000,
    'max_pdf_rows' => 500,
    'preview_page_size' => 25,
    'export_retention_days' => 7,
    'institution_logo_fields' => ['logo_path', 'logo', 'logo_url'],
    'branch_logo_fields' => ['logo_path', 'logo'],
];
