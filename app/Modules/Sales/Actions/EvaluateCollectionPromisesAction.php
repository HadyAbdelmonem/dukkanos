<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\CollectionPromise;
use App\Modules\Sales\Services\CollectionAgingService;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Evaluates open promises (F9.6, E9.9): kept when the customer's
 * outstanding has dropped by at least the promised amount since
 * the promise was made, broken when the promised date passed
 * without that drop. Only `promised → kept/broken` transitions —
 * a kept or broken promise is history and never moves again, so
 * a late payment never un-breaks a broken promise. Idempotent:
 * running it twice changes nothing the second time.
 */
final class EvaluateCollectionPromisesAction extends Action
{
    public function __construct(
        private readonly CollectionAgingService $aging,
    ) {}

    /**
     * @return list<CollectionPromise> the promises whose status changed
     */
    protected function handle(mixed ...$args): array
    {
        /** @var Business $business */
        /** @var User|null $actor */
        [$business, $actor] = $args + [1 => null];

        $businessId = (int) $business->getKey();
        $today = CarbonImmutable::now()->toDateString();

        /** @var list<CollectionPromise> $promises */
        $promises = CollectionPromise::query()
            ->where('business_id', $businessId)
            ->where('status', CollectionPromise::STATUS_PROMISED)
            ->with('customer')
            ->get()
            ->all();

        $changed = [];

        foreach ($promises as $promise) {
            $customer = $promise->customer;

            if ($customer === null) {
                continue;
            }

            $now = BigDecimal::of($this->aging->customerOutstanding($business, $customer));
            $dropped = BigDecimal::of((string) $promise->outstanding_at_promise)->minus($now);
            $promised = BigDecimal::of((string) $promise->amount);

            if ($dropped->isGreaterThanOrEqualTo($promised)) {
                $promise->update([
                    'status' => CollectionPromise::STATUS_KEPT,
                    'resolved_at' => CarbonImmutable::now(),
                ]);
                $changed[] = $promise->fresh();

                if ($actor !== null) {
                    AuditLogger::record('collections.promise_kept', $promise, [
                        'amount' => $promise->amount,
                    ], $actor, $businessId);
                }

                continue;
            }

            if ($promise->promised_date->toDateString() < $today) {
                $promise->update([
                    'status' => CollectionPromise::STATUS_BROKEN,
                    'resolved_at' => CarbonImmutable::now(),
                ]);
                $changed[] = $promise->fresh();

                if ($actor !== null) {
                    AuditLogger::record('collections.promise_broken', $promise, [
                        'amount' => $promise->amount,
                    ], $actor, $businessId);
                }
            }
        }

        return $changed;
    }
}
