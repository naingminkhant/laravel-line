<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Contracts;

use Arga\LaravelLine\Data\AccessToken;
use Arga\LaravelLine\Data\IdToken;
use Arga\LaravelLine\Data\Profile;
use Arga\LaravelLine\Data\TokenInfo;
use Arga\LaravelLine\Enums\Scope;
use Arga\LaravelLine\Exceptions\InvalidConfigurationException;
use Arga\LaravelLine\Exceptions\LineApiException;
use Illuminate\Http\Client\ConnectionException;
use InvalidArgumentException;

/**
 * A LINE Login v2.1 client.
 *
 * @see https://developers.line.biz/en/reference/line-login/
 */
interface LineManager
{
    /**
     * Build the URL that sends the user to the LINE Login screen.
     *
     * @param  string  $state  A random string (for example Str::random(40)) that your app keeps in the
     *                         session and compares with the "state" query value on the callback.
     * @param  array<int, Scope|string>  $scopes  Scopes to ask for. An empty array means the configured scopes.
     * @param  string|null  $nonce  A random string that LINE copies into the ID token, against replay attacks.
     * @param  array<string, string|int|bool>  $parameters  Extra LINE options, such as "prompt", "bot_prompt"
     *                                                      or "ui_locales". The other arguments always win.
     *
     * @throws InvalidArgumentException When the state is empty.
     * @throws InvalidConfigurationException
     */
    public function authorizationUrl(string $state, array $scopes = [], ?string $nonce = null, array $parameters = []): string;

    /**
     * Exchange the authorization code from the callback for an access token.
     *
     * @throws LineApiException
     * @throws InvalidConfigurationException
     * @throws ConnectionException
     */
    public function token(string $code): AccessToken;

    /**
     * Get a new access token with a refresh token.
     *
     * @throws LineApiException
     * @throws InvalidConfigurationException
     * @throws ConnectionException
     */
    public function refreshToken(string $refreshToken): AccessToken;

    /**
     * Check that an access token is valid, and see its channel, lifetime and scopes.
     *
     * @throws LineApiException When the token is invalid, expired or revoked.
     * @throws ConnectionException
     */
    public function verifyToken(string $accessToken): TokenInfo;

    /**
     * Revoke an access token, for example when the user logs out.
     *
     * @throws LineApiException
     * @throws InvalidConfigurationException
     * @throws ConnectionException
     */
    public function revokeToken(string $accessToken): void;

    /**
     * Let LINE verify an ID token, and get its claims, such as the user's email.
     *
     * @param  string|null  $nonce  The nonce you put in the authorization URL, if any.
     *
     * @throws LineApiException When the ID token is invalid or expired, or the nonce does not match.
     * @throws InvalidConfigurationException
     * @throws ConnectionException
     */
    public function verifyIdToken(string $idToken, ?string $nonce = null): IdToken;

    /**
     * Get the user's LINE profile. The access token needs the "profile" scope.
     *
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function profile(string $accessToken): Profile;
}
