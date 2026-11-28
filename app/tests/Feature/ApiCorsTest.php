<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiCorsTest extends TestCase
{
    public function test_crm_origin_can_preflight_auth_post_requests(): void
    {
        config([
            'cors.allowed_origins' => [
                'https://crm.pigworldsmart.com',
                'https://buyers.pigworldsmart.com',
            ],
        ]);

        $this->withHeaders([
            'Origin' => 'https://crm.pigworldsmart.com',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'content-type',
        ])->options('/api/v1/auth/login')
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'https://crm.pigworldsmart.com')
            ->assertHeader('Access-Control-Allow-Methods');
    }

    public function test_auth_api_response_includes_cors_header_for_crm_origin(): void
    {
        config([
            'cors.allowed_origins' => [
                'https://crm.pigworldsmart.com',
                'https://buyers.pigworldsmart.com',
            ],
        ]);

        $this->withHeader('Origin', 'https://crm.pigworldsmart.com')
            ->postJson('/api/v1/auth/forgot-password', [])
            ->assertUnprocessable()
            ->assertHeader('Access-Control-Allow-Origin', 'https://crm.pigworldsmart.com');
    }

    public function test_unlisted_origin_does_not_receive_cors_access(): void
    {
        config([
            'cors.allowed_origins' => [
                'https://crm.pigworldsmart.com',
                'https://buyers.pigworldsmart.com',
            ],
        ]);

        $this->withHeader('Origin', 'https://untrusted.example')
            ->postJson('/api/v1/auth/forgot-password', [])
            ->assertUnprocessable()
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}
