<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Tests\Fixtures;

use Illuminate\Notifications\Notifiable;

class LineUser
{
    use Notifiable;

    public function __construct(public mixed $lineRoute = 'U1') {}

    public function getKey(): int
    {
        return 1;
    }

    public function routeNotificationForLine(): mixed
    {
        return $this->lineRoute;
    }
}
