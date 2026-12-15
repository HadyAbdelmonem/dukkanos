<?php

declare(strict_types=1);

namespace App\Shared\Logging;

use App\Shared\Tenancy\TenantContext;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Structured-log context (F12.13, E12.24): every log record
 * carries the request id, the current business id and the
 * authenticated user id, so an error can be found from the id a
 * user quotes. Fully defensive — logging must never break the
 * request it is describing.
 */
final class LogContextProcessor implements ProcessorInterface
{
    public function __invoke(LogRecord $record): LogRecord
    {
        try {
            $requestId = null;

            if (app()->bound('request')) {
                $value = request()->attributes->get('request_id');
                $requestId = is_string($value) ? $value : null;
            }

            $businessId = null;

            if (app()->bound(TenantContext::class)) {
                $businessId = app(TenantContext::class)->business()?->getKey();
            }

            $userId = auth()->id();

            return $record->with(extra: array_merge($record->extra, [
                'request_id' => $requestId,
                'business_id' => $businessId !== null ? (int) $businessId : null,
                'user_id' => $userId !== null ? (int) $userId : null,
            ]));
        } catch (\Throwable) {
            return $record;
        }
    }
}
