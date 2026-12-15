<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Shared\LinkedRecords\LinkedRecordsService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The standalone drill-down page (F5.10,
 * E5.18/E5.19): the linked-records graph
 * for any record. The URL itself is
 * permission-checked — the service refuses
 * an unknown type or a missing record, and
 * each link is checked by its own
 * resolver, so an unauthorized user never
 * sees the graph or another account's
 * amounts.
 */
final class LinkedRecordsController
{
    use ResolvesBusiness;

    public function show(Request $request, int $business, string $type, int|string $id): Response
    {
        $businessModel = self::accessibleBusiness($business);

        try {
            $records = app(LinkedRecordsService::class)->forRecord(
                $businessModel, $request->user(), $type, $id,
            );
        } catch (ValidationException $e) {
            abort(404);
        }

        return Inertia::render('Business/LinkedRecords/Show', [
            'business' => $businessModel,
            'type' => $type,
            'records' => $records,
        ]);
    }
}
