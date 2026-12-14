<?php

declare(strict_types=1);

use Arga\LaravelLine\Exceptions\LineException;
use Arga\LaravelLine\Messages\Actions\Action;
use Arga\LaravelLine\Messages\Message;
use Arga\LaravelLine\Messages\QuickReply;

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
    ->classes->toImplement(Message::class)
    ->ignoring([QuickReply::class, 'Arga\LaravelLine\Messages\Actions']);

arch('quick replies and actions are final and readonly')
    ->expect([QuickReply::class, 'Arga\LaravelLine\Messages\Actions'])
    ->classes->toBeFinal()
    ->classes->toBeReadonly();

arch('actions implement Action')
    ->expect('Arga\LaravelLine\Messages\Actions')
    ->classes->toImplement(Action::class);

arch('notification classes are final')
    ->expect('Arga\LaravelLine\Notifications')
    ->classes->toBeFinal();

arch('exceptions implement LineException')
    ->expect('Arga\LaravelLine\Exceptions')
    ->classes->toImplement(LineException::class);

arch()->preset()->php();

arch()->preset()->security();
