<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * Feature tests assert server behavior, so they never need built assets.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * Rigwarden depends on every Fortify feature these tests cover, so turning
     * one off must fail the suite instead of quietly skipping its tests.
     */
    protected function requireFortifyFeature(string $feature): void
    {
        $this->assertTrue(Features::enabled($feature), "Fortify feature [{$feature}] must stay enabled.");
    }
}
