<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiStatusTest extends TestCase
{
    public function test_status_returns_the_expected_json_without_authentication(): void
    {
        $response = $this->getJson('/api/status');

        $response->assertStatus(200);
        $response->assertExactJson([
            'data' => null,
            'message' => 'API is working',
            'status' => 200,
        ]);
    }
}
