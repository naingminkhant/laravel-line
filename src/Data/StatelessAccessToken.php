<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Data;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;

/**
 * A stateless channel access token for the Messaging API.
 *
 * It is valid for 15 minutes and cannot be revoked. LINE has no limit on how many you issue.
 *
 * @implements Arrayable<string, string|int>
 */
final readonly class StatelessAccessToken implements Arrayable
{
    /**
     * @param  string  $accessToken  The channel access token.
     * @param  int  $expiresIn  Seconds until the token expires.
     * @param  string  $tokenType  Always "Bearer".
     */
    public function __construct(
        public string $accessToken,
        public int $expiresIn,
        public string $tokenType = 'Bearer',
    ) {}

    /**
     * Create the token from the JSON body LINE returns.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            accessToken: Arr::string($data, 'access_token'),
            expiresIn: Arr::integer($data, 'expires_in'),
            tokenType: Arr::string($data, 'token_type'),
        );
    }

    /**
     * The token with LINE's own keys.
     *
     * @return array{access_token: string, expires_in: int, token_type: string}
     */
    public function toArray(): array
    {
        return [
            'access_token' => $this->accessToken,
            'expires_in' => $this->expiresIn,
            'token_type' => $this->tokenType,
        ];
    }
}
