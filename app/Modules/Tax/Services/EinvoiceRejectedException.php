<?php

declare(strict_types=1);

namespace App\Modules\Tax\Services;

/**
 * A validation rejection from the ETA (F13.4): a 4xx with
 * the ETA error codes. This is terminal — never retried.
 * The codes are carried on the exception so the caller can
 * store them on the submission for the accountant to see.
 */
final class EinvoiceRejectedException extends \RuntimeException
{
    /** @var list<string> */
    public readonly array $errorCodes;

    /** @param list<string> $errorCodes */
    public function __construct(string $message, array $errorCodes = [])
    {
        parent::__construct($message);
        $this->errorCodes = $errorCodes;
    }
}
