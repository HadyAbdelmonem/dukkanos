<?php

declare(strict_types=1);

namespace App\Modules\Projects\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectBoqLine;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edits one BOQ line (Batch C) with the same rules as adding
 * it: the project must not be closed, the product (when given)
 * and the unit must belong to the business, the quantity must
 * be positive and the unit price non-negative. Below-cost
 * pricing is NOT blocked here — enforcement timing is pending
 * the owner's decision; the show page only warns.
 */
final class UpdateBoqLineAction extends Action
{
    protected function handle(mixed ...$args): ProjectBoqLine
    {
        /** @var Business $business */
        /** @var Project $project */
        /** @var ProjectBoqLine $line */
        /** @var array{product_id?: int|null, description: string, unit_id?: int|null, quantity: string, unit_price: string} $data */
        /** @var User $actor */
        [$business, $project, $line, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ($project->isClosed()) {
            throw ValidationException::withMessages([
                'project' => trans('projects.project_closed'),
            ]);
        }

        $productId = ($data['product_id'] ?? null) !== null ? (int) $data['product_id'] : null;

        if ($productId !== null && ! Product::query()->where('business_id', $businessId)->whereKey($productId)->exists()) {
            throw ValidationException::withMessages([
                'product_id' => trans('sales.product_not_found'),
            ]);
        }

        $unitId = ($data['unit_id'] ?? null) !== null ? (int) $data['unit_id'] : null;

        if ($unitId !== null && ! Unit::query()->where('business_id', $businessId)->whereKey($unitId)->exists()) {
            throw ValidationException::withMessages([
                'unit_id' => trans('sales.unit_unknown'),
            ]);
        }

        if (BigDecimal::of((string) $data['quantity'])->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'quantity' => trans('projects.quantity_positive'),
            ]);
        }

        if (BigDecimal::of((string) $data['unit_price'])->isNegative()) {
            throw ValidationException::withMessages([
                'unit_price' => trans('projects.unit_price_negative'),
            ]);
        }

        return DB::transaction(function () use ($businessId, $project, $line, $productId, $unitId, $data, $actor): ProjectBoqLine {
            $line->update([
                'product_id' => $productId,
                'description' => $data['description'],
                'unit_id' => $unitId,
                'quantity' => $data['quantity'],
                'unit_price' => $data['unit_price'],
            ]);

            AuditLogger::record('projects.boq_line_updated', $project, [
                'boq_line_id' => $line->getKey(),
                'product_id' => $productId,
                'quantity' => $data['quantity'],
                'unit_price' => $data['unit_price'],
            ], $actor, $businessId);

            return $line->fresh();
        });
    }
}
