<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use Illuminate\Support\Facades\File;

/** Phase 9 (installation and handover): defects V1‑D99…D102 and release hygiene checks. */
final class ReleaseHandoverTest extends MariaDbTestCase
{
    use Phase7Fixtures;

    /** V1‑D99: every `ti ti-*` icon a view uses is in the generated icons.css, which every layout loads. */
    public function test_icon_stylesheet_is_current_and_loaded(): void
    {
        exec('php '.escapeshellarg(base_path('tools/v1/ui/build_icons.php')).' --check 2>&1', $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));
        foreach (['tenant', 'auth', 'marketing'] as $layout) {
            $this->assertStringContainsString("assets/msp/icons.css", File::get(resource_path("views/layouts/{$layout}.blade.php")), $layout);
        }
        $this->get('/login')->assertOk()->assertSee('assets/msp/icons.css', false);
    }

    /** V1‑D100: no PHP file emits bytes before `<?php` (it started every response with a stray newline). */
    public function test_no_php_source_starts_with_output(): void
    {
        $bad = [];
        foreach (['app', 'bootstrap', 'config', 'database', 'routes'] as $dir) {
            foreach (File::allFiles(base_path($dir)) as $file) {
                if (str_ends_with($file->getFilename(), '.php') && !str_ends_with($file->getFilename(), '.blade.php')
                    && !str_starts_with($file->getContents(), '<?php')) {
                    $bad[] = $file->getRelativePathname();
                }
            }
        }
        $this->assertSame([], $bad);
        $this->assertStringStartsWith('<!', ltrim($this->get('/login')->getContent(), "\u{FEFF}"));
        $this->assertStringStartsWith('<!', $this->get('/login')->getContent(), 'The first byte of a page is the doctype.');
    }

    /** V1‑D101: one class per name; seeders and controllers comply with PSR-4 (no stale copies). */
    public function test_no_duplicate_or_misplaced_classes(): void
    {
        $seen = [];
        $wrong = [];
        foreach ([['app', 'App\\'], ['database/seeders', 'Database\\Seeders\\'], ['database/factories', 'Database\\Factories\\']] as [$dir, $prefix]) {
            if (!is_dir(base_path($dir))) {
                continue;
            }
            foreach (File::allFiles(base_path($dir)) as $file) {
                if (!str_ends_with($file->getFilename(), '.php') || str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }
                $src = $file->getContents();
                if (!preg_match('/^namespace\s+([^;]+);/m', $src, $ns) || !preg_match('/^(?:final |abstract |readonly )*(?:class|trait|interface|enum)\s+(\w+)/m', $src, $cls)) {
                    continue;
                }
                $fqcn = $ns[1].'\\'.$cls[1];
                $expected = $prefix.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
                if ($fqcn !== $expected) {
                    $wrong[] = $file->getRelativePathname()." declares {$fqcn}";
                }
                $seen[$fqcn][] = $file->getRelativePathname();
            }
        }
        $this->assertSame([], $wrong);
        $this->assertSame([], array_filter($seen, fn ($files) => count($files) > 1));
        // V1-D103: the settings seeder wrote to a `settings` table that does not exist, values nothing reads.
        $this->assertFileDoesNotExist(database_path('seeders/MicrofinanceSettingsSeeder.php'));
        $this->assertNull(config('microfinance_access.settings'));
    }

    /** V1‑D102: an institution owner without a role row is labelled as owner in the sidebar, as in the navbar. */
    public function test_owner_is_labelled_in_the_sidebar(): void
    {
        $this->bootPhase7();
        $html = $this->asMember($this->u['owner'], $this->t->id)->get('/dashboard')->assertOk()->getContent();
        if (!\Illuminate\Support\Facades\DB::table('sys_user_roles')->where('user_id', $this->u['owner']->id)->exists()) {
            $this->assertStringNotContainsString('No Role Assigned', $html);
            $this->assertStringContainsString('Institution Owner', $html);
        } else {
            $this->assertStringNotContainsString('No Role Assigned', $html);
        }
    }

    /** In-app help carries the Phase 9 reconciliation and two-factor guidance, and the manual mirrors it. */
    public function test_help_centre_has_reconciliation_and_two_factor_guides(): void
    {
        $this->bootPhase7();
        $member = $this->asMember($this->u['owner'], $this->t->id);
        $member->get('/help/docs/reconciliation')->assertOk()
            ->assertSee('Period cut-off')->assertSee('Next-period carry-forward')->assertSee('Approval and approved export');
        $member->get('/help/docs/getting-started')->assertOk()->assertSee('Turn on two-factor sign-in');
        $manual = File::get(base_path('docs/USER_MANUAL.md'));
        foreach (config('microfinance_docs') as $guide) {
            $this->assertStringContainsString('## '.$guide['title'], $manual, $guide['slug']);
        }
    }
}
