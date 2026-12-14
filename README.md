# Laravel LINE

A LINE Login v2.1 (OAuth 2.1 and OpenID Connect) and LINE Messaging API client for Laravel. It also receives LINE webhooks and sends Laravel notifications as LINE messages.

[![Latest Version on Packagist](https://img.shields.io/packagist/v/arga/laravel-line.svg?style=flat-square)](https://packagist.org/packages/arga/laravel-line)
[![Tests](https://img.shields.io/github/actions/workflow/status/naingminkhant/laravel-line/tests.yml?branch=master&label=tests&style=flat-square)](https://github.com/naingminkhant/laravel-line/actions/workflows/tests.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/arga/laravel-line.svg?style=flat-square)](https://packagist.org/packages/arga/laravel-line)
[![License: MIT](https://img.shields.io/packagist/l/arga/laravel-line.svg?style=flat-square)](LICENSE)

With LINE Login you can:

- build the LINE login URL,
- exchange the code from the callback for tokens,
- refresh, verify and revoke access tokens,
- let LINE verify an ID token (this is the only way to get the user's email),
- get the user's profile.

It works for web login. It also works for checking the tokens that a mobile app sends to your API.

With the Messaging API you can:

- reply to messages, push messages to users and groups, send to many users at once, and broadcast,
- build text, sticker, image and Flex messages with fluent classes, and add quick reply buttons,
- send any other LINE message type as a plain array,
- retry a send safely, so a user never gets the same message twice,
- show a loading animation and mark messages as read,
- get the profile of a user, or the name and icon of a group,
- create rich menus, upload their images, and show them to everyone or to one user,
- use short-lived stateless channel access tokens instead of a long-lived one,
- check your monthly message quota.

With webhooks you can:

- check the signature of each request from LINE,
- get Laravel events for messages, new friends, blocks, postbacks and group joins and leaves,
- listen to every other event type with one catch-all event.

See [Webhooks](#webhooks).

With notifications you can:

- send a Laravel notification to a LINE user, group or room with the `line` channel,
- queue it and retry it without sending it twice.

See [Notifications](#notifications). LINE Notify ended in March 2025. This channel uses the Messaging API instead.

## Requirements

- PHP 8.3 or higher
- Laravel 12 or 13
- A LINE Login channel, for LINE Login (create one in the [LINE Developers Console](https://developers.line.biz/console/))
- A Messaging API channel, for the Messaging API and webhooks. This is a separate channel. The LINE Login channel does not work for messaging or webhooks.

## Installation

```bash
composer require arga/laravel-line
```

Package auto-discovery registers the service provider and the `LaravelLine` and `LineMessaging` facade aliases.

## Configuration

Publish the config file:

```bash
php artisan vendor:publish --tag=laravel-line-config
```

This creates `config/laravel-line.php`. Then add these values to your `.env` file. Add only the ones for the parts you use:

```dotenv
LINE_CLIENT_ID=your-channel-id
LINE_CLIENT_SECRET=your-channel-secret
LINE_REDIRECT_URI=https://example.com/auth/line/callback
LINE_CHANNEL_ACCESS_TOKEN=your-channel-access-token
LINE_CHANNEL_SECRET=your-messaging-api-channel-secret
```

| Variable | Description |
| --- | --- |
| `LINE_CLIENT_ID` | The Channel ID. Find it on the channel's "Basic settings" tab. |
| `LINE_CLIENT_SECRET` | The Channel secret. Find it on the channel's "Basic settings" tab. Keep it out of version control. |
| `LINE_REDIRECT_URI` | Where LINE sends the user after login. It must match a "Callback URL" on the channel's "LINE Login" tab exactly. |
| `LINE_CHANNEL_ACCESS_TOKEN` | The channel access token of your Messaging API channel. Only needed for messaging. Keep it out of version control. See [Setup](#setup). |
| `LINE_CHANNEL_SECRET` | The channel secret of your Messaging API channel. Find it on the channel's "Basic settings" tab. Needed for webhooks, and for the stateless auth mode. It is not the same as `LINE_CLIENT_SECRET`. Keep it out of version control. See [Webhooks](#webhooks). |
| `LINE_MESSAGING_AUTH_MODE` | Optional. `static` (the default) or `stateless`. See [Stateless channel access tokens](#stateless-channel-access-tokens). |
| `LINE_CHANNEL_ID` | The channel ID of your Messaging API channel. Find it on the channel's "Basic settings" tab. Only needed for the stateless auth mode. |
| `LINE_TIMEOUT` | Optional. How many seconds to wait for LINE. The default is 10. It applies to LINE Login and the Messaging API. |

The config file also has a `scopes` key. These scopes are used when you do not pass any. The default is `profile`, `openid` and `email`.

The `email` scope needs the email permission on your channel.

If you published the config file before, you do not need to publish it again. Laravel adds the new `messaging` and `webhook` keys by itself. You can also publish the file again with `--force` to see them. One exception: Laravel merges only the top level. A config file published before 2.4 has no `auth_mode`, `channel_id` or `channel_secret` inside `messaging`. See [Stateless channel access tokens](#stateless-channel-access-tokens).

## LINE Login

### Usage

You can use the `LaravelLine` facade, or inject `Arga\LaravelLine\Contracts\LineManager`. Both give you the same methods:

| Method | Returns |
| --- | --- |
| `authorizationUrl(string $state, array $scopes = [], ?string $nonce = null, array $parameters = [])` | `string` |
| `token(string $code)` | `AccessToken` |
| `refreshToken(string $refreshToken)` | `AccessToken` |
| `verifyToken(string $accessToken)` | `TokenInfo` |
| `revokeToken(string $accessToken)` | `void` |
| `verifyIdToken(string $idToken, ?string $nonce = null)` | `IdToken` |
| `profile(string $accessToken)` | `Profile` |

The result classes are in `Arga\LaravelLine\Data`. Their properties are:

- `AccessToken`: `accessToken`, `tokenType`, `expiresIn`, `refreshToken`, `scopes`, `idToken`
- `TokenInfo`: `clientId`, `expiresIn`, `scopes`
- `IdToken`: `issuer`, `userId`, `audience`, `expiresAt`, `issuedAt`, `authTime`, `nonce`, `amr`, `name`, `picture`, `email`
- `Profile`: `userId`, `displayName`, `pictureUrl`, `statusMessage`, `language`. LINE Login does not send `language`, so it is `null` here.

LINE never lists `email` in the `scopes` of a token, even when the user agreed to share the email. Get the email from the ID token.

#### Login flow

Add two routes:

```php
use App\Http\Controllers\LineLoginController;
use Illuminate\Support\Facades\Route;

Route::get('/auth/line', [LineLoginController::class, 'redirect']);
Route::get('/auth/line/callback', [LineLoginController::class, 'callback']);
```

The controller sends the user to LINE, and handles the callback:

```php
<?php

namespace App\Http\Controllers;

use Arga\LaravelLine\Enums\Scope;
use Arga\LaravelLine\Exceptions\LineApiException;
use Arga\LaravelLine\Facades\LaravelLine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LineLoginController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        $state = Str::random(40);
        $nonce = Str::random(40);

        $request->session()->put('line_state', $state);
        $request->session()->put('line_nonce', $nonce);

        return redirect()->away(
            LaravelLine::authorizationUrl($state, [Scope::Profile, Scope::OpenId, Scope::Email], $nonce)
        );
    }

    public function callback(Request $request): RedirectResponse
    {
        // pull() reads the value and removes it, so a state can be used only once.
        $state = (string) $request->session()->pull('line_state');
        $nonce = $request->session()->pull('line_nonce');

        if ($state === '' || ! hash_equals($state, (string) $request->query('state'))) {
            abort(403, 'Invalid state.');
        }

        // The user said no, or LINE found a problem.
        if ($request->has('error')) {
            return redirect('/login')->withErrors(['line' => (string) $request->query('error_description')]);
        }

        try {
            $token = LaravelLine::token((string) $request->query('code'));

            // LINE checks the ID token for you. This is the only way to get the email.
            $claims = LaravelLine::verifyIdToken((string) $token->idToken, $nonce);

            $profile = LaravelLine::profile($token->accessToken);
        } catch (LineApiException $e) {
            report($e);

            return redirect('/login')->withErrors(['line' => 'Login with LINE failed.']);
        }

        // Find or create your user here.
        // $claims->userId and $profile->userId are the same value.
        // $claims->email can be null if the user did not share it.
        // $profile->displayName and $profile->pictureUrl are ready to use.

        return redirect('/dashboard');
    }
}
```

Points to keep in mind:

- The state protects your callback from forged requests. Create it with `Str::random(40)`, keep it in the session, and compare it with `hash_equals()`.
- The nonce protects you from replayed ID tokens. Send it in the URL, and pass it to `verifyIdToken()`.
- `token()` returns an ID token only when the `openid` scope was asked for.
- `authorizationUrl()` throws `InvalidArgumentException` when the state is empty.

#### Facade or dependency injection

The facade:

```php
use Arga\LaravelLine\Facades\LaravelLine;

$profile = LaravelLine::profile($accessToken);
```

Dependency injection:

```php
use Arga\LaravelLine\Contracts\LineManager;

class LineProfileController extends Controller
{
    public function __construct(private readonly LineManager $line) {}

    public function show(string $accessToken)
    {
        return $this->line->profile($accessToken)->toArray();
    }
}
```

#### Refresh a token

The access token is valid for 30 days. The refresh token is valid for 90 days after the access token was issued. Use the refresh token to get a new access token:

```php
$token = LaravelLine::refreshToken($refreshToken);

$token->accessToken;
$token->refreshToken;
```

Save the new refresh token too.

`refreshToken()` and `revokeToken()` send the channel secret when `LINE_CLIENT_SECRET` is set. LINE needs it for channels whose app type is only "Web app", and ignores it for mobile apps.

#### Verify a token from a mobile app

A mobile app can log in with the LINE SDK and send the access token to your API. Do not trust this token yet. It may belong to another channel. Check the channel first:

```php
use Arga\LaravelLine\Exceptions\LineApiException;
use Arga\LaravelLine\Facades\LaravelLine;

try {
    $info = LaravelLine::verifyToken($accessToken);
} catch (LineApiException $e) {
    abort(401, 'Invalid token.');
}

if (! hash_equals((string) config('laravel-line.client_id'), $info->clientId)) {
    abort(401, 'The token belongs to another channel.');
}

$profile = LaravelLine::profile($accessToken);
```

`verifyToken()` throws `LineApiException` when the token is invalid, expired or revoked.

If the app sends an ID token, use `verifyIdToken($idToken)` instead.

#### Revoke a token

Revoke the access token when the user logs out:

```php
LaravelLine::revokeToken($accessToken);
```

#### Extra authorization options

The fourth argument of `authorizationUrl()` passes extra options to LINE, such as `prompt`, `bot_prompt`, `ui_locales`, `max_age` and `disable_auto_login`:

```php
$url = LaravelLine::authorizationUrl(
    state: $state,
    nonce: $nonce,
    parameters: [
        'prompt' => 'consent',
        'bot_prompt' => 'normal',
        'ui_locales' => 'ja-JP',
        'max_age' => 3600,
        'disable_auto_login' => true,
    ],
);
```

Booleans become `'true'` and `'false'`. The other arguments always win: `parameters` cannot change `response_type`, `client_id`, `redirect_uri`, `state` or `scope`, nor a nonce given as the `nonce` argument.

Scopes can be `Arga\LaravelLine\Enums\Scope` cases or plain strings:

```php
LaravelLine::authorizationUrl($state, [Scope::Profile, 'openid']);
```

### Error handling

The package throws these exceptions. The first two implement `Arga\LaravelLine\Exceptions\LineException`:

| Exception | When |
| --- | --- |
| `LineApiException` | LINE answers with an error, or with a body that cannot be read. |
| `InvalidConfigurationException` | A setting that the call needs is empty. It extends `InvalidArgumentException`. |
| `Illuminate\Http\Client\ConnectionException` | The network fails or the request times out. |

`LineApiException` has these public properties:

- `status`: the HTTP status code
- `error`: LINE's error code, for example `invalid_grant`
- `errorDescription`: LINE's explanation
- `response`: the full `Illuminate\Http\Client\Response`

```php
use Arga\LaravelLine\Exceptions\LineApiException;
use Illuminate\Http\Client\ConnectionException;

try {
    $token = LaravelLine::token($code);
} catch (LineApiException $e) {
    logger()->warning('LINE refused the request.', [
        'status' => $e->status,
        'error' => $e->error,
        'description' => $e->errorDescription,
    ]);
} catch (ConnectionException $e) {
    // LINE is not reachable. Try again later.
}
```

### Testing your app

The package uses Laravel's HTTP client, so `Http::fake()` works:

```php
use Illuminate\Support\Facades\Http;

Http::fake([
    'api.line.me/*' => Http::response([
        'userId' => 'U1234567890',
        'displayName' => 'Brown',
    ]),
]);

$profile = LaravelLine::profile('access-token');
```

Or replace the facade:

```php
use Arga\LaravelLine\Data\Profile;
use Arga\LaravelLine\Facades\LaravelLine;

LaravelLine::shouldReceive('profile')
    ->once()
    ->andReturn(new Profile(userId: 'U1234567890', displayName: 'Brown'));
```

## Messaging API

### Setup

The Messaging API needs a Messaging API channel. It is not the same as the LINE Login channel. In the [LINE Developers Console](https://developers.line.biz/console/), open your Messaging API channel, go to the "Messaging API" tab and issue a long-lived channel access token. Put it in your `.env` file:

```dotenv
LINE_CHANNEL_ACCESS_TOKEN=your-channel-access-token
```

The token is read from `laravel-line.messaging.channel_access_token`. The `timeout` setting is used for both clients. If the token is empty, every call throws `InvalidConfigurationException`.

This is the `static` auth mode, and it is the default. You can also let the package issue short-lived tokens for you. Use the `stateless` mode, and put the channel ID and the channel secret in your `.env` file. You do not need `LINE_CHANNEL_ACCESS_TOKEN` then:

```dotenv
LINE_MESSAGING_AUTH_MODE=stateless
LINE_CHANNEL_ID=your-messaging-api-channel-id
LINE_CHANNEL_SECRET=your-messaging-api-channel-secret
```

See [Stateless channel access tokens](#stateless-channel-access-tokens).

You can use the `LineMessaging` facade, or inject `Arga\LaravelLine\Contracts\MessagingManager`. Both give you the same methods:

| Method | Returns |
| --- | --- |
| `reply(string $replyToken, array $messages, bool $notificationDisabled = false)` | `SendResult` |
| `push(string $to, array $messages, ?string $retryKey = null, bool $notificationDisabled = false)` | `SendResult` |
| `multicast(array $to, array $messages, ?string $retryKey = null, bool $notificationDisabled = false)` | `SendResult` |
| `broadcast(array $messages, ?string $retryKey = null, bool $notificationDisabled = false)` | `SendResult` |
| `showLoadingAnimation(string $chatId, int $loadingSeconds = 20)` | `void` |
| `markAsRead(string $markAsReadToken)` | `void` |
| `getQuota()` | `MessageQuota` |
| `getQuotaConsumption()` | `QuotaConsumption` |
| `retryKey()` | `string` |
| `getProfile(string $userId)` | `Profile` |
| `getGroupSummary(string $groupId)` | `GroupSummary` |
| `getGroupMemberProfile(string $groupId, string $userId)` | `Profile` |
| `getRoomMemberProfile(string $roomId, string $userId)` | `Profile` |
| `createRichMenu(array $richMenu)` | `string` (the rich menu ID) |
| `uploadRichMenuImage(string $richMenuId, string $imageContents, string $contentType = 'image/png')` | `void` |
| `getRichMenuList()` | `list<RichMenu>` |
| `getRichMenu(string $richMenuId)` | `RichMenu` |
| `deleteRichMenu(string $richMenuId)` | `void` |
| `setDefaultRichMenu(string $richMenuId)` | `void` |
| `getDefaultRichMenuId()` | `?string` |
| `cancelDefaultRichMenu()` | `void` |
| `linkRichMenuToUser(string $userId, string $richMenuId)` | `void` |
| `unlinkRichMenuFromUser(string $userId)` | `void` |
| `issueStatelessChannelAccessToken(?string $clientId = null, ?string $clientSecret = null)` | `StatelessAccessToken` |

With dependency injection:

```php
use Arga\LaravelLine\Contracts\MessagingManager;
use Arga\LaravelLine\Messages\TextMessage;

class OrderShippedNotifier
{
    public function __construct(private readonly MessagingManager $messaging) {}

    public function notify(string $lineUserId): void
    {
        $this->messaging->push($lineUserId, [TextMessage::make('Your order has shipped.')]);
    }
}
```

### What is not included

There are message classes for text, stickers, images and Flex messages. Videos, audio, locations, template messages and imagemap messages are not included. For these, use a plain LINE message array.

Other Messaging API endpoints are not included. Some examples:

- rich menu aliases, getting the rich menu ID of a user, linking or unlinking many users at once, rich menu batch control, validating a rich menu, and downloading a rich menu image,
- lists and counts of the member IDs of a group or a room, and leaving a group or a room,
- downloading the images and files that users send.

The reply token, the quote token and the mark-as-read token come in the events that LINE sends to your webhook. See [Webhooks](#webhooks).

### Sending messages

Every method that sends messages takes 1 to 5 messages. Each one is a message object from `Arga\LaravelLine\Messages` (`TextMessage`, `StickerMessage`, `ImageMessage` or `FlexMessage`), or a plain LINE message array.

#### Reply

Use `reply()` inside your webhook controller. The reply token comes from the webhook event. It can be used once, and it expires soon, so reply quickly.

```php
use Arga\LaravelLine\Exceptions\LineApiException;
use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\Messages\TextMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LineWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        // Check the X-Line-Signature header first. This package does not do it for you.
        foreach ($request->input('events', []) as $event) {
            if (($event['type'] ?? null) !== 'message' || ($event['message']['type'] ?? null) !== 'text') {
                continue;
            }

            try {
                LineMessaging::reply($event['replyToken'], [
                    new TextMessage('You said: '.$event['message']['text']),
                ]);
            } catch (LineApiException $e) {
                report($e);
            }
        }

        return response()->noContent();
    }
}
```

#### Push

Send messages to a user, a group chat or a multi-person chat. Use the ID that LINE gave you for it:

```php
use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\Messages\TextMessage;

LineMessaging::push('U1234567890abcdef', [
    new TextMessage('Your order has shipped.'),
]);
```

#### Multicast

Send the same messages to up to 500 user IDs. Send more users in several requests:

```php
LineMessaging::multicast(
    ['U1234567890abcdef', 'U0987654321fedcba'],
    [new TextMessage('The shop opens at 10:00 tomorrow.')],
);
```

#### Broadcast

Send messages to every user who added your LINE Official Account as a friend:

```php
LineMessaging::broadcast([new TextMessage('We have a new menu.')]);
```

#### No push notification

Pass `notificationDisabled: true` to send without a push notification. The user still sees the message in the chat.

```php
LineMessaging::push($userId, [new TextMessage('Your report is ready.')], notificationDisabled: true);
```

### Messages

The package has four message classes. They are in `Arga\LaravelLine\Messages`. Build each one with `make()`:

```php
use Arga\LaravelLine\Messages\FlexMessage;
use Arga\LaravelLine\Messages\ImageMessage;
use Arga\LaravelLine\Messages\StickerMessage;
use Arga\LaravelLine\Messages\TextMessage;

TextMessage::make('Hello');
StickerMessage::make('446', '1988');
ImageMessage::make('https://example.com/photo.jpg', 'https://example.com/photo-preview.jpg');
FlexMessage::make('Your order shipped', $bubble);
```

A text message cannot be empty. A sticker message needs a package ID and a sticker ID. [LINE's sticker list](https://developers.line.biz/en/docs/messaging-api/sticker-list/) has the IDs.

An image message takes two HTTPS URLs. The preview URL is optional. If you leave it out, the original image is used as the preview. LINE needs JPEG or PNG. The original can be 10 MB at most, and the preview 1 MB at most.

A Flex message is a layout that you design. Give it an alt text and the contents. The alt text is 1 to 1500 characters. LINE shows it in notifications and where Flex cannot be shown. The contents is a bubble or a carousel, as an array or as a JSON string. You can copy the JSON from LINE's [Flex Message Simulator](https://developers.line.biz/flex-simulator/). Pass only the container, which is the `contents` part. Do not pass a whole `{"type": "flex", ...}` message.

```php
$json = <<<'JSON'
{
  "type": "bubble",
  "body": {
    "type": "box",
    "layout": "vertical",
    "contents": [
      {"type": "text", "text": "Your order has shipped.", "weight": "bold"}
    ]
  }
}
JSON;

FlexMessage::make('Your order has shipped', $json);
```

Wrong values throw `InvalidArgumentException` before any request is sent. Some examples are an empty text, an `http://` image URL and JSON that is not valid.

The old way still works. You can also use the constructors, for example `new TextMessage('Hi', quoteToken: $token)`.

#### Messages do not change

A message never changes. Each method returns a new message. So this does nothing:

```php
$message = TextMessage::make('Hello');
$message->quoteToken($token); // The new message is thrown away.
```

Keep the new message, or chain the calls:

```php
$message = $message->quoteToken($token);

$message = TextMessage::make('Hello')->quoteToken($token)->quickReply($quickReply);
```

#### Other message types

For any other type (video, audio, location, template and so on), pass a plain array in the format of the [LINE message objects](https://developers.line.biz/en/reference/messaging-api/#message-objects). It needs a `type`. You can mix arrays and message objects in one request:

```php
LineMessaging::push($userId, [
    TextMessage::make('Look at this photo.'),
    [
        'type' => 'video',
        'originalContentUrl' => 'https://example.com/clip.mp4',
        'previewImageUrl' => 'https://example.com/clip-preview.jpg',
    ],
]);
```

#### Quote replies

To quote an earlier message, pass its quote token to `TextMessage` or `StickerMessage`. For example, in a `LineMessageReceived` listener (see [Webhooks](#webhooks)):

```php
LineMessaging::reply($event->replyToken, [
    TextMessage::make('Thank you for your question.')->quoteToken($event->quoteToken),
]);
```

`quoteToken()` accepts `null`, so you can pass `$event->quoteToken` as it is. Not every message type has a quote token.

You get a quote token in two ways:

- A message that a user sent: `LineMessageReceived::$quoteToken` (in LINE's webhook JSON, `message.quoteToken`).
- A message that you sent: `SendResult::$sentMessages[...]->quoteToken`. Only `reply()` and `push()` list the sent messages.

```php
$result = LineMessaging::push($userId, [TextMessage::make('Your order has shipped.')]);

LineMessaging::push($userId, [
    TextMessage::make('It will arrive tomorrow.')->quoteToken($result->sentMessages[0]->quoteToken),
]);
```

### Quick replies

Quick reply buttons show at the bottom of the chat, under a message. Every message class has a `quickReply()` method. Build the buttons with `QuickReply`:

```php
use Arga\LaravelLine\Messages\Actions\MessageAction;
use Arga\LaravelLine\Messages\Actions\UriAction;
use Arga\LaravelLine\Messages\QuickReply;
use Arga\LaravelLine\Messages\TextMessage;

$quickReply = QuickReply::make()
    ->addAction(MessageAction::make('Yes'))
    ->addAction(MessageAction::make('No'))
    ->addAction(UriAction::make('Help', 'https://example.com/help'));

LineMessaging::reply($replyToken, [
    TextMessage::make('Do you want to continue?')->quickReply($quickReply),
]);
```

`addAction()` returns a new `QuickReply`, like the message methods. Keep what it returns.

A quick reply has up to 13 buttons. A label is 1 to 20 characters. The second argument of `addAction()` is an optional icon. It is an HTTPS URL of a square PNG, 1 MB at most. A quick reply with no buttons, a 14th button or a long label throws `InvalidArgumentException`.

If a request has several messages, LINE shows the quick reply of the last one. The buttons disappear after the user taps one.

The actions are in `Arga\LaravelLine\Messages\Actions`:

| Action | What it does |
| --- | --- |
| `MessageAction::make('Yes')` | The user sends a text message. The text is the label. For another text, use `make('Yes', 'yes please')`. |
| `UriAction::make('Open', 'https://example.com')` | Opens a URI. It can start with `http`, `https`, `line` or `tel`. |
| `PostbackAction::make('Buy', 'action=buy&itemId=123')` | Sends a postback to your webhook. You get a `LinePostbackEvent`. Add `->displayText('Buy it')` to show a message in the chat. |
| `DatetimePickerAction::make('Pick a date', 'action=book', DatetimePickerAction::DATE)` | The user picks a date, a time or both. The modes are `DATE`, `TIME` and `DATETIME`. The value comes in `LinePostbackEvent::$params`. |

A date picker can have a first, a smallest and a biggest value. Use `initial()`, `min()` and `max()`. Each takes a string in LINE's format or a `DateTimeInterface`:

```php
use Arga\LaravelLine\Messages\Actions\DatetimePickerAction;

DatetimePickerAction::make('Pick a date', 'action=book', DatetimePickerAction::DATE)
    ->min(now())
    ->max(now()->addMonth());
```

LINE has no time zones here. Give the values in the time zone you mean.

For the other quick reply actions (`camera`, `cameraRoll` and `location`), pass a plain array:

```php
$quickReply->addAction(['type' => 'camera', 'label' => 'Camera']);
```

### Profiles

`getProfile()` gets the profile of a user. It works for users who added your LINE Official Account as a friend, or who sent it a message, unless they blocked it. Use the user ID from a webhook event:

```php
use Arga\LaravelLine\Facades\LineMessaging;

$profile = LineMessaging::getProfile('U1234567890abcdef');

$profile->userId;
$profile->displayName;
$profile->pictureUrl;    // can be null
$profile->statusMessage; // can be null
$profile->language;      // for example "en". Can be null.
```

`Profile` is the same class that LINE Login's `profile()` returns. `language` is set only by `getProfile()`.

In a webhook listener, use the user ID of the event's source:

```php
namespace App\Listeners;

use Arga\LaravelLine\Events\LineFollowEvent;
use Arga\LaravelLine\Facades\LineMessaging;

class SaveLineFriend
{
    public function handle(LineFollowEvent $event): void
    {
        if ($event->source->userId === null) {
            return;
        }

        $profile = LineMessaging::getProfile($event->source->userId);

        // Save $profile->displayName and $profile->pictureUrl.
    }
}
```

LINE answers 404 when the user is not a friend, blocked your account, did not agree to share the profile, or the ID does not exist. The package throws `LineApiException` with status 404:

```php
use Arga\LaravelLine\Exceptions\LineApiException;

try {
    $profile = LineMessaging::getProfile($userId);
} catch (LineApiException $e) {
    if ($e->status === 404) {
        // No profile for this user.
        return;
    }

    throw $e;
}
```

For a group, get its name and icon with `getGroupSummary()`:

```php
$group = LineMessaging::getGroupSummary($groupId);

$group->groupId;
$group->groupName;
$group->pictureUrl; // can be null
```

To get the profile of a member of a group or a multi-person chat, use `getGroupMemberProfile()` or `getRoomMemberProfile()`. They return a `Profile` too, but without `statusMessage` and `language`:

```php
$member = LineMessaging::getGroupMemberProfile($groupId, $userId);

$member = LineMessaging::getRoomMemberProfile($roomId, $userId);
```

An empty ID throws `InvalidArgumentException`. IDs are URL-encoded for you.

### Rich menus

A rich menu is a menu of tap areas that shows at the bottom of a chat. You create it, upload its image, and then show it to everyone or to one user.

```php
use Arga\LaravelLine\Facades\LineMessaging;

// 1. Create the rich menu. You get its ID.
$richMenuId = LineMessaging::createRichMenu([
    'size' => ['width' => 2500, 'height' => 843],
    'selected' => true,
    'name' => 'Main menu',
    'chatBarText' => 'Menu',
    'areas' => [
        [
            'bounds' => ['x' => 0, 'y' => 0, 'width' => 1250, 'height' => 843],
            'action' => ['type' => 'message', 'label' => 'Menu', 'text' => 'menu'],
        ],
        [
            'bounds' => ['x' => 1250, 'y' => 0, 'width' => 1250, 'height' => 843],
            'action' => ['type' => 'uri', 'label' => 'Website', 'uri' => 'https://example.com'],
        ],
    ],
]);

// 2. Upload the image. A rich menu needs one before you can use it.
LineMessaging::uploadRichMenuImage(
    $richMenuId,
    file_get_contents(resource_path('line/main-menu.png')),
    'image/png',
);

// 3. Show it to every user who has no rich menu of their own.
LineMessaging::setDefaultRichMenu($richMenuId);
```

The array is LINE's [rich menu object](https://developers.line.biz/en/reference/messaging-api/#rich-menu-object). The package does not check it. LINE does. If LINE refuses it, you get a `LineApiException` with status 400 and `details`. These are LINE's main limits:

- `name` is up to 300 characters, and `chatBarText` is up to 14.
- `areas` has up to 20 areas. Each has `bounds` (`x`, `y`, `width`, `height`) and an `action`.

You can read the image from a disk with `Storage` too:

```php
use Illuminate\Support\Facades\Storage;

LineMessaging::uploadRichMenuImage($richMenuId, Storage::get('line/main-menu.jpg'), 'image/jpeg');
```

LINE's image rules:

- JPEG or PNG. Only `image/png` and `image/jpeg` are accepted. Any other type throws `InvalidArgumentException`.
- 800 to 2500 pixels wide, and at least 250 pixels high.
- The width divided by the height is at least 1.45.
- 1 MB at most.

A rich menu takes one image, and you cannot replace it. To change the image, create a new rich menu, and delete the old one. The upload goes to `https://api-data.line.me`.

A rich menu needs an image before it can be the default or be linked to a user.

#### Show a rich menu to one user

A rich menu that you link to a user wins over the default one:

```php
LineMessaging::linkRichMenuToUser($userId, $richMenuId);

LineMessaging::unlinkRichMenuFromUser($userId);
```

After `unlinkRichMenuFromUser()`, the user sees the default rich menu, if there is one.

#### List, get and delete

```php
foreach (LineMessaging::getRichMenuList() as $richMenu) {
    $richMenu->richMenuId;
    $richMenu->name;
}

$richMenu = LineMessaging::getRichMenu($richMenuId);

LineMessaging::deleteRichMenu($richMenuId);
```

The list has only the rich menus that were created with the Messaging API. A `RichMenu` has `richMenuId`, `width`, `height`, `selected`, `name`, `chatBarText` and `areas`. `areas` is a list of arrays, as LINE sends them. `toArray()` gives LINE's own shape, with `size` as a nested array.

A missing rich menu is a `LineApiException` with status 404.

#### The default rich menu

```php
$id = LineMessaging::getDefaultRichMenuId(); // null when no default is set

if ($id === null) {
    // No default rich menu.
}

LineMessaging::cancelDefaultRichMenu();
```

If another channel set the default, for example LINE Official Account Manager, LINE answers 403 and `getDefaultRichMenuId()` throws `LineApiException`.

### Stateless channel access tokens

A stateless channel access token is a token that LINE makes from your channel ID and channel secret. It is valid for 15 minutes. LINE does not limit how many you issue, and you cannot revoke one. You do not need to keep a long-lived token in your `.env` file.

To use them for every Messaging API call, turn on the `stateless` auth mode:

```dotenv
LINE_MESSAGING_AUTH_MODE=stateless
LINE_CHANNEL_ID=your-messaging-api-channel-id
LINE_CHANNEL_SECRET=your-messaging-api-channel-secret
```

`LINE_CHANNEL_ACCESS_TOKEN` is not needed in this mode. If `messaging.channel_secret` is empty, `webhook.channel_secret` is used. An unknown `auth_mode` throws `InvalidConfigurationException`.

If you published the config file before 2.4, add the three keys to its `messaging` array:

```php
'messaging' => [
    'channel_access_token' => env('LINE_CHANNEL_ACCESS_TOKEN'),
    'auth_mode' => env('LINE_MESSAGING_AUTH_MODE', 'static'),
    'channel_id' => env('LINE_CHANNEL_ID'),
    'channel_secret' => env('LINE_CHANNEL_SECRET'),
],
```

Without `auth_mode`, the client stays in the `static` mode.

How it works:

- The client issues a token when it needs one. It keeps the token in your app's default cache store, under the key `laravel-line:stateless-token:{channel ID}`.
- The token is kept for 60 seconds less than its lifetime, so about 14 minutes.
- When LINE answers 401, the cached token is dropped. The next call issues a new one. The call that failed still throws.
- The token is stored as plain text in the cache. Use a cache store that only your app can read.

You can also issue a token yourself. It uses the `messaging.channel_id` and `messaging.channel_secret` settings, unless you pass your own:

```php
use Arga\LaravelLine\Facades\LineMessaging;

$token = LineMessaging::issueStatelessChannelAccessToken();

$token->accessToken;
$token->expiresIn; // seconds
$token->tokenType; // "Bearer"

$token = LineMessaging::issueStatelessChannelAccessToken('channel-id', 'channel-secret');
```

Each call issues a new token. It is not cached. A wrong channel ID or secret is a `LineApiException` with status 400. When you pass no ID or secret and the setting is empty, it throws `InvalidConfigurationException`. An empty ID or secret that you pass throws `InvalidArgumentException`.

### Retry keys

A request can time out after LINE has already accepted it. If you send it again, the user may get the message twice. A retry key prevents this. It is a UUID that you send with `push()`, `multicast()` or `broadcast()`. LINE keeps a retry key for 24 hours.

If LINE has already accepted the key, the call still succeeds. `SendResult::wasAlreadyAccepted()` is `true`, `acceptedRequestId` is the ID of the earlier request, and nothing is sent again.

Make a key with `LineMessaging::retryKey()`. Store it, and pass it on every attempt. In a queued job, make it in the constructor, so every attempt of the job uses the same key:

```php
<?php

namespace App\Jobs;

use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\Messages\TextMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendLineOrderNotice implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    private readonly string $retryKey;

    public function __construct(private readonly string $lineUserId, private readonly string $text)
    {
        // Made once. The same value is used for every attempt of this job.
        $this->retryKey = LineMessaging::retryKey();
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(): void
    {
        $result = LineMessaging::push(
            $this->lineUserId,
            [new TextMessage($this->text)],
            retryKey: $this->retryKey,
        );

        if ($result->wasAlreadyAccepted()) {
            logger()->info('LINE had already accepted this message.', ['accepted' => $result->acceptedRequestId]);
        }
    }
}
```

A key that is not a UUID throws `InvalidArgumentException` before any request is sent. `reply()` has no retry key.

### Loading animation

`showLoadingAnimation()` shows a loading animation in a one-on-one chat. Group chats and multi-person chats are not supported. The time must be 5 to 60 seconds, in steps of 5. The default is 20. The animation disappears when your next message arrives. Call it before slow work, for example an AI answer, and then reply:

```php
LineMessaging::showLoadingAnimation($event['source']['userId'], 30);

$answer = $assistant->answer($event['message']['text']); // slow

LineMessaging::reply($event['replyToken'], [new TextMessage($answer)]);
```

### Mark as read

`markAsRead()` marks the messages in the chat as read, up to the message that the token belongs to. Use the `markAsReadToken` from a message webhook event:

```php
LineMessaging::markAsRead($event['message']['markAsReadToken']);
```

### Quota

```php
use Arga\LaravelLine\Enums\QuotaType;

$quota = LineMessaging::getQuota();

$quota->type;        // QuotaType::None or QuotaType::Limited
$quota->value;       // the monthly limit, only when the type is Limited
$quota->isLimited(); // true when the type is Limited

$used = LineMessaging::getQuotaConsumption()->totalUsage; // messages sent this month

if ($quota->isLimited() && $used >= $quota->value) {
    // The limit is reached for this month.
}
```

### Results

`reply()`, `push()`, `multicast()` and `broadcast()` return a `SendResult`:

- `sentMessages`: a list of `SentMessage` objects, each with `id` and `quoteToken`. Only `reply()` and `push()` fill the list. For `multicast()` and `broadcast()` it is empty.
- `requestId`: LINE's ID for the request (the `x-line-request-id` header). Log it. LINE support asks for it.
- `acceptedRequestId`: set when LINE had already accepted the retry key. See [Retry keys](#retry-keys).
- `wasAlreadyAccepted()`: `true` when `acceptedRequestId` is set.
- `toArray()`: the same data as an array.

`MessageQuota` has `type`, `value` and `isLimited()`. `QuotaConsumption` has `totalUsage`. The result classes have `toArray()` too.

### Messaging errors

Wrong input throws `InvalidArgumentException` before any request is sent. This happens for:

- no messages, or more than 5,
- more than 500 multicast recipients, or none,
- a retry key that is not a UUID,
- loading seconds outside 5 to 60, or not a multiple of 5,
- an empty reply token, mark-as-read token, user ID, group ID, room ID, rich menu ID or chat ID,
- an empty rich menu, an empty image, or an image type that is not `image/png` or `image/jpeg`.

An empty channel access token throws `InvalidConfigurationException`. So does an empty channel ID or channel secret in the `stateless` mode.

When LINE answers with an error, the package throws `LineApiException`. See [Error handling](#error-handling). For the Messaging API, it has one more property, `details`: a list of `['message' => ..., 'property' => ...]`, one for each problem that LINE found. LINE's `message` is in `errorDescription`. The message of the exception lists the details. When you send too many requests, LINE answers with status 429.

```php
use Arga\LaravelLine\Exceptions\LineApiException;

try {
    LineMessaging::push($userId, [new TextMessage('Hello')]);
} catch (LineApiException $e) {
    if ($e->status === 429) {
        // Too many requests. Try again later.
    }

    logger()->warning('LINE refused the message.', [
        'status' => $e->status,
        'description' => $e->errorDescription,
        'details' => $e->details,
        'request_id' => $e->response?->header('x-line-request-id'),
    ]);
}
```

### Testing the Messaging API

`Http::fake()` works here too:

```php
use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\Messages\TextMessage;
use Illuminate\Support\Facades\Http;

Http::fake([
    'api.line.me/v2/bot/*' => Http::response(['sentMessages' => [['id' => '1234567890', 'quoteToken' => 'token']]]),
]);

$result = LineMessaging::push('U1234567890', [TextMessage::make('Hello')]);
```

Or replace the facade:

```php
use Arga\LaravelLine\Data\SendResult;
use Arga\LaravelLine\Facades\LineMessaging;

LineMessaging::shouldReceive('push')
    ->once()
    ->andReturn(new SendResult(requestId: 'request-id'));
```

In the `stateless` auth mode, the client first asks LINE for a token. Fake that request too, or `Http::fake()` will not match it:

```php
Http::fake([
    'api.line.me/oauth2/v3/token' => Http::response([
        'access_token' => 'stateless-token',
        'expires_in' => 900,
        'token_type' => 'Bearer',
    ]),
    'api.line.me/v2/bot/*' => Http::response(['sentMessages' => []]),
]);
```

## Webhooks

When something happens in a chat, LINE sends an HTTP POST to your webhook URL. This is how you get messages from users, new friends, postbacks and more.

The package gives you a route that does three things:

- A middleware checks the `X-Line-Signature` header. It is the Base64 HMAC-SHA256 of the raw request body, made with the channel secret of your Messaging API channel. The middleware compares it with `hash_equals()`.
- A controller turns each LINE event into Laravel events.
- LINE always gets a `200` answer.

You write listeners for the events.

### Setup

Webhooks use the same Messaging API channel as the Messaging API. It is not the LINE Login channel.

1. In the [LINE Developers Console](https://developers.line.biz/console/), open your Messaging API channel and go to the "Basic settings" tab. Copy the "Channel secret".
2. Put it in your `.env` file:

```dotenv
LINE_CHANNEL_SECRET=your-messaging-api-channel-secret
```

3. Add the route (see [Routes](#routes)).
4. Go to the "Messaging API" tab. Set the "Webhook URL", for example `https://example.com/api/line/webhook`, and turn on "Use webhook".
5. Press "Verify". LINE sends an empty list of events. Your app must answer `200`.

The secret is read from `laravel-line.webhook.channel_secret`. If you published the config file before version 2.2, you do not need to publish it again. `webhook` is a new top-level key, so Laravel adds the default by itself.

### Routes

Put the route in `routes/api.php`. There is no CSRF check there. If your app has no `routes/api.php` (Laravel 11 and later), run `php artisan install:api` to create it.

```php
use Illuminate\Support\Facades\Route;

Route::lineWebhook('line/webhook');
```

This is a `POST /api/line/webhook` route. The macro returns the route, so you can chain on it:

```php
Route::lineWebhook('line/webhook')->name('line.webhook');
```

You can also use the controller yourself. It is the same route:

```php
use Arga\LaravelLine\Http\Controllers\LineWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('line/webhook', LineWebhookController::class);
```

Both are safe. The controller adds the signature middleware itself, so a route to it is always checked.

If you put the route in `routes/web.php`, leave its URI out of the CSRF check in `bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->validateCsrfTokens(except: ['line/webhook']);
})
```

#### Your own controller

If you want to handle the request yourself, use the `line.signature` middleware and call `WebhookHandler`:

```php
use Illuminate\Support\Facades\Route;

Route::post('line/webhook', MyWebhookController::class)->middleware('line.signature');
```

```php
use Arga\LaravelLine\Webhook\WebhookHandler;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MyWebhookController
{
    public function __invoke(Request $request, WebhookHandler $handler): Response
    {
        $payload = json_decode($request->getContent(), true);

        $handler->handle(is_array($payload) ? $payload : []);

        return new Response(status: 200);
    }
}
```

`WebhookHandler::handle()` takes the decoded body. It fires the events. It never throws. You can also call it from a queued job.

### Events

The events are in `Arga\LaravelLine\Events`. For each LINE event, `LineWebhookReceived` fires first. Then the typed event fires, if the type has one.

| Event | When | Own properties |
| --- | --- | --- |
| `LineWebhookReceived` | Every event, of any type. It is the only event for types such as `unsend`, `memberJoined` and `beacon`. | `type`, `source` (can be `null`), `replyToken` |
| `LineMessageReceived` | A user sent a message. | `source`, `replyToken`, `messageId`, `messageType`, `text`, `quoteToken`, `markAsReadToken`, `message` |
| `LineFollowEvent` | A user added the bot as a friend, or unblocked it. | `source`, `replyToken`, `isUnblocked` |
| `LineUnfollowEvent` | A user blocked the bot. There is no reply token. | `source` |
| `LinePostbackEvent` | A user tapped a postback action, such as a button or a date picker. | `source`, `replyToken`, `data`, `params` |
| `LineJoinEvent` | The bot joined a group or a multi-person chat. | `source`, `replyToken` |
| `LineLeaveEvent` | The bot left a group or a multi-person chat. There is no reply token. | `source` |

Every event also has these properties:

| Property | Description |
| --- | --- |
| `timestamp` | When the event happened, in milliseconds. |
| `mode` | `active`, or `standby` when another module handles the chat. |
| `webhookEventId` | LINE's unique ID for the event. It stays the same when LINE sends the event again. |
| `isRedelivery` | `true` when LINE sent this event before. |
| `destination` | The user ID of the bot that got the webhook. |
| `payload` | The event as LINE sent it, as an array. |

For a message, `messageType` is `text`, `image`, `video`, `audio`, `file`, `location` or `sticker`. `text` is only set for text messages. `message` is the raw message array. Use it for fields such as `stickerId` or `fileName`.

For a postback, `data` is a string such as `action=buy&itemId=123`. `params` has the `date`, `time` or `datetime` of a date picker, or `newRichMenuAliasId` and `status` of a rich menu switch.

#### Source

`source` is a `Arga\LaravelLine\Data\Source`. It tells you where the event came from:

| Member | Description |
| --- | --- |
| `type` | `user`, `group` or `room`. |
| `userId`, `groupId`, `roomId` | The IDs. Missing ones are `null`. |
| `id()` | The group ID, the room ID or the user ID, in that order. This is the ID to push to. |
| `isUser()`, `isGroup()`, `isRoom()` | Check the type. |

In a group or a room, LINE sends `userId` only for message events, and only for users who agreed to share their profile.

### Listeners

Laravel finds listeners in `app/Listeners` by the type of the `handle()` argument (event discovery). You can also register a listener yourself, for example in `AppServiceProvider::boot()`:

```php
use App\Listeners\ReplyToLineMessage;
use Arga\LaravelLine\Events\LineMessageReceived;
use Illuminate\Support\Facades\Event;

Event::listen(LineMessageReceived::class, ReplyToLineMessage::class);
```

#### Reply to a message

This listener quotes the text it got. It is queued, so LINE gets its answer fast.

```php
namespace App\Listeners;

use Arga\LaravelLine\Events\LineMessageReceived;
use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\Messages\TextMessage;
use Illuminate\Contracts\Queue\ShouldQueue;

class ReplyToLineMessage implements ShouldQueue
{
    public function handle(LineMessageReceived $event): void
    {
        // There is no reply token in standby mode.
        if ($event->replyToken === null || $event->messageType !== 'text') {
            return;
        }

        if ($event->markAsReadToken !== null) {
            LineMessaging::markAsRead($event->markAsReadToken);
        }

        LineMessaging::reply($event->replyToken, [
            new TextMessage('You said: '.$event->text, quoteToken: $event->quoteToken),
        ]);
    }
}
```

#### Welcome a new friend

```php
namespace App\Listeners;

use Arga\LaravelLine\Events\LineFollowEvent;
use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\Messages\TextMessage;
use Illuminate\Contracts\Queue\ShouldQueue;

class WelcomeLineFriend implements ShouldQueue
{
    public function handle(LineFollowEvent $event): void
    {
        if ($event->replyToken === null) {
            return;
        }

        LineMessaging::reply($event->replyToken, [
            new TextMessage($event->isUnblocked ? 'Welcome back!' : 'Thanks for adding us!'),
        ]);
    }
}
```

#### Handle a postback

```php
namespace App\Listeners;

use Arga\LaravelLine\Events\LinePostbackEvent;

class HandleLinePostback
{
    public function handle(LinePostbackEvent $event): void
    {
        parse_str($event->data, $data); // ['action' => 'buy', 'itemId' => '123']

        $datetime = $event->params['datetime'] ?? null; // From a date picker.

        // ...
    }
}
```

#### Skip duplicates

LINE can send the same event twice. A redelivered event has the same `webhookEventId`, and `isRedelivery` is `true`. Check the ID at the start of the listener that does the work:

```php
use Illuminate\Support\Facades\Cache;

public function handle(LineMessageReceived $event): void
{
    $key = 'line-reply:'.$event->webhookEventId;

    // add() returns false when the key is already there: this event was handled before.
    if (! Cache::add($key, true, now()->addDay())) {
        return;
    }

    try {
        // ... do the work.
    } catch (Throwable $e) {
        Cache::forget($key); // So that a retry of this listener runs again.

        throw $e;
    }
}
```

If two listeners act on the same event, give each its own key prefix. Otherwise the second one sees the first one's key and skips the event.

### Answering fast

LINE wants a quick `200`. Put slow work in queued listeners (`implements ShouldQueue`).

A reply token expires about one minute after the event. LINE says not to rely on the exact time. Keep a queue worker running. Or send with `LineMessaging::push($event->source->id(), [...])`, which needs no reply token.

In standby mode, `replyToken` is `null`, and your bot should not send messages.

Some more points:

- LINE always gets `200`. If a listener throws, the error goes to your exception handler and is logged. The other events still run. LINE's optional "webhook redelivery" does not send those events again. Queued listeners retry on their own.
- Events can arrive out of order. Use `timestamp` if the order matters.

### Webhook errors

| Status | When |
| --- | --- |
| `400` | The `X-Line-Signature` header is missing. |
| `401` | The signature does not match the body. |
| `500` | `LINE_CHANNEL_SECRET` is not set. Every webhook is refused until you set it. |

The `400` and `401` answers are an `InvalidSignatureException`. It is an HTTP exception, so Laravel does not log it. The `500` is an `InvalidConfigurationException`, which Laravel logs. Both implement `LineException`.

### Testing webhooks

The signature is made from the exact body string. Sign the same string that you send. Do not decode and encode it again.

```php
use Arga\LaravelLine\Events\LineMessageReceived;
use Arga\LaravelLine\Webhook\SignatureValidator;
use Illuminate\Support\Facades\Event;

Event::fake([LineMessageReceived::class]);

$body = json_encode([
    'destination' => 'U1234567890',
    'events' => [[
        'type' => 'message',
        'mode' => 'active',
        'timestamp' => 1700000000000,
        'webhookEventId' => '01H000000000000000000000',
        'deliveryContext' => ['isRedelivery' => false],
        'source' => ['type' => 'user', 'userId' => 'U123'],
        'replyToken' => 'reply-token',
        'message' => ['id' => '1', 'type' => 'text', 'text' => 'Hello'],
    ]],
], JSON_THROW_ON_ERROR);

$signature = app(SignatureValidator::class)->sign($body);

$this->call('POST', '/api/line/webhook', server: [
    'CONTENT_TYPE' => 'application/json',
    'HTTP_X_LINE_SIGNATURE' => $signature,
], content: $body)->assertOk();

Event::assertDispatched(LineMessageReceived::class, fn ($event) => $event->text === 'Hello');
```

Set `laravel-line.webhook.channel_secret` in your test, or `LINE_CHANNEL_SECRET` in `phpunit.xml`.

To test a listener, build the event and call the listener:

```php
use App\Listeners\ReplyToLineMessage;
use Arga\LaravelLine\Data\Source;
use Arga\LaravelLine\Events\LineMessageReceived;
use Arga\LaravelLine\Facades\LineMessaging;

LineMessaging::shouldReceive('reply')->once();

(new ReplyToLineMessage)->handle(new LineMessageReceived(
    source: new Source('user', 'U123'),
    replyToken: 'reply-token',
    text: 'Hello',
));
```

`Http::fake()` works too, as shown in [Testing the Messaging API](#testing-the-messaging-api).

## Notifications

You can send a Laravel notification as a LINE message. The package has a `line` notification channel for this. It uses the Messaging API. LINE Notify ended in March 2025, so this is the way to notify LINE users now.

### Setup

You need a Messaging API channel and `LINE_CHANNEL_ACCESS_TOKEN`. See [Setup](#setup) of the Messaging API. The user must have added your bot as a friend.

User IDs belong to a provider. A user ID from LINE Login (`Profile::$userId`) works only if the LINE Login channel and the Messaging API channel are under the same provider. Group IDs and room IDs work too.

### A notification

Add `'line'` to `via()` and write a `toLine()` method. You can also use `LineChannel::class` in `via()`.

```php
namespace App\Notifications;

use App\Models\Order;
use Arga\LaravelLine\Messages\Actions\UriAction;
use Arga\LaravelLine\Messages\QuickReply;
use Arga\LaravelLine\Messages\TextMessage;
use Arga\LaravelLine\Notifications\LineNotificationMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class OrderShipped extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(private readonly Order $order) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['line'];
    }

    public function toLine(object $notifiable): LineNotificationMessage
    {
        $quickReply = QuickReply::make()
            ->addAction(UriAction::make('Track order', $this->order->trackingUrl()));

        return LineNotificationMessage::make(
            TextMessage::make("Your order #{$this->order->id} has shipped.")->quickReply($quickReply),
        )->retryKey();
    }
}
```

You can return a Flex message in the same way:

```php
use Arga\LaravelLine\Messages\FlexMessage;

public function toLine(object $notifiable): LineNotificationMessage
{
    return LineNotificationMessage::make(
        FlexMessage::make("Order #{$this->order->id} shipped", $this->bubble()),
    )->retryKey();
}
```

Send it as usual:

```php
$user->notify(new OrderShipped($order));
```

### Routing

The channel needs to know who gets the message. Add a `routeNotificationForLine()` method to your notifiable model. It is the same idea as Laravel's other channels.

Return a user ID, a group ID or a room ID, and the message is sent with `push()`:

```php
class User extends Authenticatable
{
    use Notifiable;

    public function routeNotificationForLine(Notification $notification): ?string
    {
        return $this->line_user_id; // null for users without LINE: nothing is sent to them.
    }
}
```

Return an array of user IDs, and the message is sent with `multicast()`. That is up to 500 IDs. Blank values and repeated values are dropped:

```php
public function routeNotificationForLine(Notification $notification): array
{
    return $this->lineUserIds();
}
```

To send to an ID without a model, use an on-demand notification:

```php
use Illuminate\Support\Facades\Notification;

Notification::route('line', 'U1234567890abcdef')->notify(new OrderShipped($order));
```

If there is no recipient (`null` or empty), nothing is sent and there is no error. The mail channel works the same way.

### What toLine() can return

| Return value | What is sent |
| --- | --- |
| A message object, such as `TextMessage` | That message. |
| A list of messages | Those messages. A list can mix objects and arrays. |
| A plain LINE message array | That message. |
| A string | A text message. |
| A `LineNotificationMessage` | Its messages, with its options. |
| `null` | Nothing. |

### Options

`LineNotificationMessage::make()` takes the messages. You can also add one with `message()`. Unlike the message classes, this object changes when you call a method, like Laravel's `MailMessage`. Each method changes it and returns it.

```php
LineNotificationMessage::make(TextMessage::make('Your order has shipped.'))
    ->to('U1234567890abcdef')
    ->notificationDisabled()
    ->retryKey();
```

| Method | What it does |
| --- | --- |
| `to($idOrIds)` | Sends to this recipient. It replaces the route of the notifiable. Give one ID (push) or an array of user IDs (multicast). |
| `notificationDisabled()` | Sends without a push sound on the user's phone. |
| `retryKey()` | Sends a retry key, so a retry does not send the message twice. Without an argument it uses the ID of the notification. `retryKey($uuid)` uses your own key. |

Laravel gives each notification a UUID. A queued notification (one that implements `ShouldQueue`) keeps its ID when it is retried. So a retry after a timeout does not send the message again. LINE keeps a retry key for 24 hours. See [Retry keys](#retry-keys).

A notification can have 1 to 5 messages. These messages count against your monthly quota. You can check it with `LineMessaging::getQuota()`.

### Errors and retries

When LINE refuses a request, the channel throws `LineApiException`. The channel does not catch it. So a queued notification is retried by the queue. Use `$tries` and `backoff()` on the notification as usual.

Wrong messages throw `InvalidArgumentException`. A notification without a `toLine()` method throws `LogicException`.

The channel returns the `SendResult`. Laravel gives it to the `NotificationSent` event as `$event->response`. You can use it to log the request ID:

```php
use Arga\LaravelLine\Data\SendResult;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;

Event::listen(function (NotificationSent $event) {
    if ($event->response instanceof SendResult) {
        logger()->info('LINE message sent', ['request_id' => $event->response->requestId]);
    }
});
```

### Testing notifications

Use `Notification::fake()` to check that the notification was sent on the `line` channel:

```php
use App\Notifications\OrderShipped;
use Illuminate\Support\Facades\Notification;

Notification::fake();

$user->notify(new OrderShipped($order));

Notification::assertSentTo(
    $user,
    OrderShipped::class,
    fn ($notification, $channels) => in_array('line', $channels),
);
```

To check the messages, call `toLine()` in the test:

```php
$message = (new OrderShipped($order))->toLine($user);
```

To check the request that goes to LINE, use `Http::fake()`, as shown in [Testing the Messaging API](#testing-the-messaging-api).

## Upgrading from 1.x

Version 2 needs PHP 8.3+ and Laravel 12+.

Methods:

| 1.x | 2.x |
| --- | --- |
| `authorize()` | `authorizationUrl($state, ...)` |
| `token($code)` | `token($code)` |
| `refresh_token($t)` | `refreshToken($t)` |
| `verify_token($t)` | `verifyToken($t)` |
| `profile($t)` | `profile($t)` |
| `logout($t)` | `revokeToken($t)` |
| (new) | `verifyIdToken()` |

Other changes:

- Results are objects now. Call `->toArray()` to get LINE's own keys, like the arrays in 1.x.
- Errors are `LineApiException` instead of Guzzle exceptions.
- Config keys and env names are the same. The defaults are now `null` instead of placeholder text.
- There is a new publish tag, `laravel-line-config`. The old `--provider=` command still works.
- The `HttpClient` class is gone. `LineService` keeps the `AUTHORIZE_URL` constant; the other URL constants are gone.
- Your app now creates and checks the state. In 1.x the package made a state, but you could not check it.
- The channel secret is no longer sent in GET query strings.

## Testing

```bash
composer test
composer analyse
composer format
```

`composer analyse` runs PHPStan with Larastan at the max level. `composer format` fixes the code style with Pint.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md).

## License

The MIT License (MIT). See [LICENSE](LICENSE).
