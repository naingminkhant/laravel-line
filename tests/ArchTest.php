<?php

declare(strict_types=1);

use Arga\LaravelLine\Exceptions\LineException;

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

arch('exceptions implement LineException')
    ->expect('Arga\LaravelLine\Exceptions')
    ->classes->toImplement(LineException::class);

arch()->preset()->php();

arch()->preset()->security();
