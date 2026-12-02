<?php

namespace Tests\Feature;

use Tests\TestCase;

final class CoreSmokeTest extends TestCase
{
    public function test_health_endpoint(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_inertia_preview(): void
    {
        $this->withoutVite();
        $this->get('/')->assertOk()->assertInertia(
            fn ($page) => $page->component('Core/Welcome')->where('phase', '05-core')
        );
    }

    public function test_json_envelope_and_headers(): void
    {
        $response = $this->getJson('/internal/v1/core/status');
        $response->assertOk()
            ->assertJsonPath('data.status', 'foundation')
            ->assertJsonStructure(['data', 'meta' => ['request_id']])
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($response->json('meta.request_id'), $response->headers->get('X-Request-ID'));
    }

    public function test_unknown_internal_route_has_safe_error_envelope(): void
    {
        $this->getJson('/internal/v1/missing')
            ->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND')
            ->assertJsonStructure(['error' => ['code', 'message'], 'meta' => ['request_id']]);
    }

    public function test_no_public_registration_route(): void
    {
        $this->get('/register')->assertNotFound();
    }
}
