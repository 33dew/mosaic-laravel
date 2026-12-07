<?php

namespace Mosaic\Tests;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Gate;
use Mosaic\Tests\Fixtures\Policies\TeamPolicy;
use Mosaic\Tests\Fixtures\Team;

abstract class TenancyTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Gate::policy(Team::class, TeamPolicy::class);
    }

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('mosaic.tenancy', [
            'enabled' => true,
            'model' => Team::class,
            'column' => 'team_id',
            'route_parameter' => 'team',
        ]);
    }
}
