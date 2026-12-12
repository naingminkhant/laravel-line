<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Data;

use Arga\LaravelLine\Enums\Scope;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;

/**
 * What LINE reports about a valid access token.
 *
 * @implements Arrayable<string, string|int>
 */
final readonly class TokenInfo implements Arrayable
{
    /**
     * @param  string  $clientId  The channel ID the token was issued for. Compare it with your own channel ID.
     * @param  int  $expiresIn  Seconds until the token expires.
     * @param  list<string>  $scopes  Granted scopes. LINE never lists "email" here, even when it was granted.
     */
    public function __construct(
        public string $clientId,
        public int $expiresIn,
        public array $scopes,
    ) {}

    /**
     * Create the token info from the JSON body LINE returns.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            clientId: Arr::string($data, 'client_id'),
            expiresIn: Arr::integer($data, 'expires_in'),
            scopes: Scope::normalize(explode(' ', Arr::string($data, 'scope', ''))),
        );
    }

    /**
     * The token info with LINE's own keys.
     *
     * @return array<string, string|int>
     */
    public function toArray(): array
    {
        return [
            'client_id' => $this->clientId,
            'expires_in' => $this->expiresIn,
            'scope' => implode(' ', $this->scopes),
        ];
    }
}
