<?php

declare(strict_types=1);

use Arga\LaravelLine\Exceptions\LineException;
use Arga\LaravelLine\Messages\Message;

arch('uses strict types')
    ->expect('Arga\LaravelLine')
    ->toUseStrictTypes();

arch('has no debugging calls')
    ->expect('Arga\LaravelLine')
    ->not->toUse(['dd', 'dump', 'ray', 'var_dump', 'die', 'exit']);

arch('data objects are final and readonly')
    ->expect('Arga\LaravelLine\Data')
    ->classes->toBeFinal()
    ->classes->toBeReadonly();

arch('webhook events are final and readonly')
    ->expect('Arga\LaravelLine\Events')
    ->classes->toBeFinal()
    ->classes->toBeReadonly();

arch('webhook classes are final and readonly')
    ->expect('Arga\LaravelLine\Webhook')
    ->classes->toBeFinal()
    ->classes->toBeReadonly();

arch('http classes are final')
    ->expect('Arga\LaravelLine\Http')
    ->classes->toBeFinal();

arch('messages are final and readonly and implement Message')
    ->expect('Arga\LaravelLine\Messages')
    ->classes->toBeFinal()
    ->classes->toBeReadonly()
    ->classes->toImplement(Message::class);

arch('exceptions implement LineException')
    ->expect('Arga\LaravelLine\Exceptions')
    ->classes->toImplement(LineException::class);

arch()->preset()->php();

arch()->preset()->security();
