<?php

return [
    // Configure official platform support contacts. Do not put personal credentials here.
    'name' => env('MSP_SUPPORT_NAME', 'Platform Support'),
    'email' => env('MSP_SUPPORT_EMAIL'),
    'whatsapp' => env('MSP_SUPPORT_WHATSAPP'), // international format, e.g. 2557XXXXXXXX
    'hours' => env('MSP_SUPPORT_HOURS', 'Contact support for operating hours'),
    'reply_time' => env('MSP_SUPPORT_REPLY_TIME', 'Responses depend on availability'),
    // Optionally display verified active platform admins (name + business email).
    'show_platform_admins' => env('MSP_SUPPORT_SHOW_PLATFORM_ADMINS', true),
    // Opt-in only: the sys_users.phone field may contain a private number.
    'show_admin_phones' => env('MSP_SUPPORT_SHOW_ADMIN_PHONES', false),
    // Whitelist of admin user IDs. Empty = all active platform admins, subject to flags.
    'admin_user_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('MSP_SUPPORT_ADMIN_USER_IDS', ''))))),
];
