<?php

declare(strict_types=1);

namespace App\Modules\Tax\Services;

/**
 * A gateway failure the caller may retry (F13.4): a 429, a
 * 5xx, or a timeout. The submission stays `submitted` with
 * its attempt count raised; the retry command picks it up.
 * A retry resubmits the stored payload — never a rebuilt
 * one — so a timeout that actually reached the ETA cannot
 * create a second submission.
 */
final class EinvoiceRetryableException extends \RuntimeException {}
