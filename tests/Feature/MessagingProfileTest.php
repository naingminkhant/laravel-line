<?php

declare(strict_types=1);

use Arga\LaravelLine\Data\GroupSummary;
use Arga\LaravelLine\Data\Profile;
use Arga\LaravelLine\Exceptions\LineApiException;
use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function profileAssertGet(string $path): void
{
    Http::assertSentCount(1);
    Http::assertSent(static fn (Request $request): bool => $request->method() === 'GET'
        && $request->url() === 'https://api.line.me'.$path
        && $request->header('Authorization') === ['Bearer '.TestCase::CHANNEL_ACCESS_TOKEN]);
}

it('gets a profile', function () {
    Http::fake(['api.line.me/*' => Http::response([
        'userId' => 'U1', 'displayName' => 'Brown', 'pictureUrl' => 'https://example.com/p', 'statusMessage' => 'Hi', 'language' => 'en',
    ])]);

    $profile = LineMessaging::getProfile('U1');

    expect($profile)->toBeInstanceOf(Profile::class)
        ->and($profile->userId)->toBe('U1')
        ->and($profile->displayName)->toBe('Brown')
        ->and($profile->pictureUrl)->toBe('https://example.com/p')
        ->and($profile->statusMessage)->toBe('Hi')
        ->and($profile->language)->toBe('en');
    profileAssertGet('/v2/bot/profile/U1');
});

it('gets a profile without optional fields', function () {
    Http::fake(['api.line.me/*' => Http::response(['userId' => 'U1', 'displayName' => 'Brown'])]);

    $profile = LineMessaging::getProfile('U1');

    expect($profile->pictureUrl)->toBeNull()
        ->and($profile->statusMessage)->toBeNull()
        ->and($profile->language)->toBeNull();
});

it('gets a group summary', function () {
    Http::fake(['api.line.me/*' => Http::response(['groupId' => 'C1', 'groupName' => 'Team', 'pictureUrl' => 'https://example.com/g'])]);

    $summary = LineMessaging::getGroupSummary('C1');

    expect($summary)->toBeInstanceOf(GroupSummary::class)
        ->and($summary->groupId)->toBe('C1')
        ->and($summary->groupName)->toBe('Team')
        ->and($summary->pictureUrl)->toBe('https://example.com/g');
    profileAssertGet('/v2/bot/group/C1/summary');
});

it('gets a group summary without a picture', function () {
    Http::fake(['api.line.me/*' => Http::response(['groupId' => 'C1', 'groupName' => 'Team'])]);

    expect(LineMessaging::getGroupSummary('C1')->pictureUrl)->toBeNull();
});

it('gets a group member profile', function () {
    Http::fake(['api.line.me/*' => Http::response(['userId' => 'U1', 'displayName' => 'Brown', 'pictureUrl' => 'https://example.com/p'])]);

    $profile = LineMessaging::getGroupMemberProfile('C1', 'U1');

    expect($profile->userId)->toBe('U1')
        ->and($profile->pictureUrl)->toBe('https://example.com/p')
        ->and($profile->statusMessage)->toBeNull();
    profileAssertGet('/v2/bot/group/C1/member/U1');
});

it('gets a room member profile', function () {
    Http::fake(['api.line.me/*' => Http::response(['userId' => 'U1', 'displayName' => 'Brown'])]);

    $profile = LineMessaging::getRoomMemberProfile('R1', 'U1');

    expect($profile->displayName)->toBe('Brown')
        ->and($profile->pictureUrl)->toBeNull();
    profileAssertGet('/v2/bot/room/R1/member/U1');
});

it('encodes IDs in the path', function () {
    Http::fake(['api.line.me/*' => Http::response(['userId' => 'U 1/x', 'displayName' => 'Brown'])]);

    LineMessaging::getProfile('U 1/x');
    profileAssertGet('/v2/bot/profile/U%201%2Fx');
});

it('encodes every ID of a member path', function () {
    Http::fake(['api.line.me/*' => Http::response(['userId' => 'U1', 'displayName' => 'Brown'])]);

    LineMessaging::getGroupMemberProfile('C 1/x', 'U 2/y');
    profileAssertGet('/v2/bot/group/C%201%2Fx/member/U%202%2Fy');
});

it('refuses blank IDs and sends nothing', function (Closure $call, string $message) {
    Http::fake();

    expect($call)->toThrow(InvalidArgumentException::class, $message);
    Http::assertNothingSent();
})->with([
    'profile' => [fn () => LineMessaging::getProfile(''), 'The user ID must not be empty.'],
    'profile blank' => [fn () => LineMessaging::getProfile('  '), 'The user ID must not be empty.'],
    'group summary' => [fn () => LineMessaging::getGroupSummary(''), 'The group ID must not be empty.'],
    'group member group' => [fn () => LineMessaging::getGroupMemberProfile('', 'U1'), 'The group ID must not be empty.'],
    'group member user' => [fn () => LineMessaging::getGroupMemberProfile('C1', ''), 'The user ID must not be empty.'],
    'room member room' => [fn () => LineMessaging::getRoomMemberProfile('', 'U1'), 'The room ID must not be empty.'],
    'room member user' => [fn () => LineMessaging::getRoomMemberProfile('R1', ' '), 'The user ID must not be empty.'],
]);

it('throws for a 404', function (Closure $call) {
    Http::fake(['api.line.me/*' => Http::response(['message' => 'Not found'], 404)]);

    try {
        $call();
    } catch (LineApiException $e) {
        expect($e->status)->toBe(404)
            ->and($e->errorDescription)->toBe('Not found');

        return;
    }

    throw new RuntimeException('No LineApiException was thrown.');
})->with([
    'profile' => [fn () => LineMessaging::getProfile('U1')],
    'group summary' => [fn () => LineMessaging::getGroupSummary('C1')],
    'group member' => [fn () => LineMessaging::getGroupMemberProfile('C1', 'U1')],
    'room member' => [fn () => LineMessaging::getRoomMemberProfile('R1', 'U1')],
]);

it('throws for a body it cannot read', function () {
    Http::fake(['api.line.me/*' => Http::response(['userId' => 'U1'])]);

    LineMessaging::getProfile('U1');
})->throws(LineApiException::class, 'unexpected response');
