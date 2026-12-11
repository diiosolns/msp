<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Services\Clients\ClientEligibility;
use App\Services\Clients\KycRequirements;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Phase 4: client registration (individual and organisational), groups, guarantors, collateral, private documents
 * and the KYC lifecycle over HTTP. See docs/V1_CLIENTS_KYC_LENDING.md.
 */
final class ClientKycWorkflowTest extends MariaDbTestCase
{
    use Phase4Fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase4();
        Storage::fake('local');
    }

    private function register(array $data): int
    {
        $this->as('officer')->post('/clients', $data + ['branch_id' => $this->t->branch_id, 'phone' => '+255711000001',
            'next_of_kin' => [['full_name' => 'Juma Kin', 'relationship' => 'brother', 'phone' => '+255711000002']]])
            ->assertSessionHasNoErrors();
        return (int) DB::table('client_profiles')->where('tenant_id', $this->t->id)->max('id');
    }

    private function version(int $clientId): int
    {
        return (int) DB::table('client_profiles')->where('id', $clientId)->value('kyc_version');
    }

    private function upload(int $clientId, string $type = 'national_id', string $who = 'officer', array $extra = []): int
    {
        $this->as($who)->post('/clients/documents', $extra + ['client_id' => $clientId, 'document_type' => $type,
            'document_number' => 'ID-123456', 'document_file' => UploadedFile::fake()->create('id.pdf', 20, 'application/pdf'),
            'status' => 'pending'])->assertSessionHasNoErrors();
        return (int) DB::table('client_documents')->where('client_id', $clientId)->max('id');
    }

    private function events(int $clientId): array
    {
        return DB::table('client_kyc_events')->where('client_id', $clientId)->orderBy('id')->pluck('action')->all();
    }

    public function test_registers_individual_and_organisational_clients_with_contact_and_employment(): void
    {
        $person = $this->register(['client_type' => 'individual', 'first_name' => 'Neema', 'last_name' => 'Mushi',
            'occupation' => 'Tailor', 'employer' => 'Self', 'monthly_income' => '450000.50', 'nationality' => 'Tanzanian',
            'employer_name' => 'Mushi Tailoring', 'employment_type' => 'self_employed', 'region' => 'Arusha', 'street' => 'Sokoine']);
        $row = DB::table('client_profiles')->where('id', $person)->first();
        $this->assertSame('individual', $row->client_type);
        $this->assertSame('Tailor', $row->occupation);
        $this->assertSame('450000.5000', $row->monthly_income);
        $this->assertSame((int) $this->t->branch_id, (int) $row->branch_id);
        $this->assertSame('pending', $row->kyc_status);
        $this->assertSame($this->u['officer']->id, (int) $row->registered_by);
        $this->assertTrue(DB::table('client_contacts')->where('client_id', $person)->where('is_emergency', 1)->exists());
        $this->assertSame('Mushi Tailoring', DB::table('client_employment')->where('client_id', $person)->value('employer_name'));

        $business = $this->register(['client_type' => 'business', 'business_name' => 'Mama Lishe Cooperative', 'tax_number' => 'TIN-100']);
        $row = DB::table('client_profiles')->where('id', $business)->first();
        $this->assertSame('business', $row->client_type);
        $this->assertSame('Mama Lishe Cooperative', $row->business_name);

        // An organisation needs its name; an individual needs both names.
        $this->as('officer')->post('/clients', ['branch_id' => $this->t->branch_id, 'client_type' => 'business'])
            ->assertSessionHasErrors('business_name');
        $this->as('officer')->post('/clients', ['branch_id' => $this->t->branch_id, 'client_type' => 'individual', 'first_name' => 'A'])
            ->assertSessionHasErrors('last_name');
        // A branch the officer is not assigned to is refused.
        $other = DB::table('branch_offices')->insertGetId(['tenant_id' => $this->t->id, 'code' => 'P4-B2', 'name' => 'Other',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $before = DB::table('client_profiles')->count();
        $response = $this->as('officer')->post('/clients', ['branch_id' => $other, 'client_type' => 'individual', 'first_name' => 'X', 'last_name' => 'Y']);
        $this->assertContains($response->status(), [302, 403, 404]);
        $this->assertSame($before, DB::table('client_profiles')->count());
    }

    public function test_group_membership_dates_guarantor_and_collateral(): void
    {
        $client = $this->eligibleClient();
        $group = DB::table('client_groups')->insertGetId(['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id,
            'group_code' => 'G-1', 'name' => 'Upendo Group', 'formed_at' => '2026-01-01', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now()]);
        $this->allow($this->u['officer'], 'clients.groups.view');
        $this->allow($this->u['officer'], 'clients.groups.update');
        $this->as('officer')->get("/clients/groups/{$group}/members")->assertOk();
        $this->as('officer')->post("/clients/groups/{$group}/members", ['client_id' => $client, 'role' => 'member', 'joined_at' => '2025-12-01'])
            ->assertSessionHasErrors('joined_at'); // before the group was formed
        $this->as('officer')->post("/clients/groups/{$group}/members", ['client_id' => $client, 'role' => 'member', 'joined_at' => '2026-02-01'])
            ->assertSessionHasNoErrors();
        $member = (int) DB::table('client_group_members')->where('group_id', $group)->value('id');
        $this->as('officer')->post("/clients/groups/{$group}/members", ['client_id' => $client, 'role' => 'member', 'joined_at' => '2026-03-01'])
            ->assertSessionHasErrors(); // overlapping open membership
        $this->as('officer')->put("/clients/groups/{$group}/members/{$member}", ['role' => 'chair', 'joined_at' => '2026-02-01', 'left_at' => '2026-01-15'])
            ->assertSessionHasErrors('left_at');
        $this->as('officer')->put("/clients/groups/{$group}/members/{$member}", ['role' => 'chair', 'joined_at' => '2026-02-01', 'left_at' => '2026-06-30'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2026-06-30', DB::table('client_group_members')->where('id', $member)->value('left_at'));
        // A finished membership leaves history and allows a new period.
        $this->as('officer')->post("/clients/groups/{$group}/members", ['client_id' => $client, 'role' => 'member', 'joined_at' => '2026-07-01'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, DB::table('client_group_members')->where('group_id', $group)->count());
        $refused = $this->as('analyst')->post("/clients/groups/{$group}/members", ['client_id' => $client, 'joined_at' => '2026-07-02']);
        $this->assertContains($refused->status(), [403, 404]); // no clients.groups.update
        $this->assertSame(2, DB::table('client_group_members')->where('group_id', $group)->count());

        $this->as('officer')->post('/clients/guarantors', ['client_id' => $client, 'full_name' => 'Baraka Guarantor', 'phone' => '+255722000000',
            'status' => 'active', 'identity_number' => 'NIDA-999', 'monthly_income' => '300000'])->assertSessionHasNoErrors();
        $guarantor = DB::table('client_guarantors')->where('client_id', $client)->first();
        $this->assertNotNull($guarantor);
        $this->assertNotSame('NIDA-999', $guarantor->identity_hash); // only a keyed digest is stored

        $this->as('officer')->post('/clients/collaterals', ['client_id' => $client, 'collateral_type' => 'vehicle',
            'description' => 'Motorcycle T123 ABC', 'estimated_value' => '2500000', 'currency_code' => 'tzs', 'status' => 'active',
            'ownership_document' => UploadedFile::fake()->create('card.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();
        $collateral = DB::table('client_collaterals')->where('client_id', $client)->first();
        $this->assertSame('TZS', $collateral->currency_code);
        $this->assertNotEmpty($collateral->ownership_document_path);
        Storage::disk('local')->assertExists($collateral->ownership_document_path);
    }

    public function test_private_document_download_is_scoped(): void
    {
        $client = $this->eligibleClient(['kyc_status' => 'pending', 'status' => 'pending']);
        $doc = $this->upload($client);
        $path = DB::table('client_documents')->where('id', $doc)->value('storage_path');
        Storage::disk('local')->assertExists($path);
        $this->assertStringNotContainsString('public', (string) DB::table('client_documents')->where('id', $doc)->value('storage_disk'));
        $this->as('officer')->get("/clients/documents/{$doc}?download=1")->assertOk();
        $other = $this->tenant('P4X');
        $this->asMember($other->owner, $other->id)->get("/clients/documents/{$doc}?download=1")->assertNotFound();
        $this->flushSession();
        auth()->logout();
        $this->get("/clients/documents/{$doc}?download=1")->assertRedirect();
    }

    public function test_full_kyc_lifecycle_with_requirements_stale_decisions_and_invalidation(): void
    {
        DB::table('tenant_kyc_requirements')->insert(['tenant_id' => $this->t->id, 'document_type' => 'NIDA', 'is_required' => 1,
            'expiry_required' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $client = $this->register(['client_type' => 'individual', 'first_name' => 'Rehema', 'last_name' => 'Juma']);
        $this->assertSame(['NIDA'], array_map(fn ($r) => $r->document_type, KycRequirements::required($this->t->id)));
        $this->as('officer')->get('/clients/documents/create')->assertOk()->assertSee('<option value="NIDA">', false);

        // The submitter cannot choose themselves or the registering officer as the reviewer.
        $this->as('officer')->post("/clients/{$client}/kyc/submit", ['reviewer_id' => $this->u['officer']->id])->assertSessionHasErrors();
        $this->as('officer')->post("/clients/{$client}/kyc/submit", ['reviewer_id' => $this->u['manager']->id])->assertSessionHasNoErrors();
        $this->assertSame('submitted', DB::table('client_profiles')->where('id', $client)->value('kyc_status'));
        $this->assertSame($this->u['manager']->id, (int) DB::table('client_profiles')->where('id', $client)->value('kyc_assigned_to'));
        $this->as('manager')->get("/clients/{$client}")->assertOk()->assertSee('name="kyc_version"', false)
            ->assertSee('Approval blocked until');
        $this->as('officer')->get("/clients/{$client}")->assertOk()->assertDontSee('Review / Approve KYC');

        // Documents and profile are frozen while under review.
        $this->as('officer')->post('/clients/documents', ['client_id' => $client, 'document_type' => 'NIDA',
            'document_file' => UploadedFile::fake()->create('id.pdf', 20, 'application/pdf'), 'status' => 'pending'])
            ->assertSessionHasErrors('client_id');

        // Approval needs the configured NIDA document, verified and unexpired.
        $v = $this->version($client);
        $this->as('manager')->post("/clients/{$client}/kyc/decision", ['decision' => 'approved', 'review_type' => 'initial',
            'findings' => 'All documents checked.', 'kyc_version' => $v])->assertSessionHasErrors();
        $this->assertSame('submitted', DB::table('client_profiles')->where('id', $client)->value('kyc_status'));

        // Return for the missing document.
        $this->as('manager')->post("/clients/{$client}/kyc/decision", ['decision' => 'needs_review', 'review_type' => 'initial',
            'findings' => 'NIDA card missing, please upload.', 'kyc_version' => $v])->assertSessionHasNoErrors();
        $this->assertSame('needs_review', DB::table('client_profiles')->where('id', $client)->value('kyc_status'));

        // A document typed "National ID" does not satisfy a "NIDA" requirement; the configured type does.
        $this->upload($client, 'National ID', 'officer', ['expires_at' => now()->addYear()->toDateString()]);
        $this->assertSame('pending', DB::table('client_profiles')->where('id', $client)->value('kyc_status')); // invalidated by the upload
        $nida = $this->upload($client, 'NIDA', 'officer', ['issued_at' => '2024-01-01', 'expires_at' => now()->addYears(3)->toDateString()]);
        $this->as('officer')->post("/clients/{$client}/kyc/submit", ['reviewer_id' => $this->u['manager']->id])->assertSessionHasNoErrors();
        $v = $this->version($client);

        // Stale version: the reviewer's page was opened before another change.
        $this->as('manager')->post("/clients/{$client}/documents/{$nida}/verify", ['decision' => 'verified', 'notes' => 'Original seen.',
            'kyc_version' => $v - 1])->assertSessionHasErrors('kyc_version');
        $this->as('manager')->post("/clients/{$client}/documents/{$nida}/verify", ['decision' => 'verified', 'notes' => 'Original seen.',
            'kyc_version' => $v])->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('client_documents')->where('id', $nida)->value('verified_at'));
        $this->assertSame([], KycRequirements::unmet($this->t->id, $client));

        $this->as('manager')->post("/clients/{$client}/kyc/decision", ['decision' => 'approved', 'review_type' => 'initial',
            'findings' => 'Identity confirmed against NIDA.', 'kyc_version' => $v - 1])->assertSessionHasErrors('kyc_version');
        $this->as('manager')->post("/clients/{$client}/kyc/decision", ['decision' => 'approved', 'review_type' => 'initial',
            'findings' => 'Identity confirmed against NIDA.', 'kyc_version' => $v])->assertSessionHasNoErrors();
        $row = DB::table('client_profiles')->where('id', $client)->first();
        $this->assertSame('approved', $row->kyc_status);
        $this->assertSame('active', $row->status);
        $this->assertSame([], ClientEligibility::creditReasons($this->t->id, $client));
        // The same decision cannot be recorded twice (the version moved on, the assignment is cleared).
        $this->as('manager')->post("/clients/{$client}/kyc/decision", ['decision' => 'rejected', 'review_type' => 'initial',
            'findings' => 'Second click on an old page.', 'kyc_version' => $v])->assertSessionHasErrors();

        // A material profile change invalidates the approval and removes credit eligibility.
        $this->as('officer')->put("/clients/{$client}", ['branch_id' => $this->t->branch_id, 'first_name' => 'Rehema',
            'last_name' => 'Juma', 'phone' => '+255799999999',
            'next_of_kin' => [['full_name' => 'Juma Kin', 'relationship' => 'brother', 'phone' => '+255711000002']]])->assertSessionHasNoErrors();
        $this->assertSame('pending', DB::table('client_profiles')->where('id', $client)->value('kyc_status'));
        $this->assertNotSame([], ClientEligibility::creditReasons($this->t->id, $client));

        // Resubmit, reject, resubmit: every step is in the audit history.
        $this->as('officer')->post("/clients/{$client}/kyc/submit", ['reviewer_id' => $this->u['manager']->id])->assertSessionHasNoErrors();
        $this->as('manager')->post("/clients/{$client}/kyc/decision", ['decision' => 'rejected', 'review_type' => 'event_driven',
            'findings' => 'Phone ownership could not be confirmed.', 'kyc_version' => $this->version($client)])->assertSessionHasNoErrors();
        $this->assertSame('rejected', DB::table('client_profiles')->where('id', $client)->value('kyc_status'));
        $this->as('officer')->post("/clients/{$client}/kyc/submit", ['reviewer_id' => $this->u['manager']->id])->assertSessionHasNoErrors();

        $events = $this->events($client);
        foreach (['submitted', 'returned', 'document_added', 'resubmitted', 'document_verified', 'approved', 'profile_changed', 'rejected'] as $expected) {
            $this->assertContains($expected, $events, "KYC event {$expected} missing: " . implode(',', $events));
        }
        $this->assertSame(3, DB::table('client_kyc_reviews')->where('client_id', $client)->count());
        $this->assertTrue(DB::table('client_kyc_events')->where('client_id', $client)->whereNull('actor_id')->doesntExist());
    }

    public function test_self_approval_is_blocked_and_owner_override_is_configurable(): void
    {
        // The officer holds clients.kyc.verify too, so only the maker-checker rule stops them.
        $this->allow($this->u['officer'], 'clients.kyc.verify');
        $client = $this->eligibleClient(['kyc_status' => 'pending', 'status' => 'pending']);
        $doc = $this->upload($client);
        DB::table('client_documents')->where('id', $doc)->update(['verified_by' => $this->u['manager']->id, 'verified_at' => now(), 'status' => 'verified']);
        $this->as('officer')->post("/clients/{$client}/kyc/submit", ['reviewer_id' => $this->u['manager']->id])->assertSessionHasNoErrors();
        $v = $this->version($client);
        $this->as('officer')->post("/clients/{$client}/kyc/decision", ['decision' => 'approved', 'review_type' => 'initial',
            'findings' => 'I approve my own client.', 'kyc_version' => $v])->assertForbidden();

        // Owner override requires a reason and is recorded as an override.
        $this->as('owner')->post("/clients/{$client}/kyc/decision", ['decision' => 'approved', 'review_type' => 'initial',
            'findings' => 'Owner decision in reviewer absence.', 'kyc_version' => $v, 'override_reason' => 'short'])->assertSessionHasErrors();
        $this->setting('kyc.owner_override', false);
        $this->as('owner')->post("/clients/{$client}/kyc/decision", ['decision' => 'approved', 'review_type' => 'initial',
            'findings' => 'Owner decision in reviewer absence.', 'kyc_version' => $v, 'override_reason' => 'Reviewer on leave this week.'])->assertForbidden();
        $this->setting('kyc.owner_override', true);
        $this->as('owner')->post("/clients/{$client}/kyc/decision", ['decision' => 'approved', 'review_type' => 'initial',
            'findings' => 'Owner decision in reviewer absence.', 'kyc_version' => $v, 'override_reason' => 'Reviewer on leave this week.'])
            ->assertSessionHasNoErrors();
        $this->assertSame('approved', DB::table('client_profiles')->where('id', $client)->value('kyc_status'));
        $this->assertStringContainsString('override', strtolower((string) DB::table('client_kyc_events')->where('client_id', $client)
            ->where('action', 'approved')->value('notes')));
    }

    public function test_legacy_verified_records_are_preserved_and_need_an_explicit_interpretation(): void
    {
        $client = $this->eligibleClient(['kyc_status' => 'verified', 'kyc_version' => 0]);
        $this->assertNotSame([], ClientEligibility::creditReasons($this->t->id, $client));
        $this->setting('kyc.legacy_verified_eligible', true);
        $this->assertSame([], ClientEligibility::creditReasons($this->t->id, $client));
        $this->assertSame('verified', DB::table('client_profiles')->where('id', $client)->value('kyc_status')); // untouched
        $this->expectException(ValidationException::class);
        DB::table('client_profiles')->where('id', $client)->update(['status' => 'suspended']);
        ClientEligibility::assertCredit($this->t->id, $client);
    }
}
