<?php

use App\Models\AuditLog;
use App\Shared\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('records who did what to which record, with before/after values', function () {
    $actor = createUser(['name' => 'Hady']);
    $subject = createUser(['name' => 'Mona']);

    $entry = AuditLogger::record(
        'user.updated',
        $subject,
        ['name' => ['old' => 'Mona', 'new' => 'Mona Ali']],
        $actor,
        businessId(),
    );

    expect($entry->action)->toBe('user.updated')
        ->and($entry->auditable_type)->toBe($subject->getMorphClass())
        ->and($entry->auditable_id)->toBe($subject->getKey())
        ->and($entry->user_id)->toBe($actor->getKey())
        ->and($entry->business_id)->toBeInt()
        ->and($entry->changes)->toBe(['name' => ['old' => 'Mona', 'new' => 'Mona Ali']])
        ->and($entry->created_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'user.updated')->count())->toBe(1);

    // The morph resolves back to the audited record.
    expect($entry->auditable->is($subject))->toBeTrue();
});

it('records entries without an actor or changes', function () {
    $subject = createUser();

    $entry = AuditLogger::record('user.created', $subject);

    expect($entry->user_id)->toBeNull()
        ->and($entry->business_id)->toBeNull()
        ->and($entry->changes)->toBeNull();
});

it('does not set an updated_at timestamp (audit rows are immutable)', function () {
    $entry = AuditLogger::record('user.created', createUser());

    expect($entry->getAttributes())->not->toHaveKey('updated_at');
});
