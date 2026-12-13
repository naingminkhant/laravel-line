# Laravel LINE

A LINE Login v2.1 (OAuth 2.1 and OpenID Connect) and LINE Messaging API client for Laravel. It also receives LINE webhooks.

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
- send text, stickers and any other LINE message type,
- retry a send safely, so a user never gets the same message twice,
- show a loading animation and mark messages as read,
- check your monthly message quota.

With webhooks you can:

- check the signature of each request from LINE,
- get Laravel events for messages, new friends, blocks, postbacks and group joins and leaves,
- listen to every other event type with one catch-all event.

See [Webhooks](#webhooks).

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
| `LINE_CHANNEL_SECRET` | The channel secret of your Messaging API channel. Find it on the channel's "Basic settings" tab. Only needed for webhooks. It is not the same as `LINE_CLIENT_SECRET`. Keep it out of version control. See [Webhooks](#webhooks). |
| `LINE_TIMEOUT` | Optional. How many seconds to wait for LINE. The default is 10. It applies to LINE Login and the Messaging API. |

The config file also has a `scopes` key. These scopes are used when you do not pass any. The default is `profile`, `openid` and `email`.

The `email` scope needs the email permission on your channel.

If you published the config file before, you do not need to publish it again. Laravel adds the new `messaging` and `webhook` keys by itself. You can also publish the file again with `--force` to see them.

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
- `Profile`: `userId`, `displayName`, `pictureUrl`, `statusMessage`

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

With dependency injection:

```php
use Arga\LaravelLine\Contracts\MessagingManager;
use Arga\LaravelLine\Messages\TextMessage;

class OrderShippedNotifier
{
    public function __construct(private readonly MessagingManager $messaging) {}

    public function notify(string $lineUserId): void
    {
        $this->messaging->push($lineUserId, [new TextMessage('Your order has shipped.')]);
    }
}
```

### What is not included

There are message classes only for text and stickers. For images, videos, Flex messages and the other types, use a plain LINE message array.

Other Messaging API endpoints are not included, such as user profiles, rich menus, or downloading the images and files that users send.

The reply token, the quote token and the mark-as-read token come in the events that LINE sends to your webhook. See [Webhooks](#webhooks).

### Sending messages

Every method that sends messages takes 1 to 5 messages. Each one is a `TextMessage` or a `StickerMessage` (in `Arga\LaravelLine\Messages`), or a plain LINE message array.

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

`TextMessage` and `StickerMessage` are the message classes that the package has:

```php
use Arga\LaravelLine\Messages\StickerMessage;
use Arga\LaravelLine\Messages\TextMessage;

new TextMessage('Hello');
new StickerMessage(packageId: '446', stickerId: '1988');
```

`TextMessage` throws `InvalidArgumentException` for an empty text. `StickerMessage` throws it for an empty package ID or sticker ID. [LINE's sticker list](https://developers.line.biz/en/docs/messaging-api/sticker-list/) has the IDs.

For any other type (image, flex, template and so on), pass a plain array in the format of the [LINE message objects](https://developers.line.biz/en/reference/messaging-api/#message-objects). It needs a `type`:

```php
LineMessaging::push($userId, [
    new TextMessage('Look at this photo.'),
    [
        'type' => 'image',
        'originalContentUrl' => 'https://example.com/photo.jpg',
        'previewImageUrl' => 'https://example.com/photo-preview.jpg',
    ],
]);
```

#### Quote replies

To quote an earlier message, pass its quote token to `TextMessage` or `StickerMessage`:

```php
LineMessaging::reply($event['replyToken'], [
    new TextMessage('Thank you for your question.', quoteToken: $event['message']['quoteToken']),
]);
```

You get a quote token in two ways:

- A message that a user sent: the webhook event has it in `message.quoteToken`.
- A message that you sent: `SendResult::$sentMessages[...]->quoteToken`. Only `reply()` and `push()` list the sent messages.

```php
$result = LineMessaging::push($userId, [new TextMessage('Your order has shipped.')]);

LineMessaging::push($userId, [
    new TextMessage('It will arrive tomorrow.', quoteToken: $result->sentMessages[0]->quoteToken),
]);
```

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
- an empty reply token, mark-as-read token, user ID or chat ID.

An empty channel access token throws `InvalidConfigurationException`.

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

$result = LineMessaging::push('U1234567890', [new TextMessage('Hello')]);
```

Or replace the facade:

```php
use Arga\LaravelLine\Data\SendResult;
use Arga\LaravelLine\Facades\LineMessaging;

LineMessaging::shouldReceive('push')
    ->once()
    ->andReturn(new SendResult(requestId: 'request-id'));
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
