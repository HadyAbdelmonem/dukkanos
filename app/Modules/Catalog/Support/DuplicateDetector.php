<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Models\Product;
use App\Shared\Arabic\ArabicNormalizer;
use Illuminate\Database\Eloquent\Collection;

/**
 * Duplicate detection (F3.6, E3.9): candidates are ACTIVE
 * products in the same business whose normalised name,
 * barcode or SKU matches. No fuzzy matching, no thresholds.
 *
 * The SQL is only a PRE-filter and must be a superset of
 * the real rule: name tokens are matched against the
 * normalised `search_text` column (which holds the
 * product's own normalised name tokens), because MySQL
 * cannot apply the PHP normaliser. The exact rule —
 * full normalised-name equality — is applied in PHP.
 */
final class DuplicateDetector
{
    /**
     * @return Collection<int, Product>
     */
    public function candidatesFor(Product $product): Collection
    {
        $nameAr = ArabicNormalizer::normalize($product->name_ar);
        $nameEn = ArabicNormalizer::normalize($product->name_en ?? '');

        $tokens = array_values(array_unique(array_merge(
            ArabicNormalizer::tokens($product->name_ar),
            ArabicNormalizer::tokens($product->name_en ?? ''),
        )));

        $candidates = Product::query()
            ->where('business_id', $product->business_id)
            ->where('status', Product::STATUS_ACTIVE)
            ->where('id', '!=', $product->getKey())
            ->where(function ($query) use ($tokens, $product): void {
                foreach ($tokens as $token) {
                    $query->orWhere('search_text', 'like', '%'.$this->escapeLike($token).'%');
                }

                if ($product->barcode !== null) {
                    $query->orWhere('barcode', $product->barcode);
                }

                $query->orWhereRaw('LOWER(sku) = ?', [mb_strtolower($product->sku)]);
            })
            ->orderBy('id')
            ->get();

        return $candidates->filter(function (Product $candidate) use ($nameAr, $nameEn, $product): bool {
            if (ArabicNormalizer::normalize($candidate->name_ar) === $nameAr) {
                return true;
            }

            $candidateEn = ArabicNormalizer::normalize($candidate->name_en ?? '');
            if ($nameEn !== '' && $candidateEn !== '' && $candidateEn === $nameEn) {
                return true;
            }

            if ($product->barcode !== null && $candidate->barcode !== null && $candidate->barcode === $product->barcode) {
                return true;
            }

            return mb_strtolower($candidate->sku) === mb_strtolower($product->sku);
        })->values();
    }

    /**
     * Why a candidate matches, for the UI (F3.6): name,
     * barcode and/or SKU.
     *
     * @return array<int, string>
     */
    public function matchedOn(Product $product, Product $candidate): array
    {
        $reasons = [];

        if (ArabicNormalizer::normalize($candidate->name_ar) === ArabicNormalizer::normalize($product->name_ar)) {
            $reasons[] = 'name';
        }

        $nameEn = ArabicNormalizer::normalize($product->name_en ?? '');
        $candidateEn = ArabicNormalizer::normalize($candidate->name_en ?? '');
        if ($nameEn !== '' && $candidateEn !== '' && $candidateEn === $nameEn) {
            $reasons[] = 'name';
        }

        if ($product->barcode !== null && $candidate->barcode !== null && $candidate->barcode === $product->barcode) {
            $reasons[] = 'barcode';
        }

        if (mb_strtolower($candidate->sku) === mb_strtolower($product->sku)) {
            $reasons[] = 'sku';
        }

        return array_values(array_unique($reasons));
    }

    private function escapeLike(string $token): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $token);
    }
}
