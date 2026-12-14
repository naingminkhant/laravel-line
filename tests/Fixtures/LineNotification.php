<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Tests\Fixtures;

use Closure;
use Illuminate\Notifications\Notification;

class LineNotification extends Notification
{
    /** @param  list<string>  $channels */
    public function __construct(public mixed $payload = null, public array $channels = ['line']) {}

    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    public function toLine(object $notifiable): mixed
    {
        // A closure builds the value late, so datasets can hold message objects.
        return $this->payload instanceof Closure ? ($this->payload)() : $this->payload;
    }
}
