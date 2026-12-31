<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Checkout bersih belum tentu punya hasil `npm run build`; test
        // tidak boleh bergantung pada manifest Vite.
        $this->withoutVite();
    }
}
