<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | LINE Login channel
    |--------------------------------------------------------------------------
    |
    | The "Channel ID" and "Channel secret" of your LINE Login channel. Find
    | them in the LINE Developers Console, on the channel's "Basic settings"
    | tab. Keep the secret out of version control.
    |
    */

    'client_id' => env('LINE_CLIENT_ID'),

    'client_secret' => env('LINE_CLIENT_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | Callback URL
    |--------------------------------------------------------------------------
    |
    | Where LINE sends the user after login. It must match a "Callback URL"
    | on the channel's "LINE Login" tab exactly.
    |
    */

    'redirect' => env('LINE_REDIRECT_URI'),

    /*
    |--------------------------------------------------------------------------
    | Default scopes
    |--------------------------------------------------------------------------
    |
    | Scopes asked for when authorizationUrl() gets none. "openid" adds an ID
    | token to the token response. "email" puts the user's email address in
    | that ID token; the channel needs the email permission for it.
    |
    */

    'scopes' => ['profile', 'openid', 'email'],

    /*
    |--------------------------------------------------------------------------
    | Messaging API
    |--------------------------------------------------------------------------
    |
    | The channel access token of your Messaging API channel. This is a
    | different channel from LINE Login. Issue a long-lived token on the
    | channel's "Messaging API" tab in the LINE Developers Console.
    |
    | With the "stateless" auth mode, the client does not need that token.
    | It issues stateless tokens (valid for 15 minutes) from the channel ID
    | and channel secret on the channel's "Basic settings" tab, and keeps
    | each one in your default cache until shortly before it expires.
    |
    */

    'messaging' => [
        'channel_access_token' => env('LINE_CHANNEL_ACCESS_TOKEN'),

        // "static" sends channel_access_token. "stateless" issues tokens from the channel ID and secret.
        'auth_mode' => env('LINE_MESSAGING_AUTH_MODE', 'static'),

        'channel_id' => env('LINE_CHANNEL_ID'),

        // The same Messaging API channel secret as webhook.channel_secret.
        'channel_secret' => env('LINE_CHANNEL_SECRET'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook
    |--------------------------------------------------------------------------
    |
    | The "Channel secret" of your Messaging API channel, from the channel's
    | "Basic settings" tab. It is not the LINE Login channel secret. Every
    | webhook request is checked against it, so only LINE can call your
    | webhook route. Without it, every webhook request is refused.
    |
    */

    'webhook' => [
        'channel_secret' => env('LINE_CHANNEL_SECRET'),
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP timeout
    |--------------------------------------------------------------------------
    |
    | How many seconds to wait for the LINE API before giving up.
    |
    */

    'timeout' => env('LINE_TIMEOUT', 10),

];
