<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Messages\Actions;

use Illuminate\Contracts\Support\Arrayable;

/**
 * A LINE action object: what happens when a user taps a button. toArray() returns the JSON object LINE expects.
 *
 * Use it in a QuickReply, or put its toArray() in the contents of a Flex message.
 *
 * @see https://developers.line.biz/en/reference/messaging-api/#action-objects
 *
 * @extends Arrayable<string, string>
 */
interface Action extends Arrayable {}
