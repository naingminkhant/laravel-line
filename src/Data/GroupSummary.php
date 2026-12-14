<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Data;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;

/**
 * The name and icon of a group chat.
 *
 * @implements Arrayable<string, string>
 */
final readonly class GroupSummary implements Arrayable
{
    /**
     * @param  string  $groupId  The group ID.
     * @param  string  $groupName  The group name.
     * @param  string|null  $pictureUrl  Group icon URL. Null when the group has no icon.
     */
    public function __construct(
        public string $groupId,
        public string $groupName,
        public ?string $pictureUrl = null,
    ) {}

    /**
     * Create the summary from the JSON body LINE returns.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            groupId: Arr::string($data, 'groupId'),
            groupName: Arr::string($data, 'groupName'),
            pictureUrl: isset($data['pictureUrl']) ? Arr::string($data, 'pictureUrl') : null,
        );
    }

    /**
     * The summary with LINE's own keys.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        $data = [
            'groupId' => $this->groupId,
            'groupName' => $this->groupName,
        ];

        if ($this->pictureUrl !== null) {
            $data['pictureUrl'] = $this->pictureUrl;
        }

        return $data;
    }
}
