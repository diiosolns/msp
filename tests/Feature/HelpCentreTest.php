<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Help\HelpCentreService;
use Tests\TestCase;

/** No database fixtures required. Extend with authenticated route tests for your user model. */
final class HelpCentreTest extends TestCase
{
    public function test_documentation_contains_expected_topics(): void
    {
        $service = app(HelpCentreService::class);
        $this->assertNotNull($service->findTopic('getting-started'));
        $this->assertNotNull($service->findTopic('approvals'));
        $this->assertNotNull($service->findTopic('reports'));
    }

    public function test_search_finds_approval_guide(): void
    {
        $service = app(HelpCentreService::class);
        $results = $service->search('maker-checker');
        $this->assertContains('approvals', array_column($results, 'slug'));
    }

    public function test_invalid_whatsapp_numbers_are_rejected(): void
    {
        $service = app(HelpCentreService::class);
        $this->assertNull($service->whatsappLink('123', 'Test'));
        $this->assertStringStartsWith('https://wa.me/255', $service->whatsappLink('255712345678', 'Test'));
    }
}
