<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;

abstract class TestCase extends BaseTestCase
{
    /**
     * Trusted hosts are kept on the request class itself, and set whenever a test runs the app
     * as a server (e.g. APP_ENV=staging), so clear them before the next test.
     */
    protected function tearDown(): void
    {
        Request::setTrustedHosts([]);

        parent::tearDown();
    }

    /**
     * Forget what the Hub remembers for a single request or queued job, as happens between two
     * of them. Needed after writing straight to a table the Hub has already read.
     */
    protected function startNewRequest(): void
    {
        $this->app->forgetScopedInstances();
    }
}
