<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Concerns;

use Arga\LaravelLine\Data\Source;
use Illuminate\Support\Arr;

/**
 * Lenient readers for webhook events. A missing value or a value of the wrong type becomes
 * null, '', 0, false or [], so a webhook from LINE never fails to parse.
 *
 * @internal
 */
trait ReadsWebhookPayload
{
    /**
     * A non-empty string, or null. Keys use dot notation, such as "message.text".
     *
     * @param  array<array-key, mixed>  $data
     */
    private static function stringOrNull(array $data, string $key): ?string
    {
        $value = Arr::get($data, $key);

        if (is_int($value)) {
            $value = (string) $value;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function integer(array $data, string $key): int
    {
        $value = Arr::get($data, $key);

        return is_int($value) ? $value : (is_numeric($value) ? (int) $value : 0);
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function boolean(array $data, string $key): bool
    {
        return Arr::get($data, $key) === true;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private static function arrayOrEmpty(array $data, string $key): array
    {
        $value = Arr::get($data, $key);

        return is_array($value) ? $value : [];
    }

    /**
     * The event's source. An event without one gets a source with an empty type and no IDs.
     *
     * @param  array<array-key, mixed>  $event
     */
    private static function source(array $event): Source
    {
        return Source::fromArray(self::arrayOrEmpty($event, 'source'));
    }
}
