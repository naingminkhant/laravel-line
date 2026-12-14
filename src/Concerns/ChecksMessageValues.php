<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Concerns;

use Arga\LaravelLine\Messages\QuickReply;
use InvalidArgumentException;

/**
 * Checks for the values of message and action objects, so a bad value fails before any request.
 *
 * @internal
 */
trait ChecksMessageValues
{
    /**
     * @throws InvalidArgumentException When the value is empty or only spaces.
     */
    private static function requireValue(string $value, string $name): void
    {
        if (trim($value) === '') {
            throw new InvalidArgumentException(sprintf('%s must not be empty.', $name));
        }
    }

    /**
     * LINE only loads images and icons over HTTPS, from URLs of at most 2000 characters.
     *
     * @throws InvalidArgumentException When the URL is not an HTTPS URL of at most 2000 characters.
     */
    private static function requireHttpsUrl(string $url, string $name): void
    {
        if (! str_starts_with(strtolower($url), 'https://') || strlen($url) <= strlen('https://')) {
            throw new InvalidArgumentException(sprintf('%s must be an HTTPS URL; got [%s].', $name, $url));
        }

        if (mb_strlen($url) > 2000) {
            throw new InvalidArgumentException(sprintf('%s must be at most 2000 characters.', $name));
        }
    }

    /**
     * @throws InvalidArgumentException When the quick reply has no buttons.
     */
    private static function requireButtons(?QuickReply $quickReply): void
    {
        if ($quickReply !== null && $quickReply->isEmpty()) {
            throw new InvalidArgumentException('A quick reply needs at least one button. Add one with addAction().');
        }
    }
}
