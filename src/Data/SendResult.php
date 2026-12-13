<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Data;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;
use InvalidArgumentException;

/**
 * The result of a reply, push, multicast or broadcast request.
 *
 * @implements Arrayable<string, string|list<array<string, string>>|null>
 */
final readonly class SendResult implements Arrayable
{
    /**
     * @param  list<SentMessage>  $sentMessages  The sent messages. Only reply and push requests list them.
     * @param  string|null  $requestId  LINE's ID for this request (the x-line-request-id header). Log it for support.
     * @param  string|null  $acceptedRequestId  Set when LINE had already accepted a request with the same retry key.
     *                                          It is the ID of that earlier request; nothing was sent again.
     */
    public function __construct(
        public array $sentMessages = [],
        public ?string $requestId = null,
        public ?string $acceptedRequestId = null,
    ) {}

    /**
     * Create the result from the JSON body and headers LINE returns.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data, ?string $requestId = null, ?string $acceptedRequestId = null): self
    {
        $sentMessages = [];

        foreach (Arr::array($data, 'sentMessages', []) as $message) {
            if (! is_array($message)) {
                throw new InvalidArgumentException('Each sent message must be a JSON object.');
            }

            $sentMessages[] = SentMessage::fromArray($message);
        }

        return new self($sentMessages, $requestId, $acceptedRequestId);
    }

    /**
     * Whether LINE had already accepted a request with the same retry key, so nothing was sent again.
     */
    public function wasAlreadyAccepted(): bool
    {
        return $this->acceptedRequestId !== null;
    }

    /**
     * @return array{sentMessages: list<array<string, string>>, requestId: string|null, acceptedRequestId: string|null}
     */
    public function toArray(): array
    {
        return [
            'sentMessages' => array_map(static fn (SentMessage $message): array => $message->toArray(), $this->sentMessages),
            'requestId' => $this->requestId,
            'acceptedRequestId' => $this->acceptedRequestId,
        ];
    }
}
