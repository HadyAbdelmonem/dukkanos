<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use Exception;

/**
 * A scale barcode that cannot be used (F3.10): the
 * message is a translation key under `catalog.scale.*`
 * (e.g. `scale.invalid_prefix`), so the POS shows a
 * clear error instead of guessing.
 */
final class ScaleBarcodeException extends Exception
{
    public function __construct(string $messageKey)
    {
        parent::__construct($messageKey);
    }
}
