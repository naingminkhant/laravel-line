<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Facades;

use Arga\LaravelLine\Contracts\LineManager;
use Arga\LaravelLine\LineService;
use Illuminate\Support\Facades\Facade;

/**
 * @method static string authorizationUrl(string $state, array<int, \Arga\LaravelLine\Enums\Scope|string> $scopes = [], ?string $nonce = null, array<string, string|int|bool> $parameters = [])
 * @method static \Arga\LaravelLine\Data\AccessToken token(string $code)
 * @method static \Arga\LaravelLine\Data\AccessToken refreshToken(string $refreshToken)
 * @method static \Arga\LaravelLine\Data\TokenInfo verifyToken(string $accessToken)
 * @method static void revokeToken(string $accessToken)
 * @method static \Arga\LaravelLine\Data\IdToken verifyIdToken(string $idToken, ?string $nonce = null)
 * @method static \Arga\LaravelLine\Data\Profile profile(string $accessToken)
 *
 * @see LineManager
 * @see LineService
 */
class LaravelLine extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return LineManager::class;
    }
}
