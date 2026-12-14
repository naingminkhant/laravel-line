<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Data;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;
use InvalidArgumentException;

/**
 * A rich menu created with the Messaging API.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class RichMenu implements Arrayable
{
    /**
     * @param  string  $richMenuId  The rich menu ID.
     * @param  int  $width  Width of the rich menu image, in pixels.
     * @param  int  $height  Height of the rich menu image, in pixels.
     * @param  bool  $selected  Whether the rich menu opens by default.
     * @param  string  $name  Name for managing the rich menu. Users do not see it.
     * @param  string  $chatBarText  Text on the chat bar.
     * @param  list<array<array-key, mixed>>  $areas  The tappable areas, each with "bounds" and "action", as LINE sends them.
     */
    public function __construct(
        public string $richMenuId,
        public int $width,
        public int $height,
        public bool $selected,
        public string $name,
        public string $chatBarText,
        public array $areas = [],
    ) {}

    /**
     * Create the rich menu from the JSON body LINE returns.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $size = Arr::array($data, 'size');
        $areas = [];

        foreach (Arr::array($data, 'areas') as $area) {
            if (! is_array($area)) {
                throw new InvalidArgumentException('Each rich menu area must be a JSON object.');
            }

            $areas[] = $area;
        }

        return new self(
            richMenuId: Arr::string($data, 'richMenuId'),
            width: Arr::integer($size, 'width'),
            height: Arr::integer($size, 'height'),
            selected: Arr::boolean($data, 'selected'),
            name: Arr::string($data, 'name'),
            chatBarText: Arr::string($data, 'chatBarText'),
            areas: $areas,
        );
    }

    /**
     * The rich menu with LINE's own keys.
     *
     * @return array{richMenuId: string, size: array{width: int, height: int}, selected: bool, name: string, chatBarText: string, areas: list<array<array-key, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'richMenuId' => $this->richMenuId,
            'size' => ['width' => $this->width, 'height' => $this->height],
            'selected' => $this->selected,
            'name' => $this->name,
            'chatBarText' => $this->chatBarText,
            'areas' => $this->areas,
        ];
    }
}
