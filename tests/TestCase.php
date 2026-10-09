<?php

namespace Mmoollllee\Cms\Tests;

use Illuminate\Foundation\Application;
use Mmoollllee\Cms\Cms;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as Orchestra;

/**
 * Runs the engine inside the workbench's host app — no site layer installed.
 */
abstract class TestCase extends Orchestra
{
    use WithWorkbench;

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        $connection = $app['config']->get('database.default');
        $app['config']->set("database.connections.{$connection}.foreign_key_constraints", true);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        // The engine's wiring lives in static registries; the workbench registers
        // it again on the next app boot.
        Cms::flush();
    }
}
