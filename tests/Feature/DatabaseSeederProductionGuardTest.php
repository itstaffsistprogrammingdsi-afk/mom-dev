<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DatabaseSeederProductionGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_is_rejected_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('production');

        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--no-interaction' => true, '--force' => true]);
    }
}
