<?php

declare(strict_types=1);

namespace Wob\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Wob\Tests\TestCase;

/** A script is stopped, and told when to come back in the shape every error has. */
final class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function testSigningInOverAndOverIsStopped(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/api/auth/google', ['credential' => 'nonsense'])->assertStatus(401);
        }

        $this->postJson('/api/auth/google', ['credential' => 'nonsense'])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'too_many')
            ->assertHeader('Retry-After');

        // Somebody else, from another address, is not affected.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->postJson('/api/auth/google', ['credential' => 'nonsense'])
            ->assertStatus(401);
    }
}
