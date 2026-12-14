<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Tests\Fixtures;

use Illuminate\Notifications\Notification;

class NoToLineNotification extends Notification
{
    public function via(object $notifiable): array
    {
        return ['line'];
    }
}
