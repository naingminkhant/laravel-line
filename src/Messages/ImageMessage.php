<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Messages;

use Arga\LaravelLine\Concerns\ChecksMessageValues;
use InvalidArgumentException;

/**
 * An image message. LINE downloads the images from your URLs.
 *
 * ImageMessage::make('https://example.com/photo.jpg'). The message is immutable: each method returns
 * a new message, so use the value it returns.
 *
 * @see https://developers.line.biz/en/reference/messaging-api/#image-message
 */
final readonly class ImageMessage implements Message
{
    use ChecksMessageValues;

    /** The URL of the small image shown in the chat. */
    public string $previewImageUrl;

    /**
     * @param  string  $originalContentUrl  The image: an HTTPS URL of a JPEG or PNG of at most 10 MB.
     * @param  string|null  $previewImageUrl  The preview: an HTTPS URL of a JPEG or PNG of at most 1 MB.
     *                                        Defaults to the original image.
     * @param  QuickReply|null  $quickReply  Quick reply buttons to show under the message.
     *
     * @throws InvalidArgumentException When a URL is not an HTTPS URL or the quick reply has no buttons.
     */
    public function __construct(
        public string $originalContentUrl,
        ?string $previewImageUrl = null,
        public ?QuickReply $quickReply = null,
    ) {
        self::requireHttpsUrl($originalContentUrl, 'The image URL');

        $this->previewImageUrl = $previewImageUrl ?? $originalContentUrl;

        self::requireHttpsUrl($this->previewImageUrl, 'The preview image URL');
        self::requireButtons($quickReply);
    }

    public static function make(string $originalUrl, ?string $previewUrl = null): self
    {
        return new self($originalUrl, $previewUrl);
    }

    /**
     * Show quick reply buttons under the message. Null removes them. Returns a new message.
     */
    public function quickReply(?QuickReply $quickReply): self
    {
        return new self($this->originalContentUrl, $this->previewImageUrl, $quickReply);
    }

    /**
     * @return array{type: 'image', originalContentUrl: string, previewImageUrl: string, quickReply?: array{items: list<array<string, mixed>>}}
     */
    public function toArray(): array
    {
        $message = [
            'type' => 'image',
            'originalContentUrl' => $this->originalContentUrl,
            'previewImageUrl' => $this->previewImageUrl,
        ];

        if ($this->quickReply !== null) {
            $message['quickReply'] = $this->quickReply->toArray();
        }

        return $message;
    }
}
