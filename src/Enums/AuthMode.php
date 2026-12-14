<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Enums;

/**
 * How the Messaging API client gets its channel access token.
 */
enum AuthMode: string
{
    /** Use the long-lived channel access token from the config. */
    case Static = 'static';

    /** Issue a stateless channel access token from the channel ID and secret, and keep it in the cache. */
    case Stateless = 'stateless';
}
