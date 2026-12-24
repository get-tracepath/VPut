<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $config = $app['config'];
        $mysql = $config->get('database.connections.mysql');

        // This runs before RefreshDatabase can execute destructive migrations.
        if (! $app->environment('testing') || $app->configurationIsCached()
            || $config->get('database.default') !== 'mysql'
            || ($mysql['database'] ?? null) !== 'vput_test'
            || ($mysql['username'] ?? null) !== 'vput_test'
            || ! in_array($mysql['host'] ?? null, ['mysql-test', '127.0.0.1'], true)
            || ! empty($mysql['url']) || ! empty($mysql['unix_socket'])) {
            throw new RuntimeException('Unsafe test database configuration. Clear configuration cache and use the isolated VPut MySQL test service.');
        }

        return $app;
    }

    // Existing signed-in fixtures have already completed onboarding.
    public function actingAs(\Illuminate\Contracts\Auth\Authenticatable $user, $guard = null)
    {
        \App\RoadAI\Services\Consent::record($user->getAuthIdentifier(), 'fixture');
        return parent::actingAs($user, $guard);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }
}

