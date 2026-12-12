<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Data;

use Arga\LaravelLine\Enums\Scope;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;

/**
 * An access token from the LINE token endpoint (login or refresh).
 *
 * @implements Arrayable<string, string|int>
 */
final readonly class AccessToken implements Arrayable
{
    /**
     * @param  string  $accessToken  The access token. Valid for 30 days.
     * @param  string  $tokenType  Always "Bearer".
     * @param  int  $expiresIn  Seconds until the access token expires.
     * @param  string  $refreshToken  Gets a new access token. Valid for 90 days after the access token was issued.
     * @param  list<string>  $scopes  Granted scopes. LINE never lists "email" here, even when it was granted.
     * @param  string|null  $idToken  The ID token. Only present after a login that asked for the "openid" scope.
     */
    public function __construct(
        public string $accessToken,
        public string $tokenType,
        public int $expiresIn,
        public string $refreshToken,
        public array $scopes,
        public ?string $idToken = null,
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
            tokenType: Arr::string($data, 'token_type'),
            expiresIn: Arr::integer($data, 'expires_in'),
            refreshToken: Arr::string($data, 'refresh_token'),
            scopes: Scope::normalize(explode(' ', Arr::string($data, 'scope', ''))),
            idToken: isset($data['id_token']) ? Arr::string($data, 'id_token') : null,
        );
    }

    /**
     * The token with LINE's own keys.
     *
     * @return array<string, string|int>
     */
    public function toArray(): array
    {
        $data = [
            'access_token' => $this->accessToken,
            'token_type' => $this->tokenType,
            'expires_in' => $this->expiresIn,
            'refresh_token' => $this->refreshToken,
            'scope' => implode(' ', $this->scopes),
        ];

        if ($this->idToken !== null) {
            $data['id_token'] = $this->idToken;
        }

        return $data;
    }
}
