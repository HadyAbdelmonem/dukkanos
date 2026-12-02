<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\SupplierProductCode;
use App\Modules\Catalog\Support\ProductSearchTextService;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\TransferProductStockAction;
use App\Shared\Arabic\ArabicNormalizer;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Merge a duplicate product into a survivor (F3.6, E3.9).
 * One transaction (base Action): the duplicate's names
 * become aliases of the survivor (the redirect), its
 * supplier codes move to the survivor (except conflicts),
 * then the duplicate is archived — never deleted, never
 * rewritten. Units, prices and attributes are NOT moved:
 * the survivor keeps its own.
 *
 * Stock (F6, plan §0.7 — completes E3.9's
 * stock clause): the duplicate's remaining
 * stock moves to the survivor through
 * explicit `product_merge` movements in
 * the same transaction
 * (`TransferProductStockAction`) —
 * never a silent rewrite. Active
 * reservations and live cable rolls
 * move with it; variant-level stock
 * refuses the merge.
 */
final class MergeProductAction extends Action
{
    protected function handle(mixed ...$args): Product
    {
        /** @var Product $survivor */
        /** @var Product $duplicate */
        /** @var User $actor */
        [$survivor, $duplicate, $actor] = $args;

        if ($survivor->getKey() === $duplicate->getKey()) {
            throw ValidationException::withMessages([
                'duplicate' => trans('catalog.merge_same_product'),
            ]);
        }

        if ($survivor->business_id !== $duplicate->business_id) {
            throw ValidationException::withMessages([
                'duplicate' => trans('catalog.merge_not_active'),
            ]);
        }

        if ($survivor->status !== Product::STATUS_ACTIVE || $duplicate->status !== Product::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'duplicate' => trans('catalog.merge_not_active'),
            ]);
        }

        $movedAliases = 0;
        $skippedAliases = 0;

        $survivorNameAr = ArabicNormalizer::normalize($survivor->name_ar);
        $survivorNameEn = ArabicNormalizer::normalize($survivor->name_en ?? '');

        $aliasCandidates = array_filter([
            $duplicate->name_ar,
            $duplicate->name_en,
            ...$duplicate->aliases()->pluck('alias')->all(),
        ], fn ($alias) => $alias !== null && $alias !== '');

        $addAlias = app(AddProductAliasAction::class);

        foreach ($aliasCandidates as $alias) {
            $normalised = ArabicNormalizer::normalize((string) $alias);

            if ($normalised === '' || $normalised === $survivorNameAr || ($survivorNameEn !== '' && $normalised === $survivorNameEn)) {
                $skippedAliases++;

                continue;
            }

            try {
                $addAlias($survivor, (string) $alias, $actor);
                $movedAliases++;
            } catch (ValidationException) {
                // Taken by a third product — skip, the merge
                // still succeeds.
                $skippedAliases++;
            }
        }

        $movedCodes = 0;
        $skippedCodes = 0;

        foreach ($duplicate->supplierCodes as $code) {
            $conflict = SupplierProductCode::query()
                ->where('business_id', $survivor->business_id)
                ->where('product_id', $survivor->getKey())
                ->where('supplier_id', $code->supplier_id)
                ->where('supplier_code', $code->supplier_code)
                ->exists();

            if ($conflict) {
                $skippedCodes++;

                continue;
            }

            $code->update(['product_id' => $survivor->getKey()]);
            $movedCodes++;
        }

        $business = Business::query()->findOrFail($survivor->business_id);

        $stock = app(TransferProductStockAction::class)($business, $duplicate, $survivor, $actor);

        app(ArchiveProductAction::class)($duplicate, $actor);

        AuditLogger::record('products.merged', $survivor, [
            'merged_product_id' => ['old' => null, 'new' => $duplicate->getKey()],
            'moved_aliases' => ['old' => null, 'new' => $movedAliases],
            'skipped_aliases' => ['old' => null, 'new' => $skippedAliases],
            'moved_codes' => ['old' => null, 'new' => $movedCodes],
            'skipped_codes' => ['old' => null, 'new' => $skippedCodes],
            'moved_stock_quantity' => ['old' => null, 'new' => $stock['moved_quantity']],
            'moved_reservations' => ['old' => null, 'new' => $stock['moved_reservations']],
            'moved_rolls' => ['old' => null, 'new' => $stock['moved_rolls']],
        ], $actor, $survivor->business_id);

        app(ProductSearchTextService::class)->rebuild($survivor->fresh());

        return $survivor;
    }
}
