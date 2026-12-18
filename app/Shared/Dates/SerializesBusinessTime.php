<?php

declare(strict_types=1);

namespace App\Shared\Dates;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Serialize a document model's datetimes in the branch timezone
 * (18 Dec 2026): the document page reads the model straight, so
 * without this the page showed the browser's conversion of a UTC
 * value while the list and the print sheet showed something else.
 *
 * The payload carries wall time with no zone suffix, so the UI
 * prints exactly the branch clock in any browser. Stored values
 * are untouched — only what the JSON payload shows changes.
 */
trait SerializesBusinessTime
{
    protected function serializeDate(DateTimeInterface $date): string
    {
        return Carbon::instance($date)
            ->setTimezone(BusinessTime::timezone())
            ->format('Y-m-d H:i:s');
    }
}
