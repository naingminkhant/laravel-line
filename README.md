# Laravel LINE

A LINE Login v2.1 (OAuth 2.1 and OpenID Connect) client for Laravel.

[![Latest Version on Packagist](https://img.shields.io/packagist/v/arga/laravel-line.svg?style=flat-square)](https://packagist.org/packages/arga/laravel-line)
[![Tests](https://img.shields.io/github/actions/workflow/status/naingminkhant/laravel-line/tests.yml?branch=master&label=tests&style=flat-square)](https://github.com/naingminkhant/laravel-line/actions/workflows/tests.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/arga/laravel-line.svg?style=flat-square)](https://packagist.org/packages/arga/laravel-line)
[![License: MIT](https://img.shields.io/packagist/l/arga/laravel-line.svg?style=flat-square)](LICENSE)

With this package you can:

- build the LINE login URL,
- exchange the code from the callback for tokens,
- refresh, verify and revoke access tokens,
- let LINE verify an ID token (this is the only way to get the user's email),
- get the user's profile.

It works for web login. It also works for checking the tokens that a mobile app sends to your API.

## Requirements

- PHP 8.3 or higher
- Laravel 12 or 13
- A LINE Login channel (create one in the [LINE Developers Console](https://developers.line.biz/console/))

## Installation

```bash
composer require arga/laravel-line
```

Package auto-discovery registers the service provider and the `LaravelLine` facade alias.

## Configuration

Publish the config file:

```bash
php artisan vendor:publish --tag=laravel-line-config
```

This creates `config/laravel-line.php`. Then add these values to your `.env` file:

```dotenv
LINE_CLIENT_ID=your-channel-id
LINE_CLIENT_SECRET=your-channel-secret
LINE_REDIRECT_URI=https://example.com/auth/line/callback
```

| Variable | Description |
| --- | --- |
| `LINE_CLIENT_ID` | The Channel ID. Find it on the channel's "Basic settings" tab. |
| `LINE_CLIENT_SECRET` | The Channel secret. Find it on the channel's "Basic settings" tab. Keep it out of version control. |
| `LINE_REDIRECT_URI` | Where LINE sends the user after login. It must match a "Callback URL" on the channel's "LINE Login" tab exactly. |
| `LINE_TIMEOUT` | Optional. How many seconds to wait for LINE. The default is 10. |

The config file also has a `scopes` key. These scopes are used when you do not pass any. The default is `profile`, `openid` and `email`.

The `email` scope needs the email permission on your channel.

## Usage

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

### Login flow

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

### Facade or dependency injection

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

### Refresh a token

The access token is valid for 30 days. The refresh token is valid for 90 days after the access token was issued. Use the refresh token to get a new access token:

```php
$token = LaravelLine::refreshToken($refreshToken);

$token->accessToken;
$token->refreshToken;
```

Save the new refresh token too.

`refreshToken()` and `revokeToken()` send the channel secret when `LINE_CLIENT_SECRET` is set. LINE needs it for channels whose app type is only "Web app", and ignores it for mobile apps.

### Verify a token from a mobile app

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

### Revoke a token

Revoke the access token when the user logs out:

```php
LaravelLine::revokeToken($accessToken);
```

### Extra authorization options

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

## Error handling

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

## Testing your app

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
