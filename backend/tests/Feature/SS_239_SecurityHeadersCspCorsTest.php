<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Jira SS-239 (Parent SS-208: Security Headers, CSP & CORS Hardening - OWASP ZAP Audit)
 * [Testing] Verify security headers, strict API CSP, and no wildcard CORS
 */
class SS_239_SecurityHeadersCspCorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_ss239_api_responses_include_security_headers_and_block_wildcard_cors(): void
    {
        $res = $this->getJson('/api/public/stats', [
            'Origin' => 'https://evil.example.com',
        ]);

        $res->assertOk();
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
        $this->assertSame('DENY', $res->headers->get('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $res->headers->get('Referrer-Policy'));
        $this->assertStringContainsString("default-src 'none'", (string) $res->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertNull($res->headers->get('X-Powered-By'));
        $this->assertNotSame('*', $res->headers->get('Access-Control-Allow-Origin'));
    }
}
