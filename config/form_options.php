<?php

/*
 * Default choices for the configurable select lists (App\Support\FormOptions).
 *
 * A platform administrator can replace any of these lists without a release: add a Platform > System Settings
 * entry with the key shown (for example options.integration_providers) and a JSON value, either an object of
 * value => label ({"mpesa":"M-Pesa","other_bank":"Other Bank"}) or a list of labels (["Spouse","Parent"]),
 * in which case the label itself is stored. Values already saved on records stay valid and visible.
 */
return [
    // Platform setting key: options.integration_providers
    'integration_providers' => [
        'mpesa' => 'M-Pesa',
        'airtel_money' => 'Airtel Money',
        'mixx_by_yas' => 'Mixx by Yas',
        'halopesa' => 'HaloPesa',
        'tpesa' => 'T-Pesa',
        'azampesa' => 'AzamPesa',
        'selcom' => 'Selcom',
        'clickpesa' => 'ClickPesa',
        'azampay' => 'AzamPay',
        'snippe' => 'Snippe',
        'nmb' => 'NMB',
        'crdb' => 'CRDB',
        'nida' => 'NIDA',
        'creditinfo' => 'Creditinfo',
        'sms_gateway' => 'SMS Gateway',
        'smtp' => 'SMTP',
        'custom_api' => 'Custom API',
    ],

    // Platform setting key: options.relationships. The label is what is stored on guarantors and next of kin.
    'relationships' => ['Spouse', 'Parent', 'Child', 'Sibling', 'Relative', 'Friend', 'Employer', 'Business partner'],

    // Platform setting key: options.group_roles. The label is what is stored on group members.
    'group_roles' => ['Chairperson', 'Vice Chairperson', 'Secretary', 'Treasurer', 'Member'],
];
