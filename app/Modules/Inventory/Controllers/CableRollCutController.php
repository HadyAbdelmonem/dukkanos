<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Inventory\Actions\CutCableRollAction;
use App\Modules\Inventory\Actions\DamageCableRollAction;
use App\Modules\Inventory\Actions\ReturnCableRollAction;
use App\Modules\Inventory\Actions\TransferCableRollAction;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Requests\CutCableRollRequest;
use App\Modules\Inventory\Requests\TransferCableRollRequest;
use App\Modules\Inventory\Support\StockAdjustmentReason;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * The cable-roll cut workflow (F6.12):
 * cut / transfer / damage / scrap /
 * return. Every method gates on
 * `stock.manage` — the actions post
 * stock movements.
 */
final class CableRollCutController
{
    use ResolvesBusiness;

    public function cut(int $business, int $roll, CutCableRollRequest $request): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $rollModel = $this->rollFor($businessModel->getKey(), $roll);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        app(CutCableRollAction::class)($rollModel, [
            'length_m' => $request->validated()['length_m'],
        ], $request->user());

        return redirect()->route('businesses.catalog.cable_rolls.show', [$businessModel->getKey(), $rollModel->getKey()]);
    }

    public function transfer(int $business, int $roll, TransferCableRollRequest $request): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $rollModel = $this->rollFor($businessModel->getKey(), $roll);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        app(TransferCableRollAction::class)($rollModel, (int) $request->validated()['to_warehouse_id'], $request->user());

        return redirect()->route('businesses.catalog.cable_rolls.show', [$businessModel->getKey(), $rollModel->getKey()]);
    }

    public function damage(int $business, int $roll, CutCableRollRequest $request): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $rollModel = $this->rollFor($businessModel->getKey(), $roll);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        app(DamageCableRollAction::class)($rollModel, StockAdjustmentReason::DAMAGE, [
            'length_m' => $request->validated()['length_m'],
        ], $request->user());

        return redirect()->route('businesses.catalog.cable_rolls.show', [$businessModel->getKey(), $rollModel->getKey()]);
    }

    public function scrap(int $business, int $roll, CutCableRollRequest $request): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $rollModel = $this->rollFor($businessModel->getKey(), $roll);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        app(DamageCableRollAction::class)($rollModel, StockAdjustmentReason::SCRAP, [
            'length_m' => $request->validated()['length_m'],
        ], $request->user());

        return redirect()->route('businesses.catalog.cable_rolls.show', [$businessModel->getKey(), $rollModel->getKey()]);
    }

    public function returnCut(int $business, int $roll, CutCableRollRequest $request): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $rollModel = $this->rollFor($businessModel->getKey(), $roll);

        Gate::authorize('manageStock', [Warehouse::class, $businessModel]);

        app(ReturnCableRollAction::class)($rollModel, [
            'length_m' => $request->validated()['length_m'],
        ], $request->user());

        return redirect()->route('businesses.catalog.cable_rolls.show', [$businessModel->getKey(), $rollModel->getKey()]);
    }

    private function rollFor(int $businessId, int $roll): CableRoll
    {
        return CableRoll::query()
            ->where('business_id', $businessId)
            ->findOrFail($roll);
    }
}
