<?php

/*
 * Phase 5: trusted settlement handoff.
 *
 * A local business record (loan disbursement, loan repayment, savings deposit/withdrawal, refund, expense
 * payment) never becomes "settled" because a user says so. Each payment method type (pay_methods.method_type)
 * names the only evidence that can settle it and who is responsible for checking it.
 *
 *  evidence  The evidence types accepted for the channel. The maker records it; somebody else confirms it,
 *            or the provider adapter verifies it against the integration's configured contract.
 *  checker   'independent_user': a second user holding `payments.settlements.confirm` in the branch, who is
 *            neither the person who initiated the business record nor the person who recorded the evidence.
 *            'provider_adapter': the adapter registered for the integration's provider verifies the signed
 *            callback (or status query); no user can confirm it by hand.
 *  account   Where the money sits: 'cashbox' (acc_cashboxes.gl_account_id), 'bank_account'
 *            (acc_bank_accounts.gl_account_id) or 'integration' (tenant_integrations.configuration
 *            clearing_gl_account_id). The GL mapping side marked "channel" is replaced by this account.
 *  fee_model How provider fees appear in a settlement statement: 'deducted' (net = gross - fee) or 'billed'
 *            (charged separately, net = gross). Used by provider reconciliation.
 */
return [
    'channels' => [
        'cash' => [
            'evidence' => ['cash_receipt'],
            'checker' => 'independent_user',
            'account' => 'cashbox',
            'fee_model' => 'none',
        ],
        'bank_transfer' => [
            'evidence' => ['bank_advice'],
            'checker' => 'independent_user',
            'account' => 'bank_account',
            'fee_model' => 'billed',
        ],
        'cheque' => [
            'evidence' => ['bank_advice'],
            'checker' => 'independent_user',
            'account' => 'bank_account',
            'fee_model' => 'billed',
        ],
        'mobile_money' => [
            'evidence' => ['signed_callback', 'provider_status'],
            'checker' => 'provider_adapter',
            'account' => 'integration',
            'fee_model' => 'deducted',
        ],
        'card' => [
            'evidence' => ['signed_callback', 'provider_status'],
            'checker' => 'provider_adapter',
            'account' => 'integration',
            'fee_model' => 'deducted',
        ],
    ],

    /*
     * Business sources that can be settled, the GL mapping event each posts, and the direction of money.
     * GL mappings (acc_gl_mappings.source_event) are configured per institution; configuration
     * {"debit":"channel"} or {"credit":"channel"} replaces that side with the channel account, and
     * {"debit":"expense_category"} uses the expense category's GL account.
     *
     * Phase 6 component events (same mapping rules, no channel needed unless the money moves):
     *   loan.disbursement.fees    Dr loan portfolio / Cr fee income           upfront fees withheld from the payout
     *   loan.repayment.interest   Dr channel / Cr interest income             interest part of a receipt
     *   loan.repayment.fees       Dr channel / Cr fee income                  fee part of a receipt
     *   loan.repayment.penalty    Dr channel / Cr penalty income              penalty part of a receipt
     *   loan.write_off            Dr loan-loss expense (or allowance) / Cr loan portfolio   principal written off
     *   loan.recovery             Dr channel / Cr recoveries income           receipt on a written-off loan
     *
     * Phase 7 savings events:
     *   savings.deposit           Dr channel / Cr savings deposits (liability)
     *   savings.withdrawal        Dr savings deposits / Cr channel            the payout
     *   savings.withdrawal.fee    Dr savings deposits / Cr fee income         product withdrawal fee, same journal
     *   savings.interest          Dr interest expense / Cr savings deposits   capitalised interest (no money moves)
     */
    'sources' => [
        'loan_disbursement' => ['event' => 'loan.disbursement', 'direction' => 'outbound', 'module' => 'loans'],
        'loan_repayment' => ['event' => 'loan.repayment', 'direction' => 'inbound', 'module' => 'loans'],
        'loan_recovery' => ['event' => 'loan.recovery', 'direction' => 'inbound', 'module' => 'loans'],
        'savings_deposit' => ['event' => 'savings.deposit', 'direction' => 'inbound', 'module' => 'savings'],
        'savings_withdrawal' => ['event' => 'savings.withdrawal', 'direction' => 'outbound', 'module' => 'savings'],
        'payment_refund' => ['event' => 'payment.refund', 'direction' => 'outbound', 'module' => 'payments'],
        'expense_payment' => ['event' => 'expense.payment', 'direction' => 'outbound', 'module' => 'accounting'],
    ],

    /*
     * Provider adapters by tenant_integrations.provider (lower case). Production ships none: no provider
     * contract or sandbox credential has been supplied, so provider callbacks fail closed (HTTP 422,
     * recorded as rejected). Tests register a test adapter at runtime only.
     */
    'adapters' => [],

    // Bank reconciliation: a statement line auto-matches a single book line of the same amount dated within this
    // many days (references and adjustment-journal links match first). Timing items older than the second
    // value become exceptions (stale cheques, deposits never credited).
    'bank_match_days' => 7,
    'bank_timing_max_days' => 180,

    // A callback is refused when its signed timestamp is older than this (replay window).
    'callback_tolerance_seconds' => (int) env('SETTLEMENT_CALLBACK_TOLERANCE', 300),
];
