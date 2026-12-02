<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Jira SS-151 (Parent SS-119: Set up Staging and Production environments - Render + Supabase)
 * [Testing] Dry-run pre-deploy checklist against Staging
 */
class SS_151_StagingPreDeployChecklistTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss151_pre_deploy_health_public_stats_and_render_yaml_safety(): void
    {
        // Health endpoint returns 200 OK JSON
        $this->getJson('/up')
            ->assertOk()
            ->assertJson(['status' => 'ok']);

        // Public stats endpoint works without auth
        $this->getJson('/api/public/stats')
            ->assertOk()
            ->assertJsonStructure([
                'product_count',
                'supplier_count',
                'sale_count',
                'stock_received_units',
            ]);

        // render.yaml exists and does not hardcode secrets in non-comment lines
        $renderYamlPath = base_path('../render.yaml');
        $this->assertFileExists($renderYamlPath);
        $yaml = (string) file_get_contents($renderYamlPath);
        $nonCommentYaml = implode("\n", array_filter(
            explode("\n", $yaml),
            fn (string $line) => ! str_starts_with(ltrim($line), '#')
        ));
        $this->assertStringContainsString('SUPABASE_DB_HOST', $nonCommentYaml);
        $this->assertStringContainsString('sync: false', $nonCommentYaml);
        $this->assertStringNotContainsString('xkeysib-', $nonCommentYaml);
        $this->assertStringNotContainsString('xnd_development_', $nonCommentYaml);
    }
}
