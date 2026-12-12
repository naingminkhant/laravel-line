<?php

declare(strict_types=1);

namespace Arga\LaravelLine;

use Arga\LaravelLine\Contracts\LineManager;
use Arga\LaravelLine\Data\AccessToken;
use Arga\LaravelLine\Data\IdToken;
use Arga\LaravelLine\Data\Profile;
use Arga\LaravelLine\Data\TokenInfo;
use Arga\LaravelLine\Enums\Scope;
use Arga\LaravelLine\Exceptions\InvalidConfigurationException;
use Arga\LaravelLine\Exceptions\LineApiException;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use LogicException;

/**
 * LINE Login v2.1 client on top of Laravel's HTTP client, so Http::fake() works in tests.
 *
 * Not final on purpose: LaravelLine::shouldReceive() needs to mock it, and you may
 * extend it to change http() (retries, a proxy and so on).
 */
class LineService implements LineManager
{
    public const string AUTHORIZE_URL = 'https://access.line.me/oauth2/v2.1/authorize';

    public const string API_URL = 'https://api.line.me';

    private const string TOKEN_PATH = '/oauth2/v2.1/token';

    private const string VERIFY_PATH = '/oauth2/v2.1/verify';

    private const string REVOKE_PATH = '/oauth2/v2.1/revoke';

    private const string PROFILE_PATH = '/v2/profile';

    /**
     * @param  string|null  $clientId  The channel ID.
     * @param  string|null  $clientSecret  The channel secret.
     * @param  string|null  $redirectUri  The callback URL registered for the channel.
     * @param  list<string>  $scopes  Scopes used when authorizationUrl() gets none.
     * @param  int  $timeout  HTTP timeout in seconds.
     */
    public function __construct(
        private readonly ?string $clientId = null,
        private readonly ?string $clientSecret = null,
        private readonly ?string $redirectUri = null,
        private readonly array $scopes = ['profile', 'openid', 'email'],
        private readonly int $timeout = 10,
    ) {}

    public function authorizationUrl(string $state, array $scopes = [], ?string $nonce = null, array $parameters = []): string
    {
        if (trim($state) === '') {
            throw new InvalidArgumentException('The state must not be empty.');
        }

        $scopes = Scope::normalize($scopes);

        $query = [
            'response_type' => 'code',
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->redirectUri(),
            'state' => $state,
            'scope' => implode(' ', $scopes !== [] ? $scopes : $this->scopes),
        ];

        if ($nonce !== null && $nonce !== '') {
            $query['nonce'] = $nonce;
        }

        // Extra options are added after, and never replace, the values above.
        $query += array_map(
            static fn (string|int|bool $value): string|int => is_bool($value) ? ($value ? 'true' : 'false') : $value,
            $parameters,
        );

        return self::AUTHORIZE_URL.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function token(string $code): AccessToken
    {
        $response = $this->postForm(self::TOKEN_PATH, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri(),
            'client_id' => $this->clientId(),
            'client_secret' => $this->clientSecret(),
        ]);

        return $this->parse($response, AccessToken::fromArray(...));
    }

    public function refreshToken(string $refreshToken): AccessToken
    {
        $response = $this->postForm(self::TOKEN_PATH, $this->withClientCredentials([
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]));

        return $this->parse($response, AccessToken::fromArray(...));
    }

    public function verifyToken(string $accessToken): TokenInfo
    {
        $response = $this->getJson(self::VERIFY_PATH, ['access_token' => $accessToken]);

        return $this->parse($response, TokenInfo::fromArray(...));
    }

    public function revokeToken(string $accessToken): void
    {
        $response = $this->postForm(self::REVOKE_PATH, $this->withClientCredentials([
            'access_token' => $accessToken,
        ]));

        if ($response->failed()) {
            throw LineApiException::fromResponse($response);
        }
    }

    public function verifyIdToken(string $idToken, ?string $nonce = null): IdToken
    {
        $form = [
            'id_token' => $idToken,
            'client_id' => $this->clientId(),
        ];

        if ($nonce !== null && $nonce !== '') {
            $form['nonce'] = $nonce;
        }

        return $this->parse($this->postForm(self::VERIFY_PATH, $form), IdToken::fromArray(...));
    }

    public function profile(string $accessToken): Profile
    {
        $response = $this->getJson(self::PROFILE_PATH, accessToken: $accessToken);

        return $this->parse($response, Profile::fromArray(...));
    }

    /**
     * The request every LINE API call starts from. Override it to add retries, a proxy and so on.
     */
    protected function http(): PendingRequest
    {
        return Http::baseUrl(self::API_URL)
            ->acceptJson()
            ->timeout($this->timeout);
    }

    /**
     * @param  array<string, string>  $form
     */
    private function postForm(string $path, array $form): Response
    {
        return $this->sent($this->http()->asForm()->post($path, $form));
    }

    /**
     * @param  array<string, string>  $query
     */
    private function getJson(string $path, array $query = [], ?string $accessToken = null): Response
    {
        $request = $this->http();

        if ($accessToken !== null) {
            $request->withToken($accessToken);
        }

        return $this->sent($request->get($path, $query));
    }

    /**
     * Add the channel ID, and the channel secret when it is set. LINE needs the secret
     * here only for "Web app" channels and ignores it for mobile channels.
     *
     * @param  array<string, string>  $form
     * @return array<string, string>
     */
    private function withClientCredentials(array $form): array
    {
        $form['client_id'] = $this->clientId();

        if ($this->clientSecret !== null) {
            $form['client_secret'] = $this->clientSecret;
        }

        return $form;
    }

    /**
     * @template TData
     *
     * @param  Closure(array<array-key, mixed>): TData  $factory
     * @return TData
     *
     * @throws LineApiException
     */
    private function parse(Response $response, Closure $factory): mixed
    {
        if ($response->failed()) {
            throw LineApiException::fromResponse($response);
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw LineApiException::unexpectedResponse($response);
        }

        try {
            return $factory($data);
        } catch (InvalidArgumentException $e) {
            throw LineApiException::unexpectedResponse($response, $e);
        }
    }

    /**
     * Laravel's client returns a promise only in async mode, which this class never turns on.
     */
    private function sent(Response|PromiseInterface $response): Response
    {
        if ($response instanceof PromiseInterface) {
            throw new LogicException('LINE API requests must be synchronous. Do not call async() in http().');
        }

        return $response;
    }

    private function clientId(): string
    {
        return $this->clientId ?? throw InvalidConfigurationException::missing('client_id', 'LINE_CLIENT_ID');
    }

    private function clientSecret(): string
    {
        return $this->clientSecret ?? throw InvalidConfigurationException::missing('client_secret', 'LINE_CLIENT_SECRET');
    }

    private function redirectUri(): string
    {
        return $this->redirectUri ?? throw InvalidConfigurationException::missing('redirect', 'LINE_REDIRECT_URI');
    }
}
