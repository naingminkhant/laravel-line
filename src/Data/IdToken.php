<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Data;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;

/**
 * The claims of an ID token that LINE has verified.
 *
 * @implements Arrayable<string, string|int|list<string>>
 */
final readonly class IdToken implements Arrayable
{
    /**
     * @param  string  $issuer  Always "https://access.line.me".
     * @param  string  $userId  The user's ID for your channel (the "sub" claim).
     * @param  string  $audience  Your channel ID.
     * @param  int  $expiresAt  When the ID token expires, as a UNIX timestamp.
     * @param  int  $issuedAt  When the ID token was issued, as a UNIX timestamp.
     * @param  int|null  $authTime  When the user logged in, as a UNIX timestamp. Only with "max_age".
     * @param  string|null  $nonce  The nonce from the authorization URL, if one was sent.
     * @param  list<string>  $amr  How the user logged in, for example "pwd" or "lineqr".
     * @param  string|null  $name  Display name. Needs the "profile" scope.
     * @param  string|null  $picture  Profile image URL. Needs the "profile" scope.
     * @param  string|null  $email  Email address. Needs the "email" scope.
     */
    public function __construct(
        public string $issuer,
        public string $userId,
        public string $audience,
        public int $expiresAt,
        public int $issuedAt,
        public ?int $authTime = null,
        public ?string $nonce = null,
        public array $amr = [],
        public ?string $name = null,
        public ?string $picture = null,
        public ?string $email = null,
    ) {}

    /**
     * Create the claims from the JSON body LINE returns.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            issuer: Arr::string($data, 'iss'),
            userId: Arr::string($data, 'sub'),
            audience: Arr::string($data, 'aud'),
            expiresAt: Arr::integer($data, 'exp'),
            issuedAt: Arr::integer($data, 'iat'),
            authTime: isset($data['auth_time']) ? Arr::integer($data, 'auth_time') : null,
            nonce: isset($data['nonce']) ? Arr::string($data, 'nonce') : null,
            amr: array_values(array_filter(Arr::array($data, 'amr', []), is_string(...))),
            name: isset($data['name']) ? Arr::string($data, 'name') : null,
            picture: isset($data['picture']) ? Arr::string($data, 'picture') : null,
            email: isset($data['email']) ? Arr::string($data, 'email') : null,
        );
    }

    /**
     * The claims with LINE's own keys.
     *
     * @return array<string, string|int|list<string>>
     */
    public function toArray(): array
    {
        $data = [
            'iss' => $this->issuer,
            'sub' => $this->userId,
            'aud' => $this->audience,
            'exp' => $this->expiresAt,
            'iat' => $this->issuedAt,
            'amr' => $this->amr,
        ];

        foreach (['auth_time' => $this->authTime, 'nonce' => $this->nonce, 'name' => $this->name, 'picture' => $this->picture, 'email' => $this->email] as $key => $value) {
            if ($value !== null) {
                $data[$key] = $value;
            }
        }

        return $data;
    }
}
