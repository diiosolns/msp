<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Support\FormOptions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Guided selects instead of typed codes, clients, KYC and lending: KYC requirement and client document types share
 * one document-type list, collateral type and currency are selects, and relationship, group role, nationality and
 * region are searchable lists with "Other (type it)". Relationships and group roles are configurable through the
 * platform setting options.<list>. Hidden JSON fields (KYC validation rules, loan product GL mapping) keep their stored
 * values.
 */
final class GuidedSelectClientsKycTest extends MariaDbTestCase
{
    use Phase4Fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase4();
        Storage::fake('local');
    }

    private function register(array $data = []): int
    {
        $this->as('officer')->post('/clients', $data + ['branch_id' => $this->t->branch_id, 'client_type' => 'individual',
            'first_name' => 'Neema', 'last_name' => 'Mushi', 'phone' => '+255711000001',
            'next_of_kin' => [['full_name' => 'Juma Kin', 'relationship' => 'Sibling', 'phone' => '+255711000002']]])
            ->assertSessionHasNoErrors();
        return (int) DB::table('client_profiles')->where('tenant_id', $this->t->id)->max('id');
    }

    public function test_kyc_requirement_form_lists_document_types_and_hides_the_validation_json(): void
    {
        $form = $this->as('owner')->get(route('tenant.kyc-requirements.create'))->assertOk();
        foreach (FormOptions::documentTypes() as $value => $label) {
            $form->assertSee('value="' . $value . '"', false)->assertSee($label);
        }
        $form->assertDontSee('validation_rules_json')->assertDontSee('Validation rules (JSON)');

        $this->as('owner')->post(route('tenant.kyc-requirements.store'), ['document_type' => 'Document Type 1', 'is_required' => 1, 'expiry_required' => 0])
            ->assertSessionHasErrors('document_type');
        $this->as('owner')->post(route('tenant.kyc-requirements.store'), ['document_type' => 'passport', 'is_required' => 1, 'expiry_required' => 1])
            ->assertSessionHasNoErrors();
        $this->as('owner')->get(route('tenant.kyc-requirements.index'))->assertSee('Passport');
        // A type already configured is not offered again.
        $this->as('owner')->get(route('tenant.kyc-requirements.create'))->assertDontSee('<option value="passport">', false);
    }

    public function test_editing_a_kyc_requirement_keeps_its_old_type_and_stored_validation_rules(): void
    {
        $id = DB::table('tenant_kyc_requirements')->insertGetId(['tenant_id' => $this->t->id, 'document_type' => 'NIDA', 'is_required' => 1,
            'validation_rules' => json_encode(['min_age' => 18]), 'expiry_required' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->as('owner')->get(route('tenant.kyc-requirements.edit', $id))->assertOk()->assertSee('(old value: NIDA)');
        $this->as('owner')->put(route('tenant.kyc-requirements.update', $id), ['document_type' => 'NIDA', 'is_required' => 0, 'expiry_required' => 1])
            ->assertSessionHasNoErrors();
        $row = DB::table('tenant_kyc_requirements')->where('id', $id)->first();
        $this->assertSame(['NIDA', 0, 1], [$row->document_type, (int) $row->is_required, (int) $row->expiry_required]);
        $this->assertSame(['min_age' => 18], json_decode($row->validation_rules, true));
    }

    public function test_client_document_type_lists_required_types_first_and_refuses_unknown_types(): void
    {
        DB::table('tenant_kyc_requirements')->insert(['tenant_id' => $this->t->id, 'document_type' => 'NIDA', 'is_required' => 1,
            'expiry_required' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $client = $this->register();
        $form = $this->as('officer')->get('/clients/documents/create')->assertOk();
        $form->assertSee('<optgroup label="Required by your institution">', false)->assertSee('<option value="NIDA">', false)
            ->assertSee('<optgroup label="Other document types">', false)->assertSee('Bank statement');

        $upload = fn (string $type) => $this->as('officer')->post('/clients/documents', ['client_id' => $client, 'document_type' => $type,
            'document_file' => UploadedFile::fake()->create('id.pdf', 20, 'application/pdf'), 'status' => 'pending']);
        $upload('Driving permit')->assertSessionHasErrors('document_type');
        $upload('Bank Statement')->assertSessionHasNoErrors();   // matched to the listed value ignoring case
        $this->assertSame('bank_statement', DB::table('client_documents')->where('client_id', $client)->value('document_type'));
        $this->as('officer')->get(route('clients.documents.index'))->assertSee('Bank statement');
    }

    public function test_collateral_type_and_currency_are_selects(): void
    {
        DB::table('sys_currencies')->updateOrInsert(['code' => 'TZS'], ['name' => 'Tanzanian Shilling', 'decimal_places' => 2, 'active' => true]);
        $client = $this->register();
        $this->as('officer')->get(route('clients.collaterals.create'))->assertOk()
            ->assertSee('<option value="Vehicle">', false)->assertSee('TZS — Tanzanian Shilling')->assertDontSee('<datalist', false);
        $post = fn (array $o) => $this->as('officer')->post('/clients/collaterals', $o + ['client_id' => $client, 'collateral_type' => 'Land',
            'description' => 'Plot 12', 'estimated_value' => '5000000', 'currency_code' => 'TZS', 'status' => 'active']);
        $post(['collateral_type' => 'Jewellery'])->assertSessionHasErrors('collateral_type');
        $post(['currency_code' => 'QQQ'])->assertSessionHasErrors('currency_code');
        $post(['collateral_type' => 'machinery'])->assertSessionHasNoErrors();
        $this->assertSame('Machinery', DB::table('client_collaterals')->where('client_id', $client)->value('collateral_type'));
    }

    public function test_client_form_offers_nationalities_regions_and_relationships_with_other(): void
    {
        $form = $this->as('officer')->get('/clients/create')->assertOk();
        $form->assertSee('<option value="Tanzanian" selected>', false)->assertSee('<option value="Kenyan">', false)
            ->assertSee('<option value="Mjini Magharibi">', false)->assertSee('Other (outside Tanzania)')
            ->assertSee('<option value="Spouse">', false)->assertSee('name="next_of_kin[__INDEX__][relationship_other]"', false);
        $this->assertCount(31, FormOptions::tanzaniaRegions());

        $client = $this->register(['nationality' => FormOptions::OTHER, 'nationality_other' => 'Comorian-French', 'region' => FormOptions::OTHER,
            'region_other' => 'Nairobi County', 'next_of_kin' => [['full_name' => 'Mama Kin', 'relationship' => FormOptions::OTHER,
                'relationship_other' => 'Godmother', 'phone' => '+255711000009']]]);
        $this->assertSame('Comorian-French', DB::table('client_profiles')->where('id', $client)->value('nationality'));
        $this->assertSame('Nairobi County', DB::table('client_addresses')->where('client_id', $client)->value('region'));
        $this->assertSame('Godmother', DB::table('client_contacts')->where('client_id', $client)->value('relationship'));

        // A typed value outside the list is shown in the "Other" box on edit.
        $this->as('officer')->get(route('clients.edit', $client))->assertOk()->assertSee('value="Comorian-French"', false);
    }

    public function test_guarantor_relationship_and_group_role_lists_are_configurable(): void
    {
        DB::table('sys_settings')->insert(['key' => 'options.relationships', 'value' => json_encode(['Spouse', 'In-law']), 'is_secret' => false,
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('sys_settings')->insert(['key' => 'options.group_roles', 'value' => json_encode(['chair' => 'Mwenyekiti', 'member' => 'Mwanachama']),
            'is_secret' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(['Spouse' => 'Spouse', 'In-law' => 'In-law'], FormOptions::relationships());
        $this->as('officer')->get(route('clients.guarantors.create'))->assertOk()->assertSee('<option value="In-law">', false)
            ->assertDontSee('<option value="Business partner">', false)->assertSee('Other (type it)');

        $client = $this->register();
        $this->as('officer')->post('/clients/guarantors', ['client_id' => $client, 'full_name' => 'Baraka G', 'phone' => '+255722000000',
            'relationship' => FormOptions::OTHER, 'relationship_other' => 'Neighbour', 'status' => 'active'])->assertSessionHasNoErrors();
        $this->assertSame('Neighbour', DB::table('client_guarantors')->where('client_id', $client)->value('relationship'));

        $group = DB::table('client_groups')->insertGetId(['tenant_id' => $this->t->id, 'branch_id' => $this->t->branch_id, 'group_code' => 'GRP-9',
            'name' => 'Upendo', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->as('owner')->get(route('clients.groups.members', $group))->assertOk()->assertSee('Mwenyekiti');
        $this->as('owner')->post(route('clients.groups.members.store', $group), ['client_id' => $client, 'role' => 'chair',
            'joined_at' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('chair', DB::table('client_group_members')->where('group_id', $group)->value('role'));
    }

    public function test_loan_product_form_no_longer_edits_the_unused_gl_mapping_json_and_keeps_it(): void
    {
        $this->allow($this->u['manager'], 'loans.products.update');
        $product = $this->product();
        DB::table('loan_products')->where('id', $product)->update(['gl_mapping' => json_encode(['loan_receivable' => 1001])]);
        $this->as('manager')->get(route('loans.products.edit', $product))->assertOk()->assertDontSee('GL Mapping (JSON')
            ->assertSee('Accounting for this product is set in');
        $this->as('manager')->get(route('loans.products.show', $product))->assertOk()->assertDontSee('loan_receivable');
        $row = (array) DB::table('loan_products')->where('id', $product)->first();
        $payload = array_intersect_key($row, array_flip(['name', 'description', 'currency_code', 'min_principal', 'max_principal', 'min_term',
            'max_term', 'term_unit', 'interest_method', 'annual_interest_rate', 'repayment_frequency', 'grace_period_days', 'status']));
        $payload = ['term_unit' => 'months', 'allow_early_repayment' => 1, 'allow_rescheduling' => 0, 'requires_guarantor' => 0,
            'requires_collateral' => 0] + $payload;
        $this->as('manager')->put(route('loans.products.update', $product), ['name' => 'Renamed product', 'gl_mapping' => '{"x":1}'] + $payload)
            ->assertSessionHasNoErrors();
        $this->assertSame(['loan_receivable' => 1001], json_decode((string) DB::table('loan_products')->where('id', $product)->value('gl_mapping'), true));
    }
}
