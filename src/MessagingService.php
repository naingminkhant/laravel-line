<?php

declare(strict_types=1);

namespace Arga\LaravelLine;

use Arga\LaravelLine\Concerns\HandlesLineResponses;
use Arga\LaravelLine\Contracts\MessagingManager;
use Arga\LaravelLine\Data\MessageQuota;
use Arga\LaravelLine\Data\QuotaConsumption;
use Arga\LaravelLine\Data\SendResult;
use Arga\LaravelLine\Exceptions\InvalidConfigurationException;
use Arga\LaravelLine\Messages\Message;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;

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

    /** The most messages LINE accepts in one request. */
    public const int MAX_MESSAGES = 5;

    /** The most user IDs LINE accepts in one multicast request. */
    public const int MAX_MULTICAST_RECIPIENTS = 500;

    /**
     * @param  string|null  $channelAccessToken  The channel access token of the Messaging API channel.
     * @param  int  $timeout  HTTP timeout in seconds.
     */
    public function __construct(
        private readonly ?string $channelAccessToken = null,
        private readonly int $timeout = 10,
    ) {}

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

    /**
     * The request every Messaging API call starts from. Override it to add retries, a proxy and so on.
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
        return $this->sent($this->http()->withHeaders($headers)->post($path, $payload));
    }

    private function getJson(string $path): Response
    {
        return $this->sent($this->http()->get($path));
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

    private function channelAccessToken(): string
    {
        return $this->channelAccessToken
            ?? throw InvalidConfigurationException::missing('messaging.channel_access_token', 'LINE_CHANNEL_ACCESS_TOKEN');
    }

    private static function header(Response $response, string $name): ?string
    {
        $value = $response->header($name);

        return $value !== '' ? $value : null;
    }
}
