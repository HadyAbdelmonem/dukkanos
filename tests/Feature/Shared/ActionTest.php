<?php

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('runs handle() inside a transaction and rolls back on failure', function () {
    $action = new class extends Action
    {
        protected function handle(mixed ...$args): mixed
        {
            User::factory()->create(['email' => 'rolled-back@example.com']);

            throw new RuntimeException('simulated failure');
        }
    };

    expect(fn () => $action())->toThrow(RuntimeException::class)
        ->and(User::query()->where('email', 'rolled-back@example.com')->count())->toBe(0);
});

it('shares the outer transaction with nested actions', function () {
    $inner = new class extends Action
    {
        protected function handle(mixed ...$args): mixed
        {
            return User::factory()->create(['email' => 'nested@example.com']);
        }
    };

    $outer = new class($inner) extends Action
    {
        public function __construct(private readonly Action $inner) {}

        protected function handle(mixed ...$args): mixed
        {
            ($this->inner)();

            throw new RuntimeException('outer failure');
        }
    };

    expect(fn () => $outer())->toThrow(RuntimeException::class)
        ->and(User::query()->where('email', 'nested@example.com')->count())->toBe(0);
});

it('returns the value of handle() on success', function () {
    $action = new class extends Action
    {
        protected function handle(mixed ...$args): mixed
        {
            return User::factory()->create(['email' => 'kept@example.com'])->email;
        }
    };

    expect($action())->toBe('kept@example.com')
        ->and(User::query()->where('email', 'kept@example.com')->count())->toBe(1);
});
