<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Data;

use Illuminate\Contracts\Support\Arrayable;

/**
 * Where a webhook event came from: a user, a group chat or a multi-person chat (room).
 *
 * @implements Arrayable<string, string>
 */
final readonly class Source implements Arrayable
{
    public const string USER = 'user';

    public const string GROUP = 'group';

    public const string ROOM = 'room';

    /**
     * @param  string  $type  "user", "group" or "room".
     * @param  string|null  $userId  The user. In a group or room LINE only sends it for message events,
     *                               and only for users who agreed to share their profile.
     * @param  string|null  $groupId  The group, for group events.
     * @param  string|null  $roomId  The multi-person chat, for room events.
     */
    public function __construct(
        public string $type,
        public ?string $userId = null,
        public ?string $groupId = null,
        public ?string $roomId = null,
    ) {}

    /**
     * Create the source from the "source" object of a webhook event. Missing values become null.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            type: self::value($data, 'type') ?? '',
            userId: self::value($data, 'userId'),
            groupId: self::value($data, 'groupId'),
            roomId: self::value($data, 'roomId'),
        );
    }

    /**
     * The ID to send messages to: the group ID, the room ID or the user ID, in that order.
     * Pass it to LineMessaging::push() to answer in the same chat.
     */
    public function id(): ?string
    {
        return $this->groupId ?? $this->roomId ?? $this->userId;
    }

    public function isUser(): bool
    {
        return $this->type === self::USER;
    }

    public function isGroup(): bool
    {
        return $this->type === self::GROUP;
    }

    public function isRoom(): bool
    {
        return $this->type === self::ROOM;
    }

    /**
     * The source with LINE's own keys. IDs that are not set are left out.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return array_filter([
            'type' => $this->type,
            'userId' => $this->userId,
            'groupId' => $this->groupId,
            'roomId' => $this->roomId,
        ], static fn (?string $value): bool => $value !== null);
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function value(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
