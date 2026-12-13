<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Contracts;

use Arga\LaravelLine\Data\MessageQuota;
use Arga\LaravelLine\Data\QuotaConsumption;
use Arga\LaravelLine\Data\SendResult;
use Arga\LaravelLine\Exceptions\InvalidConfigurationException;
use Arga\LaravelLine\Exceptions\LineApiException;
use Arga\LaravelLine\Messages\Message;
use Illuminate\Http\Client\ConnectionException;
use InvalidArgumentException;

/**
 * A LINE Messaging API client.
 *
 * Every method that takes messages accepts 1 to 5 of them. Each one is a Message object
 * (TextMessage, StickerMessage) or a plain LINE message array.
 *
 * @see https://developers.line.biz/en/reference/messaging-api/
 */
interface MessagingManager
{
    /**
     * Reply to a webhook event, with the reply token from that event.
     *
     * @param  array<int, Message|array<string, mixed>>  $messages
     *
     * @throws InvalidArgumentException When the reply token is empty or there are not 1 to 5 valid messages.
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function reply(string $replyToken, array $messages, bool $notificationDisabled = false): SendResult;

    /**
     * Send messages to one user, group chat or multi-person chat.
     *
     * @param  string  $to  A user ID, group ID or room ID.
     * @param  array<int, Message|array<string, mixed>>  $messages
     * @param  string|null  $retryKey  A UUID (see retryKey()). Send the same key again to retry safely.
     *
     * @throws InvalidArgumentException When the recipient is empty, the retry key is not a UUID,
     *                                  or there are not 1 to 5 valid messages.
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function push(string $to, array $messages, ?string $retryKey = null, bool $notificationDisabled = false): SendResult;

    /**
     * Send the same messages to up to 500 users.
     *
     * @param  array<int, string>  $to  User IDs. Max 500.
     * @param  array<int, Message|array<string, mixed>>  $messages
     * @param  string|null  $retryKey  A UUID (see retryKey()). Send the same key again to retry safely.
     *
     * @throws InvalidArgumentException When there are not 1 to 500 user IDs, the retry key is not a UUID,
     *                                  or there are not 1 to 5 valid messages.
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function multicast(array $to, array $messages, ?string $retryKey = null, bool $notificationDisabled = false): SendResult;

    /**
     * Send messages to every user who added your LINE Official Account as a friend.
     *
     * @param  array<int, Message|array<string, mixed>>  $messages
     * @param  string|null  $retryKey  A UUID (see retryKey()). Send the same key again to retry safely.
     *
     * @throws InvalidArgumentException When the retry key is not a UUID or there are not 1 to 5 valid messages.
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function broadcast(array $messages, ?string $retryKey = null, bool $notificationDisabled = false): SendResult;

    /**
     * Show a loading animation in a one-on-one chat. It disappears after the given time
     * or when your next message arrives.
     *
     * @param  string  $chatId  The user ID. Group chats and multi-person chats are not supported.
     * @param  int  $loadingSeconds  5 to 60, in steps of 5.
     *
     * @throws InvalidArgumentException When the chat ID is empty or the time is not 5 to 60 in steps of 5.
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function showLoadingAnimation(string $chatId, int $loadingSeconds = 20): void;

    /**
     * Mark the messages in a chat as read, up to the message the token belongs to.
     *
     * @param  string  $markAsReadToken  From the markAsReadToken property of a message webhook event.
     *
     * @throws InvalidArgumentException When the token is empty.
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function markAsRead(string $markAsReadToken): void;

    /**
     * Get the target limit for sending messages this month.
     *
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function getQuota(): MessageQuota;

    /**
     * Get how many messages were sent this month.
     *
     * @throws InvalidConfigurationException
     * @throws LineApiException
     * @throws ConnectionException
     */
    public function getQuotaConsumption(): QuotaConsumption;

    /**
     * Make a new retry key (a UUID v4) for push, multicast or broadcast.
     *
     * Keep it, for example in a queued job, and send the same key on every retry of the same request.
     * LINE then sends the messages only once.
     */
    public function retryKey(): string;
}
