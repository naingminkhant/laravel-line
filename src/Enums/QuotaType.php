<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Enums;

/**
 * Whether the LINE Official Account has a monthly target limit for sending messages.
 */
enum QuotaType: string
{
    /** No target limit. */
    case None = 'none';

    /** There is a target limit; see MessageQuota::$value. */
    case Limited = 'limited';
}
