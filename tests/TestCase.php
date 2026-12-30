<?php

namespace GeneroWP\DataLayer\Tests;

use WP_UnitTestCase;

abstract class TestCase extends WP_UnitTestCase
{
    protected function requirePlugin(bool $loaded, string $name, bool $commercial = false): void
    {
        if ($loaded) {
            return;
        }
        if (getenv($commercial ? 'GDS_DATALAYER_REQUIRE_COMMERCIAL' : 'GDS_DATALAYER_REQUIRE_FREE')) {
            $this->fail("{$name} isn't loaded.");
        }
        $this->markTestSkipped("{$name} isn't loaded.");
    }
}
