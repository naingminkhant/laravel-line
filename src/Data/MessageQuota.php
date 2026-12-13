<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Data;

use Arga\LaravelLine\Enums\QuotaType;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;
use InvalidArgumentException;

/**
 * The monthly target limit for sending messages.
 *
 * @implements Arrayable<string, string|int>
 */
final readonly class MessageQuota implements Arrayable
{
    /**
     * @param  QuotaType  $type  Whether there is a target limit.
     * @param  int|null  $value  The target limit for this month. Only set when the type is Limited.
     */
    public function __construct(
        public QuotaType $type,
        public ?int $value = null,
    ) {}

    /**
     * Create the quota from the JSON body LINE returns.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $type = Arr::string($data, 'type');

        return new self(
            type: QuotaType::tryFrom($type) ?? throw new InvalidArgumentException(sprintf('Unknown quota type [%s].', $type)),
            value: isset($data['value']) ? Arr::integer($data, 'value') : null,
        );
    }

    public function isLimited(): bool
    {
        return $this->type === QuotaType::Limited;
    }

    /**
     * The quota with LINE's own keys.
     *
     * @return array<string, string|int>
     */
    public function toArray(): array
    {
        $data = ['type' => $this->type->value];

        if ($this->value !== null) {
            $data['value'] = $this->value;
        }

        return $data;
    }
}
