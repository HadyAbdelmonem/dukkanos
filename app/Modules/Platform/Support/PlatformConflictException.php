<?php

declare(strict_types=1);

namespace App\Modules\Platform\Support;

use RuntimeException;

/**
 * An idempotency key was reused with a different payload
 * (Phase 17, F17.4). The controller turns this into a 409 —
 * never a second shop, never a silent replay of a changed form.
 */
final class PlatformConflictException extends RuntimeException {}
