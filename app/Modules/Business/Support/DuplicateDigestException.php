<?php

declare(strict_types=1);

namespace App\Modules\Business\Support;

use RuntimeException;

/**
 * A digest for this (business, user, frequency, period)
 * was already sent. The command treats it as "skipped";
 * the manual send-now endpoint maps it to 422.
 */
final class DuplicateDigestException extends RuntimeException {}
