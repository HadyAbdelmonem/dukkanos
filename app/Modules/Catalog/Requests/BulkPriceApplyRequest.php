<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Requests;

/**
 * Bulk price apply input (F3.3) — identical to the preview
 * input, so an apply can only confirm exactly what was
 * previewed (same rules, same values).
 */
final class BulkPriceApplyRequest extends BulkPricePreviewRequest {}
