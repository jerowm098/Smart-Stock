<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Jira SS-220 (Parent SS-202: Gemini as Primary AI Provider with Ollama Fallback)
 * [Testing] Test suggestions with Gemini, with Gemini failing (Ollama fallback), and with no keys configured
 */
class SS_220_GeminiPrimaryOllamaFallbackTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create([
            'name' => 'AI Admin',
            'username' => 'aiadmin',
            'email' => 'aiadmin@example.com',
            'password' => Hash::make('123456'),
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    public function test_ss220_gemini_primary_succeeds(): void
    {
        $admin = $this->admin();

        config()->set('services.gemini.key', 'test-gemini-key');
        config()->set('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta/openai');
        config()->set('services.gemini.models', ['gemini-3.5-flash-lite']);
        config()->set('services.ollama.key', 'test-ollama-key');
        config()->set('services.ollama.base_url', 'https://ollama.com/v1');
        config()->set('services.ollama.models', ['gemma4:31b-cloud']);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode(['name' => 'Common Wire Nails', 'category' => 'Fasteners', 'price' => 85]),
                    ],
                ]],
            ], 200),
        ]);

        $this->actingAs($admin)->postJson('/api/inventory/suggest', ['name' => 'pako', 'unit' => 'kilogram'])
            ->assertOk()
            ->assertJsonPath('provider', 'Gemini');
    }

    public function test_ss220_gemini_failure_falls_back_to_ollama(): void
    {
        $admin = $this->admin();

        config()->set('services.gemini.key', 'test-gemini-key');
        config()->set('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta/openai');
        config()->set('services.gemini.models', ['gemini-3.5-flash-lite']);
        config()->set('services.ollama.key', 'test-ollama-key');
        config()->set('services.ollama.base_url', 'https://ollama.com/v1');
        config()->set('services.ollama.models', ['gemma4:31b-cloud']);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => 'down'], 500),
            'ollama.com/*' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode(['name' => 'Common Wire Nails', 'category' => 'Fasteners', 'price' => 80]),
                    ],
                ]],
            ], 200),
        ]);

        $this->actingAs($admin)->postJson('/api/inventory/suggest', ['name' => 'pako', 'unit' => 'kilogram'])
            ->assertOk()
            ->assertJsonPath('provider', 'Ollama');
    }

    public function test_ss220_no_keys_configured_handles_gracefully(): void
    {
        $admin = $this->admin();

        config()->set('services.gemini.key', '');
        config()->set('services.ollama.key', '');

        $noKeyRes = $this->actingAs($admin)->postJson('/api/inventory/suggest', ['name' => 'pako']);
        $this->assertNotEquals(500, $noKeyRes->getStatusCode());
    }
}
