<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Notifications;

use Arga\LaravelLine\Contracts\MessagingManager;
use Arga\LaravelLine\Data\SendResult;
use Arga\LaravelLine\Exceptions\LineApiException;
use Arga\LaravelLine\Messages\Message;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * Sends notifications as LINE messages, through the Messaging API. Use 'line' or LineChannel::class in via().
 *
 * The notification's toLine($notifiable) returns the messages. The recipient is the message's to(), or the
 * notifiable's routeNotificationFor('line'): a string is sent with push, a list of user IDs with multicast.
 */
final readonly class LineChannel
{
    public function __construct(
        private MessagingManager $messaging,
    ) {}

    /**
     * Send the notification. Nothing is sent when toLine() returns null or there is no recipient.
     *
     * @return SendResult|null The result, which Laravel passes to the NotificationSent event; null when nothing was sent.
     *
     * @throws LogicException When the notification has no toLine() method.
     * @throws InvalidArgumentException When toLine() returns something that is not a message, or a message is not valid.
     * @throws LineApiException When LINE refuses the request.
     */
    public function send(object $notifiable, Notification $notification): ?SendResult
    {
        if (! method_exists($notification, 'toLine')) {
            throw new LogicException(sprintf(
                'The notification [%s] needs a toLine() method to be sent through the LINE channel.',
                $notification::class,
            ));
        }

        $message = $this->message($notification->toLine($notifiable), $notification);

        if ($message === null || $message->messages === []) {
            return null;
        }

        $recipient = $this->recipient($message->to ?? $this->route($notifiable, $notification));

        if ($recipient === null) {
            return null;
        }

        $retryKey = $message->withRetryKey ? ($message->retryKey ?? $this->retryKeyOf($notification)) : null;

        return is_string($recipient)
            ? $this->messaging->push($recipient, $message->messages, $retryKey, $message->notificationDisabled)
            : $this->messaging->multicast($recipient, $message->messages, $retryKey, $message->notificationDisabled);
    }

    /**
     * What toLine() returned, as a LineNotificationMessage. Null means there is nothing to send.
     */
    private function message(mixed $message, Notification $notification): ?LineNotificationMessage
    {
        return match (true) {
            $message === null => null,
            $message instanceof LineNotificationMessage => $message,
            $message instanceof Message, is_string($message), is_array($message) => new LineNotificationMessage($message),
            default => throw new InvalidArgumentException(sprintf(
                'toLine() of [%s] must return a message, a list of messages, a string, a LineNotificationMessage or null; got %s.',
                $notification::class,
                get_debug_type($message),
            )),
        };
    }

    /**
     * The notifiable's LINE route: routeNotificationForLine() on a model, or Notification::route('line', ...).
     */
    private function route(object $notifiable, Notification $notification): mixed
    {
        return method_exists($notifiable, 'routeNotificationFor')
            ? $notifiable->routeNotificationFor('line', $notification)
            : null;
    }

    /**
     * One ID (push), a list of user IDs without blanks or repeats (multicast), or null when there is no one to send to.
     *
     * @return string|list<string>|null
     */
    private function recipient(mixed $route): string|array|null
    {
        if (is_string($route)) {
            return trim($route) !== '' ? $route : null;
        }

        if (! is_iterable($route)) {
            return null;
        }

        $ids = [];

        foreach ($route as $id) {
            if (is_string($id) && trim($id) !== '' && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids !== [] ? $ids : null;
    }

    /**
     * The notification's ID as the retry key. Laravel sets it to a UUID and keeps it when a queued
     * notification is retried. Without a usable ID, a new UUID is used.
     */
    private function retryKeyOf(Notification $notification): string
    {
        $id = $notification->id;

        return is_string($id) && Str::isUuid($id) ? $id : $this->messaging->retryKey();
    }
}
