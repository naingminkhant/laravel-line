<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Notifications;

use Arga\LaravelLine\Messages\Message;
use Arga\LaravelLine\Messages\TextMessage;
use InvalidArgumentException;

/**
 * The LINE messages of a notification, with how to send them. Return it from toLine().
 *
 * Like Laravel's MailMessage, each method changes this object and returns it.
 */
final class LineNotificationMessage
{
    /**
     * The messages to send, 1 to 5.
     *
     * @var list<Message|array<string, mixed>>
     */
    public array $messages = [];

    /**
     * Who gets the messages: a user, group or room ID (push), or a list of user IDs (multicast).
     * Null sends to the notifiable's route: routeNotificationFor('line').
     *
     * @var string|array<array-key, mixed>|null
     */
    public string|array|null $to = null;

    /** Whether to send without a push notification sound on the user's phone. */
    public bool $notificationDisabled = false;

    /** Whether to send an X-Line-Retry-Key, so that a retried request is not sent twice. */
    public bool $withRetryKey = false;

    /** The retry key to send. Null uses the notification's ID. */
    public ?string $retryKey = null;

    /**
     * @param  Message|array<array-key, mixed>|string  ...$messages  Message objects, LINE message arrays,
     *                                                               lists of them, or strings (sent as text).
     */
    public function __construct(Message|array|string ...$messages)
    {
        foreach ($messages as $message) {
            $this->message($message);
        }
    }

    /**
     * @param  Message|array<array-key, mixed>|string  ...$messages  Message objects, LINE message arrays,
     *                                                               lists of them, or strings (sent as text).
     */
    public static function make(Message|array|string ...$messages): self
    {
        return new self(...$messages);
    }

    /**
     * Add a message: a Message object, a LINE message array, a list of them, or a string (sent as text).
     *
     * @param  Message|array<array-key, mixed>|string  $message
     *
     * @throws InvalidArgumentException When a list holds something that is not a message, or a message array has no "type".
     */
    public function message(Message|array|string $message): self
    {
        if (is_array($message) && array_is_list($message)) {
            foreach ($message as $item) {
                if (! $item instanceof Message && ! is_array($item) && ! is_string($item)) {
                    throw new InvalidArgumentException(sprintf(
                        'Each LINE notification message must be a Message object, a LINE message array or a string; got %s.',
                        get_debug_type($item),
                    ));
                }

                $this->message($item);
            }

            return $this;
        }

        $this->messages[] = match (true) {
            is_string($message) => new TextMessage($message),
            is_array($message) => self::messageArray($message),
            default => $message,
        };

        return $this;
    }

    /**
     * Send to this recipient instead of the notifiable's route: a user, group or room ID (push),
     * or a list of up to 500 user IDs (multicast).
     *
     * @param  string|array<array-key, mixed>  $recipient
     */
    public function to(string|array $recipient): self
    {
        $this->to = $recipient;

        return $this;
    }

    /**
     * Send without a push notification sound on the user's phone.
     */
    public function notificationDisabled(bool $disabled = true): self
    {
        $this->notificationDisabled = $disabled;

        return $this;
    }

    /**
     * Send an X-Line-Retry-Key, so that LINE does not send the messages twice when the request is retried.
     *
     * Without a key, the notification's ID is used. Laravel keeps that ID when a queued notification
     * is retried, so a retry after a timeout does not send the messages again.
     *
     * @param  string|null  $key  A UUID to use as the retry key instead.
     */
    public function retryKey(?string $key = null): self
    {
        $this->withRetryKey = true;
        $this->retryKey = $key;

        return $this;
    }

    /**
     * A LINE message array: string keys and a "type", such as ['type' => 'image', ...].
     *
     * @param  array<array-key, mixed>  $message
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException When the array has no "type" or has a key that is not a string.
     */
    private static function messageArray(array $message): array
    {
        if (! is_string($message['type'] ?? null) || $message['type'] === '') {
            throw new InvalidArgumentException('A LINE message array needs a "type", such as ["type" => "text", "text" => "Hello"].');
        }

        $checked = [];

        foreach ($message as $key => $value) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('The keys of a LINE message array must be strings.');
            }

            $checked[$key] = $value;
        }

        return $checked;
    }
}
