<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('acc_journal_entries', function(Blueprint $t) {
            $t->unsignedBigInteger('created_by')->nullable()->after('status');
            $t->unsignedBigInteger('assigned_to')->nullable()->after('created_by');
            $t->unsignedBigInteger('posting_assignee_id')->nullable()->after('assigned_to');
            $t->string('workflow_mode',20)->default('standard')->after('posting_assignee_id');
            $t->boolean('requires_separate_poster')->default(false)->after('workflow_mode');
            $t->unsignedBigInteger('submitted_by')->nullable()->after('workflow_mode');
            $t->dateTime('submitted_at')->nullable()->after('submitted_by');
            $t->unsignedBigInteger('approved_by')->nullable()->after('submitted_at');
            $t->dateTime('approved_at')->nullable()->after('approved_by');
            $t->unsignedBigInteger('rejected_by')->nullable()->after('approved_at');
            $t->dateTime('rejected_at')->nullable()->after('rejected_by');
            $t->text('rejection_reason')->nullable()->after('rejected_at');
            $t->index(['tenant_id','status','assigned_to'],'acc_journal_assignment_idx');
            $t->index(['tenant_id','status','posting_assignee_id'],'acc_journal_poster_idx');
        });
        Schema::create('acc_journal_events', function(Blueprint $t) {
            $t->engine = 'InnoDB';
            $t->id(); $t->unsignedBigInteger('tenant_id'); $t->unsignedBigInteger('journal_entry_id');
            $t->unsignedBigInteger('actor_id'); $t->string('event',60);
            $t->unsignedBigInteger('previous_assignee_id')->nullable();
            $t->unsignedBigInteger('new_assignee_id')->nullable();
            $t->text('note')->nullable(); $t->timestamp('created_at')->useCurrent();
            $t->index(['tenant_id','journal_entry_id'],'acc_journal_event_lookup');
        });
        Schema::create('acc_journal_settings', function(Blueprint $t) {
            $t->engine = 'InnoDB';
            $t->unsignedBigInteger('tenant_id')->primary();
            $t->string('approval_mode',20)->default('standard');
            $t->boolean('separate_poster')->default(false);
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        // Required for atomic, race-safe per-branch posting. Resolve duplicates before migrating.
        Schema::table('acc_account_balances',function(Blueprint $t){
            $t->unique(['tenant_id','account_id','branch_id','fiscal_period_id'],'acc_balance_posting_unique');
        });
        Schema::table('acc_journal_entries',function(Blueprint $t){
            $t->unique(['tenant_id','journal_number'],'acc_journal_number_unique');
        });
    }
    public function down(): void
    {
        Schema::table('acc_journal_entries',function(Blueprint $t){
            $t->dropUnique('acc_journal_number_unique');
            $t->dropIndex('acc_journal_assignment_idx'); $t->dropIndex('acc_journal_poster_idx');
            $t->dropColumn(['created_by','assigned_to','posting_assignee_id','workflow_mode','requires_separate_poster','submitted_by','submitted_at','approved_by','approved_at','rejected_by','rejected_at','rejection_reason']);
        });
        Schema::table('acc_account_balances',fn(Blueprint $t)=>$t->dropUnique('acc_balance_posting_unique'));
        Schema::dropIfExists('acc_journal_events'); Schema::dropIfExists('acc_journal_settings');
    }
};
