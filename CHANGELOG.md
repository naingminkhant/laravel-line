# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.4.0] - Unreleased

The 2.3 APIs are unchanged. This version adds profiles, rich menus and stateless channel access tokens.

### Added

- `getProfile()`, which returns the `Profile` of a user who added the LINE Official Account as a friend or sent it a message. LINE answers 404 when the user is not a friend, blocked the account, or did not agree to share the profile. It throws `LineApiException`.
- `getGroupSummary()`, which returns a `GroupSummary` (`groupId`, `groupName`, `pictureUrl`).
- `getGroupMemberProfile()` and `getRoomMemberProfile()`, which return a `Profile` without `statusMessage` and `language`.
- `createRichMenu()`, which takes LINE's rich menu object as an array and returns the new rich menu ID.
- `uploadRichMenuImage()`, which uploads a PNG or JPEG to `api-data.line.me`. Other types throw `InvalidArgumentException`.
- `getRichMenuList()`, `getRichMenu()` and `deleteRichMenu()`, with the `RichMenu` class (`richMenuId`, `width`, `height`, `selected`, `name`, `chatBarText`, `areas`, `toArray()`).
- `setDefaultRichMenu()`, `getDefaultRichMenuId()` (`null` when no default is set) and `cancelDefaultRichMenu()`.
- `linkRichMenuToUser()` and `unlinkRichMenuFromUser()`.
- `issueStatelessChannelAccessToken()`, which returns a `StatelessAccessToken` (`accessToken`, `expiresIn`, `tokenType`).
- The `stateless` auth mode. The client issues stateless channel access tokens when it needs them, and keeps each one in the default cache store for 60 seconds less than its lifetime. A 401 from LINE drops the cached token, so the next call issues a new one.
- The `messaging.auth_mode`, `messaging.channel_id` and `messaging.channel_secret` config keys, and the `LINE_MESSAGING_AUTH_MODE` and `LINE_CHANNEL_ID` env variables. `LINE_CHANNEL_SECRET` is now also read by `messaging.channel_secret`. If it is empty, `webhook.channel_secret` is used.
- The `AuthMode` enum.

### Changed

- `Profile` has a new optional `language` property. Only `getProfile()` sets it. LINE Login's `profile()` leaves it `null`.
- `MessagingManager` has new methods. Code that calls it or the `LineMessaging` facade is not affected. A class that implements `MessagingManager` itself must add them.
- An unknown `messaging.auth_mode` throws `InvalidConfigurationException`.
- Config files published before 2.4 have none of the new keys, because Laravel merges only the top level. Without `auth_mode`, the client stays in the `static` mode. To use the `stateless` mode, add the three keys to the `messaging` array.
- The Composer description and keywords now mention rich menus.

## [2.3.0] - 2026-12-14

The 2.2 APIs are unchanged. This version adds message builders and a notification channel.

### Added

- `ImageMessage` and `FlexMessage`. `ImageMessage::make()` takes HTTPS URLs and uses the original image as the preview by default. `FlexMessage::make()` takes an alt text and a bubble or carousel, as an array or a JSON string, for example from LINE's Flex Message Simulator.
- `QuickReply`, with `make()` and `addAction()`. It holds up to 13 buttons, and each button can have an icon. Every message class has a `quickReply()` method.
- The quick reply actions `MessageAction`, `UriAction`, `PostbackAction` and `DatetimePickerAction`, in `Arga\LaravelLine\Messages\Actions`.
- `TextMessage::make()` and `StickerMessage::make()`, with `quoteToken()` and `quickReply()`. Both messages are immutable: each method returns a new message. `quoteToken()` accepts `null`.
- A new optional `quickReply` constructor parameter on `TextMessage` and `StickerMessage`. The 2.x constructors still work.
- The `line` notification channel, `LineChannel`. It sends a Laravel notification as LINE messages. The notification's `toLine()` returns the messages, and `routeNotificationForLine()` or `Notification::route('line', ...)` sets the recipient. A string is sent with push, an array of user IDs with multicast.
- `LineNotificationMessage`, with `to()`, `notificationDisabled()` and `retryKey()`. Without a key, `retryKey()` uses the notification's ID, so a retried queued notification is not sent twice.

### Changed

- The package now requires `illuminate/notifications`.
- The Composer description and keywords now mention notifications.

## [2.2.0] - 2026-12-13

The 2.1 APIs are unchanged. This version adds webhooks.

### Added

- The `VerifyLineWebhookSignature` middleware, with the `line.signature` alias. It checks the `X-Line-Signature` header against the raw body. A missing header gives `400`, a wrong one gives `401`.
- `LineWebhookController`, which fires the events and always answers LINE with `200`. It adds the signature middleware itself.
- The `Route::lineWebhook()` macro. It registers a `POST` route to the controller and returns the route.
- `WebhookHandler`, which turns a decoded webhook body into Laravel events. You can use it in your own controller or a queued job.
- `SignatureValidator`, with `sign()` and `isValid()`. Use `sign()` to sign requests in your tests.
- The events `LineWebhookReceived` (every event), `LineMessageReceived`, `LineFollowEvent`, `LineUnfollowEvent`, `LinePostbackEvent`, `LineJoinEvent` and `LineLeaveEvent`.
- The `Source` class (`type`, `userId`, `groupId`, `roomId`, `id()`, `isUser()`, `isGroup()`, `isRoom()`), the place an event came from.
- `InvalidSignatureException`, an HTTP exception (`400` or `401`) that implements `LineException`.
- The `webhook.channel_secret` config key and the `LINE_CHANNEL_SECRET` env variable. A missing secret throws `InvalidConfigurationException`.

### Changed

- The package now requires `illuminate/routing`.
- The Composer description and keywords now mention webhooks.

## [2.1.0] - 2026-12-13

The LINE Login API of 2.0 is unchanged. This version adds the Messaging API client.

### Added

- LINE Messaging API client, with the `LineMessaging` facade (auto-discovered alias) and the `Arga\LaravelLine\Contracts\MessagingManager` contract. It needs a Messaging API channel, not the LINE Login channel.
- `reply()`, `push()`, `multicast()` and `broadcast()`, which return a `SendResult`. Each takes 1 to 5 messages, and `multicast()` takes up to 500 user IDs. They also take `notificationDisabled`.
- `showLoadingAnimation()` and `markAsRead()`.
- `getQuota()`, which returns a `MessageQuota`, and `getQuotaConsumption()`, which returns a `QuotaConsumption`.
- `retryKey()`, which makes a new UUID v4. `push()`, `multicast()` and `broadcast()` take a `retryKey`.
- A retry key that LINE has already accepted counts as success. `SendResult::wasAlreadyAccepted()` is `true` and `acceptedRequestId` is the ID of the earlier request.
- Message classes `TextMessage` and `StickerMessage`, with quote token support. Plain LINE message arrays work too.
- Result classes `SendResult`, `SentMessage`, `MessageQuota` and `QuotaConsumption`, and the `QuotaType` enum. Each result class has `toArray()`.
- `LineApiException::$details`, the list of problems from LINE's error body.
- The `messaging.channel_access_token` config key and the `LINE_CHANNEL_ACCESS_TOKEN` env variable. The `timeout` setting applies to both clients.

### Changed

- The message of `LineApiException` now lists the details that LINE sends.
- The Composer description and keywords now mention the Messaging API.

## [2.0.0] - 2026-12-13

### Added

- `verifyIdToken()`: LINE verifies an ID token and returns its claims, including the user's email.
- Result classes `AccessToken`, `TokenInfo`, `IdToken` and `Profile`. Each has `toArray()`, which returns LINE's own keys.
- `Scope` enum with `Profile`, `OpenId` and `Email`. Scopes can also be plain strings.
- `authorizationUrl()` takes scopes, a nonce and extra LINE options, such as `prompt` and `bot_prompt`.
- `LineApiException` and `InvalidConfigurationException`. Both implement the `LineException` interface.
- The `scopes` and `timeout` config keys, and the `LINE_TIMEOUT` env variable.
- The `laravel-line-config` publish tag.
- Tests (Pest), static analysis (Larastan at the max level), code style checks (Pint) and a GitHub Actions workflow.

### Changed

- PHP 8.3 or higher and Laravel 12 or 13 are required.
- The client uses Laravel's HTTP client instead of Guzzle directly, so `Http::fake()` works in tests.
- `authorize()` is now `authorizationUrl(string $state, ...)`. Your app creates the state and checks it on the callback.
- `refresh_token()` is now `refreshToken()`, `verify_token()` is now `verifyToken()`, and `logout()` is now `revokeToken()`.
- Methods return objects instead of arrays.
- Failed LINE calls throw `LineApiException` instead of Guzzle exceptions.
- Config defaults are `null` instead of placeholder text. Config keys and env names are the same.
- The facade resolves the `LineManager` binding from the container.

### Removed

- The `HttpClient` class, and the `guzzlehttp/guzzle` and `laravel/helpers` dependencies.
- The `TOKEN_URL`, `PROFILE_URL`, `REFRESH_TOKEN_URL`, `VERIFY_TOKEN_URL` and `REVOKE_URL` constants of `LineService`. `AUTHORIZE_URL` stays.

### Fixed

- Config defaults are merged in `register()`, so they are ready before other providers boot.
- No error in CLI commands and queue jobs from reading `$_SERVER['REMOTE_ADDR']`.
- A missing setting throws `InvalidConfigurationException` with a clear message, instead of sending placeholder values to LINE.

### Security

- A CSRF check on the callback is now possible: your app creates the state and compares it. In 1.x the state was never returned, so it could not be checked.
- The channel secret is no longer sent in GET query strings. In 1.x, `profile()` and `verify_token()` put it in the URL.

## [1.0.0] - 2020-03-27

Initial release.

[2.4.0]: https://github.com/naingminkhant/laravel-line/compare/2.3.0...2.4.0
[2.3.0]: https://github.com/naingminkhant/laravel-line/compare/2.2.0...2.3.0
[2.2.0]: https://github.com/naingminkhant/laravel-line/compare/2.1.0...2.2.0
[2.1.0]: https://github.com/naingminkhant/laravel-line/compare/2.0.0...2.1.0
[2.0.0]: https://github.com/naingminkhant/laravel-line/compare/1.0.0...2.0.0
[1.0.0]: https://github.com/naingminkhant/laravel-line/releases/tag/1.0.0
