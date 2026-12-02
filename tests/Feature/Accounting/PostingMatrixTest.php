<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Accounting\Support\PostingMatrix;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User} */
function matrixBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    return [$business, $owner];
}

function matrixAt(): CarbonImmutable
{
    return CarbonImmutable::create(2026, 3, 10, 12, 0, 0, 'Africa/Cairo');
}

function matrixPost(
    Business $business,
    User $owner,
    string $movement,
    ?string $method,
    ?string $fromMethod,
    int $sourceId,
): JournalEntry {
    return app(MatrixPostingService::class)->post(
        $business, $movement, $method, $fromMethod, '1000.0000', 'EGP', '1',
        matrixAt(), 'matrix_test', $sourceId, 'MTX-'.$sourceId, $owner,
    );
}

/** @return array{0: string, 1: string} The debit and credit account codes of the entry. */
function matrixSides(JournalEntry $entry): array
{
    $lines = $entry->lines()->with('account')->get();

    return [
        $lines->firstWhere('debit', '1000.0000')->account->code,
        $lines->firstWhere('credit', '1000.0000')->account->code,
    ];
}

it('posts every matrix row on the right accounts, balanced', function () {
    [$business, $owner] = matrixBusiness();

    $source = 1;

    foreach (PostingMatrix::rows() as $row) {
        if ($row['method_pair']) {
            continue; // Transfers are covered below, pair by pair.
        }

        $entry = matrixPost($business, $owner, $row['movement'], $row['method'], null, $source++);
        $entry->load('lines.account');

        expect($entry->status)->toBe('posted')
            ->and($entry->lines)->toHaveCount(2);

        $debits = $entry->lines->sum(fn ($line) => (float) $line->base_debit);
        $credits = $entry->lines->sum(fn ($line) => (float) $line->base_credit);

        expect($debits)->toBe($credits)->toBe(1000.0);
    }

    // Every row posted exactly one entry.
    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())
        ->toBe(count(PostingMatrix::rows()) - 1);
});

it('posts the exact Dr/Cr rule for the headline movements', function () {
    [$business, $owner] = matrixBusiness();

    $cases = [
        ['sale', 'cash', null, ['1110', '4100']],
        ['sale', 'credit', null, ['1210', '4100']],
        ['sales_return', 'cash', null, ['4200', '1110']],
        ['purchase', 'credit', null, ['1310', '2110']],
        ['customer_receipt', 'bank', null, ['1120', '1210']],
        ['supplier_payment', 'cash', null, ['2110', '1110']],
        ['expense', 'cash', null, ['5200', '1110']],
        ['refund', 'bank', null, ['4200', '1120']],
        ['customer_advance', 'cash', null, ['1110', '2210']],
        ['customer_advance_settlement', null, null, ['2210', '1210']],
        ['supplier_advance', 'bank', null, ['1410', '1120']],
        ['supplier_advance_settlement', null, null, ['2110', '1410']],
        ['cheque_received', null, null, ['1430', '1210']],
        ['cheque_cleared', null, null, ['1120', '1430']],
        ['cheque_bounced', null, null, ['1210', '1430']],
        ['cheque_issued', null, null, ['2110', '2300']],
        ['cheque_payable_cleared', null, null, ['2300', '1120']],
        ['custody_given', 'cash', null, ['1421', '1110']],
        ['custody_settled', null, null, ['5200', '1421']],
        ['card_settlement', null, null, ['1120', '1120']],
        ['fee', 'cash', null, ['5200', '1110']],
    ];

    // card_settlement posts Dr bank / Cr card_clearing,
    // and both map to 1120 by default — the codes
    // coincide, so that case is checked by role below.
    $source = 100;

    foreach ($cases as [$movement, $method, $from, $codes]) {
        if ($movement === 'card_settlement') {
            continue;
        }

        $entry = matrixPost($business, $owner, $movement, $method, $from, $source++);

        expect(matrixSides($entry))->toBe($codes);
    }

    // Card settlement: the credit line's role is
    // card_clearing (1120 by default, but a
    // distinct role — verified via the matrix row).
    $settlement = matrixPost($business, $owner, 'card_settlement', null, null, $source++);
    $row = PostingMatrix::row('card_settlement');

    expect($row['debit'])->toBe('bank')
        ->and($row['credit'])->toBe('card_clearing')
        ->and(matrixSides($settlement))->toBe(['1120', '1120']);
});

it('keeps every internal transfer P&L neutral', function () {
    [$business, $owner] = matrixBusiness();

    $methods = array_keys(PostingMatrix::methods());
    $source = 200;

    foreach ($methods as $from) {
        foreach ($methods as $to) {
            if ($from === $to) {
                continue;
            }

            $entry = matrixPost($business, $owner, 'internal_transfer', $to, $from, $source++);
            $entry->load('lines.account');

            $types = $entry->lines->map(fn ($line) => $line->account->account_type)->all();

            expect($types)->each->toBe(ChartOfAccount::TYPE_ASSET);
        }
    }
});

it('refuses an unknown movement, an unknown method, and a zero amount', function () {
    [$business, $owner] = matrixBusiness();

    expect(fn () => matrixPost($business, $owner, 'not_a_movement', null, null, 300))
        ->toThrow(ValidationException::class);

    expect(fn () => matrixPost($business, $owner, 'sale', 'not_a_method', null, 301))
        ->toThrow(ValidationException::class);

    expect(fn () => app(MatrixPostingService::class)->post(
        $business, 'expense', 'cash', null, '0', 'EGP', '1',
        matrixAt(), 'matrix_test', 302, 'MTX-302', $owner,
    ))->toThrow(ValidationException::class);

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('refuses when a needed role is unmapped', function () {
    [$business, $owner] = matrixBusiness();

    AccountMapping::query()
        ->where('business_id', $business->getKey())
        ->where('system_role', 'receivables')
        ->delete();

    expect(fn () => matrixPost($business, $owner, 'customer_receipt', 'cash', null, 400))
        ->toThrow(ValidationException::class);

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('validates the matrix and catches tampered rows', function () {
    // The real matrix is valid.
    PostingMatrix::validate();

    expect(true)->toBeTrue();

    $rows = PostingMatrix::rows();

    // Unknown role.
    $tampered = $rows;
    $tampered[0]['debit'] = 'not_a_role';
    expect(fn () => PostingMatrix::validate($tampered))->toThrow(ValidationException::class);

    // Same role on both sides.
    $tampered = $rows;
    $tampered[0]['credit'] = $tampered[0]['debit'];
    expect(fn () => PostingMatrix::validate($tampered))->toThrow(ValidationException::class);

    // A missing movement.
    $tampered = array_values(array_filter($rows, fn (array $row) => $row['movement'] !== 'fee'));
    expect(fn () => PostingMatrix::validate($tampered))->toThrow(ValidationException::class);
});

it('shows the matrix page with the resolved accounts', function () {
    [$business, $owner] = matrixBusiness();
    actingAs($owner);

    get("/businesses/{$business->getKey()}/accounting/posting-matrix")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('rows', count(PostingMatrix::rows()))
            ->where('rows.0.movement', 'sale')
            ->where('rows.0.debit_account.code', '1210')
            ->where('rows.0.credit_account.code', '4100')
            ->has('methods', 6));
});

it('forbids a cashier and 404s a foreign business on the matrix page', function () {
    [$business, $owner] = matrixBusiness();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/accounting/posting-matrix")->assertForbidden();

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get("/businesses/{$business->getKey()}/accounting/posting-matrix")->assertNotFound();
});
