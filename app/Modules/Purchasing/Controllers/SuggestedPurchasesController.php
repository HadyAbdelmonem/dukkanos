<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Actions\CreatePurchaseOrderAction;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Services\SuggestedPurchaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The suggested purchase list (F7.8):
 * the live suggestions grouped by
 * default supplier, and one click per
 * group that creates a DRAFT purchase
 * order through the F7.2 create action.
 */
final class SuggestedPurchasesController
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [PurchaseOrder::class, $businessModel]);

        return Inertia::render('Business/Purchasing/SuggestedPurchases', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'suggestions' => app(SuggestedPurchaseService::class)->suggestions($businessModel),
            'suppliers' => Supplier::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name')
                ->get(['id', 'name'])
                ->all(),
            'canManage' => Gate::allows('create', [PurchaseOrder::class, $businessModel]),
        ]);
    }

    public function createOrder(Request $request, int $business): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [PurchaseOrder::class, $businessModel]);

        $data = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        $supplier = Supplier::query()
            ->where('business_id', $businessModel->getKey())
            ->find($data['supplier_id']);

        if ($supplier === null) {
            throw ValidationException::withMessages([
                'supplier_id' => trans('purchasing.supplier_foreign'),
            ]);
        }

        $suggestions = collect(app(SuggestedPurchaseService::class)->suggestions($businessModel))
            ->keyBy('product_id');

        $lines = [];

        foreach ($data['items'] as $item) {
            $suggestion = $suggestions->get((int) $item['product_id']);

            if ($suggestion === null) {
                throw ValidationException::withMessages([
                    'items' => trans('purchasing.suggested_item_unknown'),
                ]);
            }

            $lines[] = [
                'product_id' => (int) $item['product_id'],
                'variant_id' => null,
                'unit_id' => null,
                'unit_quantity' => (string) $item['quantity'],
                'unit_cost' => $suggestion['unit_cost'],
            ];
        }

        $order = app(CreatePurchaseOrderAction::class)($businessModel, [
            'supplier_id' => (int) $supplier->getKey(),
            'warehouse_id' => $data['warehouse_id'] ?? null,
            'branch_id' => null,
            'notes' => trans('purchasing.suggested_order_note'),
            'lines' => $lines,
        ], $request->user());

        return redirect()
            ->route('businesses.purchasing.orders.show', [
                'business' => $businessModel->getKey(),
                'order' => $order->getKey(),
            ])
            ->with('success', __('purchasing.suggested_order_created'));
    }
}
