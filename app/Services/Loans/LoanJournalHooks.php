<?php

declare(strict_types=1);

namespace App\Services\Loans;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Loan records that follow a journal posted through the accounting maker/checker workflow. Called by
 * JournalWorkflowService::post AFTER the posting transaction committed, so a refusal never undoes the posted
 * journal: it is recorded on the audit trail and the record's own action (repayment reverse, write-off post)
 * applies it later for a user who holds the loan permission.
 */
final class LoanJournalHooks
{
    public static function afterPosting(object $journal): void
    {
        try {
            if ($journal->source_type === 'reversal_draft') {
                $original = DB::table('acc_journal_entries')->where('tenant_id', $journal->tenant_id)->where('id', $journal->source_id)->first();
                if ($original && $original->source_module === 'settlement' && $original->source_type === 'loan_repayment') {
                    app(LoanRepaymentService::class)->reverseConfirmed((int) $original->source_id, (int) $journal->id,
                        (string) ($journal->reversal_reason ?: 'Repayment journal reversed in Accounting'));
                }
                return;
            }
            if ($journal->source_module === 'loans' && $journal->source_type === 'loan_write_off') {
                app(LoanWriteOffService::class)->finalizePosted((int) $journal->source_id, (int) $journal->id);
            }
        } catch (\Throwable $e) {
            // Phase 7: any failure leaves the posted journal standing and is recorded; unexpected ones are also reported.
            if (!$e instanceof HttpException && !$e instanceof ValidationException) {
                report($e);
            }
            $reason = match (true) {
                $e instanceof ValidationException => implode(' ', collect($e->errors())->flatten()->all()),
                $e instanceof HttpException => $e->getMessage(),
                default => 'The loan follow-up failed (' . class_basename($e) . '); apply it again from the loan screen.',
            };
            app(\App\Support\TenantAccess::class)->record('loan.journal_follow_up.pending', 'acc_journal_entries', (int) $journal->id, null,
                ['source' => $journal->source_module . ':' . $journal->source_type . '#' . $journal->source_id,
                    'reason' => $reason ?: 'not authorised for the loan record']);
        }
    }
}
