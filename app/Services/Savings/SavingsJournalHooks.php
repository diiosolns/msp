<?php

declare(strict_types=1);

namespace App\Services\Savings;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Savings records that follow a journal posted through the accounting maker/checker workflow. Called by
 * JournalWorkflowService::post AFTER the posting transaction committed, so a refusal never undoes the posted journal:
 * it is recorded on the audit trail and the savings screen applies it later for a user holding the savings permission
 * (transaction "Reverse" applies a posted reversal; interest "Capitalise" applies a posted capitalisation).
 */
final class SavingsJournalHooks
{
    public static function afterPosting(object $journal): void
    {
        try {
            if ($journal->source_type === 'reversal_draft') {
                $original = DB::table('acc_journal_entries')->where('tenant_id', $journal->tenant_id)->where('id', $journal->source_id)->first();
                if (!$original) {
                    return;
                }
                if ($original->source_module === 'savings' && $original->source_type === \App\Services\Accounting\LegacyOpeningService::SAVINGS_SOURCE) {
                    app(\App\Services\Accounting\LegacyOpeningService::class)->savingsOpeningReversed($original, $journal);
                    return;
                }
                $txId = match (true) {
                    $original->source_module === 'settlement' && in_array($original->source_type, ['savings_deposit', 'savings_withdrawal'], true) => (int) $original->source_id,
                    $original->source_module === 'savings' && $original->source_type === 'savings_interest' => (int) $original->source_id,
                    default => 0,
                };
                if ($txId > 0) {
                    app(SavingsTransactionService::class)->reverseConfirmed($txId, (int) $journal->id,
                        (string) ($journal->reversal_reason ?: 'Savings journal reversed in Accounting'));
                }
                return;
            }
            if ($journal->source_module === 'savings' && $journal->source_type === \App\Services\Accounting\LegacyOpeningService::SAVINGS_SOURCE) {
                app(\App\Services\Accounting\LegacyOpeningService::class)->savingsOpeningPosted($journal);
            }
            if ($journal->source_module === 'savings' && $journal->source_type === 'savings_interest') {
                app(SavingsInterestService::class)->capitaliseConfirmed((int) $journal->source_id, (int) $journal->id);
            }
        } catch (\Throwable $e) {
            // Any failure (refusal, deadlock, lost connection) leaves the posted journal standing and the savings record
            // waiting; only refusals carry a message meant for users, anything else is reported to the error log.
            if (!$e instanceof HttpException && !$e instanceof ValidationException) {
                report($e);
            }
            $reason = match (true) {
                $e instanceof ValidationException => implode(' ', collect($e->errors())->flatten()->all()),
                $e instanceof HttpException => $e->getMessage(),
                default => 'The savings follow-up failed (' . class_basename($e) . '); apply it again from the savings screen.',
            };
            app(\App\Support\TenantAccess::class)->record('savings.journal_follow_up.pending', 'acc_journal_entries', (int) $journal->id, null,
                ['source' => $journal->source_module . ':' . $journal->source_type . '#' . $journal->source_id,
                    'reason' => $reason ?: 'not authorised for the savings record']);
        }
    }
}
