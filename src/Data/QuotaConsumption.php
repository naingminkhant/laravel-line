<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Data;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;

/**
 * How many messages were sent this month.
 *
 * @implements Arrayable<string, int>
 */
final readonly class QuotaConsumption implements Arrayable
{
    /**
     * @param  int  $totalUsage  Messages sent this month. It may include messages reserved for planned deliveries.
     */
    public function __construct(
        public int $totalUsage,
    ) {}

    /**
     * Create the consumption from the JSON body LINE returns.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(totalUsage: Arr::integer($data, 'totalUsage'));
    }

    /**
     * The consumption with LINE's own keys.
     *
     * @return array{totalUsage: int}
     */
    public function toArray(): array
    {
        return ['totalUsage' => $this->totalUsage];
    }
}
