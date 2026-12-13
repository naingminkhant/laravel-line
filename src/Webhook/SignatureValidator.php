<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Webhook;

use Arga\LaravelLine\Exceptions\InvalidConfigurationException;

/**
 * Checks the X-Line-Signature header of a LINE webhook: the Base64 HMAC-SHA256 of the raw
 * request body, keyed with the channel secret of the Messaging API channel.
 */
final readonly class SignatureValidator
{
    /**
     * @param  string|null  $channelSecret  The channel secret of the Messaging API channel.
     */
    public function __construct(
        private ?string $channelSecret = null,
    ) {}

    /**
     * The signature LINE sends for this body. Use it to sign webhook requests in your tests.
     *
     * @param  string  $body  The raw request body, exactly as sent. Don't decode and encode it again.
     *
     * @throws InvalidConfigurationException When the channel secret is not set.
     */
    public function sign(string $body): string
    {
        return base64_encode(hash_hmac('sha256', $body, $this->channelSecret(), true));
    }

    /**
     * Whether the signature belongs to the body. The comparison takes the same time for any wrong signature.
     *
     * @param  string  $body  The raw request body, exactly as sent.
     * @param  string|null  $signature  The X-Line-Signature header.
     *
     * @throws InvalidConfigurationException When the channel secret is not set.
     */
    public function isValid(string $body, ?string $signature): bool
    {
        // Sign first, so a missing secret is reported even for a request without a signature.
        $expected = $this->sign($body);

        return $signature !== null && $signature !== '' && hash_equals($expected, $signature);
    }

    private function channelSecret(): string
    {
        // An empty key would make the signature easy to forge, so refuse to sign without a secret.
        if ($this->channelSecret === null || trim($this->channelSecret) === '') {
            throw InvalidConfigurationException::missing('webhook.channel_secret', 'LINE_CHANNEL_SECRET');
        }

        return $this->channelSecret;
    }
}
