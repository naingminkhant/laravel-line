<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Messages\Actions;

use Arga\LaravelLine\Concerns\ChecksMessageValues;
use InvalidArgumentException;

/**
 * When tapped, LINE opens a URI: a web page (http, https), a LINE URL scheme (line://) or a phone number (tel:).
 *
 * @see https://developers.line.biz/en/reference/messaging-api/#uri-action
 */
final readonly class UriAction implements Action
{
    use ChecksMessageValues;

    /**
     * @param  string  $label  The button label. In a quick reply it is 1 to 20 characters.
     * @param  string  $uri  The URI to open, at most 10000 characters.
     */
    public function __construct(
        public string $label,
        public string $uri,
    ) {
        self::requireValue($label, 'The label of a URI action');

        if (preg_match('/^(https?|line|tel):/i', $uri) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'The URI of a URI action must start with http:, https:, line: or tel:; got [%s].',
                $uri,
            ));
        }
    }

    public static function make(string $label, string $uri): self
    {
        return new self($label, $uri);
    }

    /**
     * @return array{type: 'uri', label: string, uri: string}
     */
    public function toArray(): array
    {
        return ['type' => 'uri', 'label' => $this->label, 'uri' => $this->uri];
    }
}
