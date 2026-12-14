<?php

declare(strict_types=1);

use Arga\LaravelLine\Data\RichMenu;
use Arga\LaravelLine\Exceptions\LineApiException;
use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const RICH_MENU_ID = 'richmenu-8dfdfc571eca39c0ffcd1f799519c5b5';

function richMenuLine(): array
{
    return [
        'richMenuId' => RICH_MENU_ID,
        'size' => ['width' => 2500, 'height' => 1686],
        'selected' => false,
        'name' => 'Main',
        'chatBarText' => 'Tap',
        'areas' => [[
            'bounds' => ['x' => 0, 'y' => 0, 'width' => 2500, 'height' => 1686],
            'action' => ['type' => 'postback', 'data' => 'a=1'],
        ]],
    ];
}

function richMenuInput(): array
{
    $menu = richMenuLine();
    unset($menu['richMenuId']);

    return $menu;
}

/** Assert one request: method, full URL, Bearer header and raw body. */
function richMenuAssertSent(string $method, string $url, string $body = ''): void
{
    Http::assertSentCount(1);
    Http::assertSent(static fn (Request $request): bool => $request->method() === $method
        && $request->url() === $url
        && $request->header('Authorization') === ['Bearer '.TestCase::CHANNEL_ACCESS_TOKEN]
        && $request->body() === $body);
}

function richMenuError(Closure $call): LineApiException
{
    try {
        $call();
    } catch (LineApiException $e) {
        return $e;
    }

    throw new RuntimeException('No LineApiException was thrown.');
}

it('creates a rich menu', function () {
    Http::fake(['api.line.me/*' => Http::response(['richMenuId' => RICH_MENU_ID])]);

    expect(LineMessaging::createRichMenu(richMenuInput()))->toBe(RICH_MENU_ID);

    Http::assertSentCount(1);
    Http::assertSent(static fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'https://api.line.me/v2/bot/richmenu'
        && $request->header('Content-Type') === ['application/json']
        && $request->header('Authorization') === ['Bearer '.TestCase::CHANNEL_ACCESS_TOKEN]
        && $request->data() === richMenuInput());
});

it('refuses an empty rich menu and sends nothing', function () {
    Http::fake();

    expect(fn () => LineMessaging::createRichMenu([]))->toThrow(InvalidArgumentException::class);
    Http::assertNothingSent();
});

it('throws the details when LINE refuses a rich menu', function () {
    Http::fake(['api.line.me/*' => Http::response([
        'message' => 'The request body has 1 error(s)',
        'details' => [['message' => 'must not be null', 'property' => 'name']],
    ], 400)]);

    $e = richMenuError(fn () => LineMessaging::createRichMenu(['size' => []]));

    expect($e->status)->toBe(400)
        ->and($e->details)->toBe([['message' => 'must not be null', 'property' => 'name']]);
});

it('throws when the created ID is missing', function () {
    Http::fake(['api.line.me/*' => Http::response(['ok' => true])]);

    LineMessaging::createRichMenu(richMenuInput());
})->throws(LineApiException::class, 'unexpected response');

it('uploads an image', function () {
    Http::fake(['api-data.line.me/*' => Http::response([])]);

    LineMessaging::uploadRichMenuImage(RICH_MENU_ID, 'png-bytes');

    Http::assertSentCount(1);
    Http::assertSent(static fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'https://api-data.line.me/v2/bot/richmenu/'.RICH_MENU_ID.'/content'
        && $request->body() === 'png-bytes'
        && $request->header('Content-Type')[0] === 'image/png'
        && $request->header('Authorization') === ['Bearer '.TestCase::CHANNEL_ACCESS_TOKEN]);
});

it('sends the image bytes untouched', function () {
    Http::fake(['api-data.line.me/*' => Http::response([])]);
    $bytes = "\x89PNG\r\n\x1a\n\x00\x00\xff\xfe\x00\"{}";

    LineMessaging::uploadRichMenuImage(RICH_MENU_ID, $bytes);

    Http::assertSent(static fn (Request $request): bool => $request->body() === $bytes);
});

it('uploads a jpeg', function () {
    Http::fake(['api-data.line.me/*' => Http::response([])]);

    LineMessaging::uploadRichMenuImage(RICH_MENU_ID, 'jpg-bytes', 'image/jpeg');

    Http::assertSent(static fn (Request $request): bool => $request->header('Content-Type')[0] === 'image/jpeg');
});

it('normalizes the content type', function () {
    Http::fake(['api-data.line.me/*' => Http::response([])]);

    LineMessaging::uploadRichMenuImage(RICH_MENU_ID, 'jpg-bytes', 'IMAGE/JPEG ');

    Http::assertSent(static fn (Request $request): bool => $request->header('Content-Type')[0] === 'image/jpeg');
});

it('refuses a bad upload and sends nothing', function (string $id, string $bytes, string $type) {
    Http::fake();

    expect(fn () => LineMessaging::uploadRichMenuImage($id, $bytes, $type))->toThrow(InvalidArgumentException::class);
    Http::assertNothingSent();
})->with([
    'gif' => [RICH_MENU_ID, 'x', 'image/gif'],
    'text' => [RICH_MENU_ID, 'x', 'text/plain'],
    'empty type' => [RICH_MENU_ID, 'x', ''],
    'empty contents' => [RICH_MENU_ID, '', 'image/png'],
    'blank ID' => ['', 'x', 'image/png'],
]);

it('throws when LINE refuses the image', function (int $status) {
    Http::fake(['api-data.line.me/*' => Http::response(['message' => 'bad image'], $status)]);

    $e = richMenuError(fn () => LineMessaging::uploadRichMenuImage(RICH_MENU_ID, 'x'));

    expect($e->status)->toBe($status);
})->with([400, 415]);

it('lists rich menus', function () {
    Http::fake(['api.line.me/*' => Http::response(['richmenus' => [richMenuLine(), [...richMenuLine(), 'richMenuId' => 'richmenu-2']]])]);

    $menus = LineMessaging::getRichMenuList();

    expect($menus)->toHaveCount(2)
        ->and($menus[0])->toBeInstanceOf(RichMenu::class)
        ->and($menus[0]->richMenuId)->toBe(RICH_MENU_ID)
        ->and($menus[0]->toArray())->toBe(richMenuLine())
        ->and($menus[1]->richMenuId)->toBe('richmenu-2');
    richMenuAssertSent('GET', 'https://api.line.me/v2/bot/richmenu/list');
});

it('lists no rich menus', function () {
    Http::fake(['api.line.me/*' => Http::response(['richmenus' => []])]);

    expect(LineMessaging::getRichMenuList())->toBe([]);
});

it('throws for a list entry that is not an object', function () {
    Http::fake(['api.line.me/*' => Http::response(['richmenus' => ['nope']])]);

    LineMessaging::getRichMenuList();
})->throws(LineApiException::class, 'unexpected response');

it('gets a rich menu', function () {
    Http::fake(['api.line.me/*' => Http::response(richMenuLine())]);

    $menu = LineMessaging::getRichMenu(RICH_MENU_ID);

    expect($menu)->toBeInstanceOf(RichMenu::class)
        ->and($menu->name)->toBe('Main')
        ->and($menu->width)->toBe(2500);
    richMenuAssertSent('GET', 'https://api.line.me/v2/bot/richmenu/'.RICH_MENU_ID);
});

it('deletes a rich menu', function () {
    Http::fake(['api.line.me/*' => Http::response([])]);

    LineMessaging::deleteRichMenu(RICH_MENU_ID);

    richMenuAssertSent('DELETE', 'https://api.line.me/v2/bot/richmenu/'.RICH_MENU_ID);
});

it('sets the default rich menu', function () {
    Http::fake(['api.line.me/*' => Http::response([])]);

    LineMessaging::setDefaultRichMenu(RICH_MENU_ID);

    richMenuAssertSent('POST', 'https://api.line.me/v2/bot/user/all/richmenu/'.RICH_MENU_ID);
});

it('links a rich menu to a user', function () {
    Http::fake(['api.line.me/*' => Http::response([])]);

    LineMessaging::linkRichMenuToUser('U1', RICH_MENU_ID);

    richMenuAssertSent('POST', 'https://api.line.me/v2/bot/user/U1/richmenu/'.RICH_MENU_ID);
});

it('gets the default rich menu ID', function () {
    Http::fake(['api.line.me/*' => Http::response(['richMenuId' => RICH_MENU_ID])]);

    expect(LineMessaging::getDefaultRichMenuId())->toBe(RICH_MENU_ID);
    richMenuAssertSent('GET', 'https://api.line.me/v2/bot/user/all/richmenu');
});

it('has no default rich menu on a 404', function () {
    Http::fake(['api.line.me/*' => Http::response(['message' => 'Not found'], 404)]);

    expect(LineMessaging::getDefaultRichMenuId())->toBeNull();
});

it('throws for other errors when getting the default', function () {
    Http::fake(['api.line.me/*' => Http::response(['message' => 'Forbidden'], 403)]);

    expect(richMenuError(fn () => LineMessaging::getDefaultRichMenuId())->status)->toBe(403);
});

it('cancels the default rich menu', function () {
    Http::fake(['api.line.me/*' => Http::response([])]);

    LineMessaging::cancelDefaultRichMenu();

    richMenuAssertSent('DELETE', 'https://api.line.me/v2/bot/user/all/richmenu');
});

it('unlinks a rich menu from a user', function () {
    Http::fake(['api.line.me/*' => Http::response([])]);

    LineMessaging::unlinkRichMenuFromUser('U1');

    richMenuAssertSent('DELETE', 'https://api.line.me/v2/bot/user/U1/richmenu');
});

it('encodes IDs in rich menu paths', function () {
    Http::fake(['api.line.me/*' => Http::response([])]);

    LineMessaging::linkRichMenuToUser('U 1/x', 'rich/menu 1');

    richMenuAssertSent('POST', 'https://api.line.me/v2/bot/user/U%201%2Fx/richmenu/rich%2Fmenu%201');
});

it('refuses blank IDs and sends nothing', function (Closure $call) {
    Http::fake();

    expect($call)->toThrow(InvalidArgumentException::class, 'must not be empty');
    Http::assertNothingSent();
})->with([
    'get' => [fn () => LineMessaging::getRichMenu('')],
    'delete' => [fn () => LineMessaging::deleteRichMenu(' ')],
    'set default' => [fn () => LineMessaging::setDefaultRichMenu('')],
    'link user' => [fn () => LineMessaging::linkRichMenuToUser('', RICH_MENU_ID)],
    'link menu' => [fn () => LineMessaging::linkRichMenuToUser('U1', '')],
    'unlink' => [fn () => LineMessaging::unlinkRichMenuFromUser('')],
]);

it('throws when LINE refuses a rich menu call', function (Closure $call) {
    Http::fake(['api.line.me/*' => Http::response(['message' => 'Not found'], 404)]);

    expect(richMenuError($call)->status)->toBe(404);
})->with([
    'get' => [fn () => LineMessaging::getRichMenu(RICH_MENU_ID)],
    'list' => [fn () => LineMessaging::getRichMenuList()],
    'delete' => [fn () => LineMessaging::deleteRichMenu(RICH_MENU_ID)],
    'set default' => [fn () => LineMessaging::setDefaultRichMenu(RICH_MENU_ID)],
    'cancel default' => [fn () => LineMessaging::cancelDefaultRichMenu()],
    'link' => [fn () => LineMessaging::linkRichMenuToUser('U1', RICH_MENU_ID)],
    'unlink' => [fn () => LineMessaging::unlinkRichMenuFromUser('U1')],
]);
