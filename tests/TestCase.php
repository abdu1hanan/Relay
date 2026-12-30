<?php

namespace Abdu1hanan\Relay\Tests;

use Abdu1hanan\Relay\RelayServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->boolean('is_admin')->default(false);
            $table->boolean('can_use_relay')->default(true);
            $table->timestamps();
        });

        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }

    protected function getPackageProviders($app): array
    {
        return [
            RelayServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        $app['config']->set('relay.user_model', TestUser::class);
        $app['config']->set('relay.middleware', ['web', 'auth']);
        $app['config']->set('relay.can_access', fn ($user) => (bool) $user->can_use_relay);
        $app['config']->set('relay.is_admin', fn ($user) => (bool) $user->is_admin);
        $app['config']->set('relay.broadcasting.enabled', false);
        $app['config']->set('app.key', 'base64:' . base64_encode(random_bytes(32)));
    }

    protected function createUser(array $attributes = []): TestUser
    {
        static $counter = 1;
        $num = $counter++;

        return TestUser::create(array_merge([
            'name' => "User {$num}",
            'email' => "user{$num}@example.com",
            'role_id' => 1,
            'department_id' => 1,
            'is_admin' => false,
            'can_use_relay' => true,
        ], $attributes));
    }
}

class TestUser extends Authenticatable
{
    protected $table = 'users';

    protected $fillable = [
        'name',
        'email',
        'role_id',
        'department_id',
        'is_admin',
        'can_use_relay',
    ];

    protected $casts = [
        'is_admin' => 'boolean',
        'can_use_relay' => 'boolean',
    ];
}
