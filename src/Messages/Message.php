<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Messages;

use Illuminate\Contracts\Support\Arrayable;

/**
 * A LINE message object. toArray() returns the JSON object LINE expects.
 *
 * You can also pass a plain LINE message array (image, flex, template and so on)
 * wherever a message is accepted.
 *
 * @see https://developers.line.biz/en/reference/messaging-api/#message-objects
 *
 * @extends Arrayable<string, mixed>
 */
interface Message extends Arrayable {}
