<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Data;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;

/**
 * A user's LINE profile.
 *
 * LINE Login's profile() returns it, and so do the Messaging API's getProfile(), getGroupMemberProfile() and
 * getRoomMemberProfile(). Group and room member profiles have no status message or language.
 *
 * @implements Arrayable<string, string>
 */
final readonly class Profile implements Arrayable
{
    /**
     * @param  string  $userId  The user's ID for your channel.
     * @param  string  $displayName  The user's display name.
     * @param  string|null  $pictureUrl  Profile image URL. Null when the user has no image.
     * @param  string|null  $statusMessage  Status message. Null when the user has none.
     * @param  string|null  $language  The user's language, as a BCP 47 tag such as "en". Only the Messaging API's
     *                                 getProfile() returns it, and only after the user agreed to LINE's privacy policy.
     */
    public function __construct(
        public string $userId,
        public string $displayName,
        public ?string $pictureUrl = null,
        public ?string $statusMessage = null,
        public ?string $language = null,
    ) {}

    /**
     * Create the profile from the JSON body LINE returns.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            userId: Arr::string($data, 'userId'),
            displayName: Arr::string($data, 'displayName'),
            pictureUrl: isset($data['pictureUrl']) ? Arr::string($data, 'pictureUrl') : null,
            statusMessage: isset($data['statusMessage']) ? Arr::string($data, 'statusMessage') : null,
            language: isset($data['language']) ? Arr::string($data, 'language') : null,
        );
    }

    /**
     * The profile with LINE's own keys.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        $data = [
            'userId' => $this->userId,
            'displayName' => $this->displayName,
        ];

        if ($this->pictureUrl !== null) {
            $data['pictureUrl'] = $this->pictureUrl;
        }

        if ($this->statusMessage !== null) {
            $data['statusMessage'] = $this->statusMessage;
        }

        if ($this->language !== null) {
            $data['language'] = $this->language;
        }

        return $data;
    }
}
