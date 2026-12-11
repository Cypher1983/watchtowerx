<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use WithFaker;

    private const TESTING_DATABASE = 'watchtowerx_testing';

    /**
     * Tables DatabaseTruncation leaves alone: the default rows their migrations
     * insert. RefreshDatabase does not migrate again within a run, so emptying
     * them would leave every later test without those rows.
     *
     * @var list<string>
     */
    protected array $exceptTables = [
        'alert_sound_events',
        'environment_alert_policies',
        'scheduled_tasks',
    ];

    /**
     * RefreshDatabase wipes whatever database it is pointed at, so abort before any
     * migration runs if a cached config or env override targets a real database.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $config = $app['config'];
        $database = $config->get('database.connections.'.$config->get('database.default').'.database');

        if ($database !== self::TESTING_DATABASE) {
            // PHPUnit still runs tearDown/afterEach hooks after this throws; detach the
            // facades and connections so those hooks cannot touch the wrong database.
            $app['db']->purge();
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication(null);

            throw new RuntimeException(
                "Refusing to run tests against database [{$database}]; expected [".self::TESTING_DATABASE.']. '
                .'An OS-level DB_DATABASE or a cached config overrides phpunit.xml.'
            );
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        // HTTP client retries back off with Sleep; faking it keeps a faked
        // failure from costing seconds. Tests can still assert on the sleeps.
        Sleep::fake();

        // Disable specific middleware that can interfere with testing
        $this->withoutMiddleware([
            \App\Http\Middleware\EnsureAdminAccess::class,
        ]);
        
        // Set up default app configuration for testing
        config(['app.key' => 'base64:' . base64_encode(random_bytes(32))]);
        
        // Configure session for testing
        config(['session.driver' => 'array']);
        
        // Don't disable exception handling by default - tests need proper HTTP responses
        // Only disable when debugging specific issues
    }

    protected function tearDown(): void
    {
        // DatabaseTruncation only empties tables before a test, so the rows it commits
        // would leak into the next RefreshDatabase test on the same (parallel) worker.
        if (isset($this->app) && in_array(DatabaseTruncation::class, class_uses_recursive(static::class), true)) {
            $this->truncateTablesForAllConnections();
        }

        parent::tearDown();

        // Controllers may call set_time_limit() for slow web requests; in the shared
        // test process that limit would otherwise cut off the rest of the suite.
        set_time_limit(0);
    }
    
    /**
     * Create permissions and roles for tests that need them
     */
    protected function seedPermissions(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
    }
}
