<?php

return [
    // Configure these permission codes in your existing role/permission system.
    'view_permission' => 'reports.view',
    'export_permission' => 'reports.export',
    // Optional per-report permissions. Null means the general reports.view permission suffices.
    'report_permissions' => [
        // Catalogue codes (config/microfinance_access.php 'reports' module), the same codes the sidebar uses.
        'portfolio' => 'reports.portfolio', 'arrears' => 'reports.arrears', 'savings' => 'reports.savings',
        'accounting' => 'reports.accounting',
        'regulatory' => 'reports.regulatory',
        'clients' => 'reports.clients',
        'branches' => 'reports.branches',
    ],
    'max_csv_rows' => 100000,
    'max_xlsx_rows' => 20000,
    'max_pdf_rows' => 500,
    'preview_page_size' => 25,
    'export_retention_days' => 7,
    'institution_logo_fields' => ['logo_path', 'logo', 'logo_url'],
    'branch_logo_fields' => ['logo_path', 'logo'],
];
