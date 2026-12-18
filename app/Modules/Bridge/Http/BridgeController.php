<?php

declare(strict_types=1);

namespace App\Modules\Bridge\Http;

use App\Modules\Bridge\Services\BridgeCatalogService;
use App\Modules\Bridge\Services\BridgeSaleService;
use App\Modules\Bridge\Support\BridgeTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Machine-to-machine endpoints for the shop website. Additive: nothing in
 * the existing modules calls these, and they touch no session state.
 */
final class BridgeController
{
    public function ping(): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'app' => 'dukkanos',
            'time' => now()->toIso8601String(),
        ]);
    }

    public function sell(Request $request, BridgeSaleService $sales): JsonResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.sku' => ['required', 'string', 'max:64'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        $result = $sales->sell($data);

        return response()->json($result, ($result['ok'] ?? false) ? 200 : 409);
    }

    /**
     * Pending stock/price changes for the website. Reading marks them
     * delivered: the site applies them immediately after this response.
     */
    public function outbox(): JsonResponse
    {
        $businessId = BridgeTenant::current();
        if ($businessId === null) {
            return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        }

        // Only this business's changes. A shop never sees another shop's queue,
        // and draining marks only the rows it actually returned.
        $rows = DB::table('bridge_outbox')
            ->where('business_id', $businessId)
            ->whereNull('delivered_at')
            ->orderBy('id')
            ->limit(500)
            ->get(['id', 'sku', 'quantity', 'price']);

        if ($rows->isNotEmpty()) {
            DB::table('bridge_outbox')
                ->where('business_id', $businessId)
                ->whereIn('id', $rows->pluck('id')->all())
                ->update(['delivered_at' => now()]);
        }

        return response()->json([
            'ok' => true,
            'count' => $rows->count(),
            'items' => $rows->map(fn ($row) => array_filter([
                'sku' => $row->sku,
                'quantity' => $row->quantity,
                'price' => $row->price,
            ], fn ($v) => $v !== null))->values()->all(),
        ]);
    }

    public function release(Request $request, BridgeSaleService $sales): JsonResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:64'],
        ]);

        return response()->json($sales->release($data['reference']));
    }

    /**
     * The whole catalog, for the website to pull. Read-only by design: this
     * never writes a row, so a product created here reaches the site without
     * anything on this side being changed.
     */
    public function products(BridgeCatalogService $catalog): JsonResponse
    {
        $businessId = BridgeTenant::current();
        if ($businessId === null) {
            return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        }

        $items = $catalog->snapshot($businessId);

        return response()->json([
            'ok' => true,
            'count' => count($items),
            'items' => $items,
        ]);
    }
}
