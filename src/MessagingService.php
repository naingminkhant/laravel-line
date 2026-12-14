<?php

declare(strict_types=1);

namespace Arga\LaravelLine;

use Arga\LaravelLine\Concerns\HandlesLineResponses;
use Arga\LaravelLine\Contracts\MessagingManager;
use Arga\LaravelLine\Data\GroupSummary;
use Arga\LaravelLine\Data\MessageQuota;
use Arga\LaravelLine\Data\Profile;
use Arga\LaravelLine\Data\QuotaConsumption;
use Arga\LaravelLine\Data\RichMenu;
use Arga\LaravelLine\Data\SendResult;
use Arga\LaravelLine\Data\StatelessAccessToken;
use Arga\LaravelLine\Enums\AuthMode;
use Arga\LaravelLine\Exceptions\InvalidConfigurationException;
use Arga\LaravelLine\Messages\Message;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * LINE Messaging API client on top of Laravel's HTTP client, so Http::fake() works in tests.
 *
 * Not final on purpose: LineMessaging::shouldReceive() needs to mock it, and you may
 * extend it to change http() (retries, a proxy and so on).
 */
class MessagingService implements MessagingManager
{
    use HandlesLineResponses;

    public const string API_URL = 'https://api.line.me';

    /** The host for large content, such as rich menu images. */
    public const string DATA_API_URL = 'https://api-data.line.me';

    /** The most messages LINE accepts in one request. */
    public const int MAX_MESSAGES = 5;

    /** The most user IDs LINE accepts in one multicast request. */
    public const int MAX_MULTICAST_RECIPIENTS = 500;

    /** The image types LINE accepts for a rich menu. */
    private const array RICH_MENU_IMAGE_TYPES = ['image/png', 'image/jpeg'];

    /** A cached stateless token is dropped this many seconds before it expires, so no request carries an expired one. */
    private const int STATELESS_TOKEN_BUFFER = 60;

    /**
     * @param  string|null  $channelAccessToken  The long-lived channel access token of the Messaging API channel.
     *                                           Used in the static auth mode.
     * @param  int  $timeout  HTTP timeout in seconds.
     * @param  string|null  $channelId  The channel ID of the Messaging API channel. Used to issue stateless tokens.
     * @param  string|null  $channelSecret  The channel secret of the Messaging API channel. Used to issue stateless tokens.
     * @param  AuthMode  $authMode  Static sends $channelAccessToken. Stateless issues tokens and keeps them in $cache.
     * @param  Cache|null  $cache  Where stateless tokens are kept. Needed in the stateless auth mode.
     *
     * @throws InvalidArgumentException When the auth mode is stateless and there is no cache.
     */
    public function __construct(
        private readonly ?string $channelAccessToken = null,
        private readonly int $timeout = 10,
        private readonly ?string $channelId = null,
        private readonly ?string $channelSecret = null,
        private readonly AuthMode $authMode = AuthMode::Static,
        private readonly ?Cache $cache = null,
    ) {
        if ($authMode === AuthMode::Stateless && $cache === null) {
            throw new InvalidArgumentException('The stateless auth mode needs a cache to keep the token in.');
        }
    }

    public function reply(string $replyToken, array $messages, bool $notificationDisabled = false): SendResult
    {
        $this->requireValue($replyToken, 'reply token');

        return $this->send('/v2/bot/message/reply', [
            'replyToken' => $replyToken,
            'messages' => $this->messages($messages),
        ], $notificationDisabled);
    }

    public function push(string $to, array $messages, ?string $retryKey = null, bool $notificationDisabled = false): SendResult
    {
        $this->requireValue($to, 'recipient');

        return $this->send('/v2/bot/message/push', [
            'to' => $to,
            'messages' => $this->messages($messages),
        ], $notificationDisabled, $retryKey);
    }

    public function multicast(array $to, array $messages, ?string $retryKey = null, bool $notificationDisabled = false): SendResult
    {
        return $this->send('/v2/bot/message/multicast', [
            'to' => $this->recipients($to),
            'messages' => $this->messages($messages),
        ], $notificationDisabled, $retryKey);
    }

    public function broadcast(array $messages, ?string $retryKey = null, bool $notificationDisabled = false): SendResult
    {
        return $this->send('/v2/bot/message/broadcast', [
            'messages' => $this->messages($messages),
        ], $notificationDisabled, $retryKey);
    }

    public function showLoadingAnimation(string $chatId, int $loadingSeconds = 20): void
    {
        $this->requireValue($chatId, 'chat ID');

        if ($loadingSeconds < 5 || $loadingSeconds > 60 || $loadingSeconds % 5 !== 0) {
            throw new InvalidArgumentException(sprintf(
                'The loading time must be 5 to 60 seconds, in steps of 5; %d given.',
                $loadingSeconds,
            ));
        }

        $this->ensureSuccessful($this->postJson('/v2/bot/chat/loading/start', [
            'chatId' => $chatId,
            'loadingSeconds' => $loadingSeconds,
        ]));
    }

    public function markAsRead(string $markAsReadToken): void
    {
        $this->requireValue($markAsReadToken, 'mark-as-read token');

        $this->ensureSuccessful($this->postJson('/v2/bot/chat/markAsRead', [
            'markAsReadToken' => $markAsReadToken,
        ]));
    }

    public function getQuota(): MessageQuota
    {
        return $this->parse($this->getJson('/v2/bot/message/quota'), MessageQuota::fromArray(...));
    }

    public function getQuotaConsumption(): QuotaConsumption
    {
        return $this->parse($this->getJson('/v2/bot/message/quota/consumption'), QuotaConsumption::fromArray(...));
    }

    public function retryKey(): string
    {
        return Str::uuid()->toString();
    }

    public function getProfile(string $userId): Profile
    {
        return $this->parse($this->getJson('/v2/bot/profile/'.$this->segment($userId, 'user ID')), Profile::fromArray(...));
    }

    public function getGroupSummary(string $groupId): GroupSummary
    {
        $path = sprintf('/v2/bot/group/%s/summary', $this->segment($groupId, 'group ID'));

        return $this->parse($this->getJson($path), GroupSummary::fromArray(...));
    }

    public function getGroupMemberProfile(string $groupId, string $userId): Profile
    {
        $path = sprintf(
            '/v2/bot/group/%s/member/%s',
            $this->segment($groupId, 'group ID'),
            $this->segment($userId, 'user ID'),
        );

        return $this->parse($this->getJson($path), Profile::fromArray(...));
    }

    public function getRoomMemberProfile(string $roomId, string $userId): Profile
    {
        $path = sprintf(
            '/v2/bot/room/%s/member/%s',
            $this->segment($roomId, 'room ID'),
            $this->segment($userId, 'user ID'),
        );

        return $this->parse($this->getJson($path), Profile::fromArray(...));
    }

    public function createRichMenu(array $richMenu): string
    {
        if ($richMenu === []) {
            throw new InvalidArgumentException('The rich menu must not be empty.');
        }

        return $this->parse($this->postJson('/v2/bot/richmenu', $richMenu), self::richMenuId(...));
    }

    public function uploadRichMenuImage(string $richMenuId, string $imageContents, string $contentType = 'image/png'): void
    {
        $url = sprintf('%s/v2/bot/richmenu/%s/content', self::DATA_API_URL, $this->segment($richMenuId, 'rich menu ID'));

        if ($imageContents === '') {
            throw new InvalidArgumentException('The rich menu image must not be empty.');
        }

        $type = strtolower(trim($contentType));

        if (! in_array($type, self::RICH_MENU_IMAGE_TYPES, true)) {
            throw new InvalidArgumentException(sprintf(
                'The rich menu image must be image/png or image/jpeg; [%s] given.',
                $contentType,
            ));
        }

        // The full URL, so the image goes to api-data.line.me and not to the base URL.
        $this->ensureSuccessful($this->respond($this->http()->withBody($imageContents, $type)->post($url)));
    }

    public function getRichMenuList(): array
    {
        return $this->parse($this->getJson('/v2/bot/richmenu/list'), static function (array $data): array {
            $richMenus = [];

            foreach (Arr::array($data, 'richmenus') as $richMenu) {
                if (! is_array($richMenu)) {
                    throw new InvalidArgumentException('Each rich menu must be a JSON object.');
                }

                $richMenus[] = RichMenu::fromArray($richMenu);
            }

            return $richMenus;
        });
    }

    public function getRichMenu(string $richMenuId): RichMenu
    {
        $path = '/v2/bot/richmenu/'.$this->segment($richMenuId, 'rich menu ID');

        return $this->parse($this->getJson($path), RichMenu::fromArray(...));
    }

    public function deleteRichMenu(string $richMenuId): void
    {
        $this->ensureSuccessful($this->deleteJson('/v2/bot/richmenu/'.$this->segment($richMenuId, 'rich menu ID')));
    }

    public function setDefaultRichMenu(string $richMenuId): void
    {
        $this->ensureSuccessful($this->postEmpty('/v2/bot/user/all/richmenu/'.$this->segment($richMenuId, 'rich menu ID')));
    }

    public function getDefaultRichMenuId(): ?string
    {
        $response = $this->getJson('/v2/bot/user/all/richmenu');

        // LINE answers 404 when no default rich menu is set.
        if ($response->status() === 404) {
            return null;
        }

        return $this->parse($response, self::richMenuId(...));
    }

    public function cancelDefaultRichMenu(): void
    {
        $this->ensureSuccessful($this->deleteJson('/v2/bot/user/all/richmenu'));
    }

    public function linkRichMenuToUser(string $userId, string $richMenuId): void
    {
        $path = sprintf(
            '/v2/bot/user/%s/richmenu/%s',
            $this->segment($userId, 'user ID'),
            $this->segment($richMenuId, 'rich menu ID'),
        );

        $this->ensureSuccessful($this->postEmpty($path));
    }

    public function unlinkRichMenuFromUser(string $userId): void
    {
        $this->ensureSuccessful($this->deleteJson(sprintf('/v2/bot/user/%s/richmenu', $this->segment($userId, 'user ID'))));
    }

    public function issueStatelessChannelAccessToken(?string $clientId = null, ?string $clientSecret = null): StatelessAccessToken
    {
        $clientId ??= $this->channelId
            ?? throw InvalidConfigurationException::missing('messaging.channel_id', 'LINE_CHANNEL_ID');
        $clientSecret ??= $this->channelSecret
            ?? throw InvalidConfigurationException::missing('messaging.channel_secret', 'LINE_CHANNEL_SECRET');

        $this->requireValue($clientId, 'channel ID');
        $this->requireValue($clientSecret, 'channel secret');

        // Not through http(): this request has no channel access token, and in the stateless
        // auth mode http() calls this method to get one.
        $response = $this->sent(Http::baseUrl(self::API_URL)
            ->acceptJson()
            ->asForm()
            ->timeout($this->timeout)
            ->post('/oauth2/v3/token', [
                'grant_type' => 'client_credentials',
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
            ]));

        return $this->parse($response, StatelessAccessToken::fromArray(...));
    }

    /**
     * The request every Messaging API call starts from. Override it to add retries, a proxy and so on.
     *
     * The request that issues a stateless channel access token does not use it.
     */
    protected function http(): PendingRequest
    {
        return Http::baseUrl(self::API_URL)
            ->acceptJson()
            ->asJson()
            ->withToken($this->channelAccessToken())
            ->timeout($this->timeout);
    }

    /**
     * Send a message request. A 409 that says LINE already accepted the same retry key counts as success.
     *
     * @param  array<string, mixed>  $payload
     */
    private function send(string $path, array $payload, bool $notificationDisabled, ?string $retryKey = null): SendResult
    {
        if ($notificationDisabled) {
            $payload['notificationDisabled'] = true;
        }

        $headers = [];

        if ($retryKey !== null) {
            if (! Str::isUuid($retryKey)) {
                throw new InvalidArgumentException(sprintf('The retry key must be a UUID; [%s] given.', $retryKey));
            }

            $headers['X-Line-Retry-Key'] = $retryKey;
        }

        $response = $this->postJson($path, $payload, $headers);
        $acceptedRequestId = self::header($response, 'x-line-accepted-request-id');

        if (! ($response->status() === 409 && $acceptedRequestId !== null)) {
            $this->ensureSuccessful($response);
            $acceptedRequestId = null;
        }

        return $this->decode($response, static fn (array $data): SendResult => SendResult::fromArray(
            $data,
            requestId: self::header($response, 'x-line-request-id'),
            acceptedRequestId: $acceptedRequestId,
        ));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    private function postJson(string $path, array $payload, array $headers = []): Response
    {
        return $this->respond($this->http()->withHeaders($headers)->post($path, $payload));
    }

    /**
     * A POST without a body, like LINE's examples for the rich menu endpoints.
     */
    private function postEmpty(string $path): Response
    {
        return $this->respond($this->http()->send('POST', $path));
    }

    private function getJson(string $path): Response
    {
        return $this->respond($this->http()->get($path));
    }

    private function deleteJson(string $path): Response
    {
        return $this->respond($this->http()->delete($path));
    }

    /**
     * In the stateless auth mode, a 401 means LINE refused the cached token. Drop it, so the next call issues a new one.
     */
    private function respond(Response|PromiseInterface $response): Response
    {
        $response = $this->sent($response);

        if ($response->status() === 401 && $this->authMode === AuthMode::Stateless) {
            $this->tokenCache()->forget($this->tokenCacheKey());
        }

        return $response;
    }

    /**
     * Check the messages and turn Message objects into LINE message arrays.
     *
     * @param  array<array-key, mixed>  $messages
     * @return list<array<array-key, mixed>>
     */
    private function messages(array $messages): array
    {
        if ($messages === [] || count($messages) > self::MAX_MESSAGES) {
            throw new InvalidArgumentException(sprintf(
                'Send 1 to %d messages per request; %d given.',
                self::MAX_MESSAGES,
                count($messages),
            ));
        }

        $payload = [];

        foreach ($messages as $message) {
            if ($message instanceof Message) {
                $payload[] = $message->toArray();
            } elseif (is_array($message) && is_string($message['type'] ?? null) && $message['type'] !== '') {
                $payload[] = $message;
            } else {
                throw new InvalidArgumentException('Each message must be a Message object or a LINE message array with a "type".');
            }
        }

        return $payload;
    }

    /**
     * Check the multicast user IDs.
     *
     * @param  array<array-key, mixed>  $to
     * @return list<string>
     */
    private function recipients(array $to): array
    {
        if ($to === [] || count($to) > self::MAX_MULTICAST_RECIPIENTS) {
            throw new InvalidArgumentException(sprintf(
                'Multicast to 1 to %d user IDs per request; %d given.',
                self::MAX_MULTICAST_RECIPIENTS,
                count($to),
            ));
        }

        $userIds = [];

        foreach ($to as $userId) {
            if (! is_string($userId) || trim($userId) === '') {
                throw new InvalidArgumentException('Each multicast recipient must be a non-empty user ID.');
            }

            $userIds[] = $userId;
        }

        return $userIds;
    }

    private function requireValue(string $value, string $name): void
    {
        if (trim($value) === '') {
            throw new InvalidArgumentException(sprintf('The %s must not be empty.', $name));
        }
    }

    /**
     * An ID checked and encoded for use in a URL path.
     */
    private function segment(string $id, string $name): string
    {
        $this->requireValue($id, $name);

        return rawurlencode($id);
    }

    private function channelAccessToken(): string
    {
        if ($this->authMode === AuthMode::Stateless) {
            return $this->statelessToken();
        }

        return $this->channelAccessToken
            ?? throw InvalidConfigurationException::missing('messaging.channel_access_token', 'LINE_CHANNEL_ACCESS_TOKEN');
    }

    /**
     * The cached stateless token, or a new one. A new token is kept until shortly before it expires.
     */
    private function statelessToken(): string
    {
        $key = $this->tokenCacheKey();
        $cached = $this->tokenCache()->get($key);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $token = $this->issueStatelessChannelAccessToken();
        $seconds = $token->expiresIn - self::STATELESS_TOKEN_BUFFER;

        if ($seconds > 0) {
            $this->tokenCache()->put($key, $token->accessToken, $seconds);
        }

        return $token->accessToken;
    }

    private function tokenCache(): Cache
    {
        return $this->cache ?? throw new LogicException('The stateless auth mode needs a cache to keep the token in.');
    }

    private function tokenCacheKey(): string
    {
        $channelId = $this->channelId
            ?? throw InvalidConfigurationException::missing('messaging.channel_id', 'LINE_CHANNEL_ID');

        return 'laravel-line:stateless-token:'.$channelId;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function richMenuId(array $data): string
    {
        return Arr::string($data, 'richMenuId');
    }

    private static function header(Response $response, string $name): ?string
    {
        $value = $response->header($name);

        return $value !== '' ? $value : null;
    }
}
