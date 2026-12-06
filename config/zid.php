<?php

return [

    /*
    | Your app's credentials from the Zid Partner Dashboard
    | (Apps -> All Apps -> your app -> General settings -> API keys).
    */
    'client_id' => env('ZID_CLIENT_ID'),
    'client_secret' => env('ZID_CLIENT_SECRET'),

    /*
    | Your app's ID, used as original_id when creating or deleting webhooks.
    */
    'app_id' => env('ZID_APP_ID'),

    /*
    | Must match one of the allowed redirection URLs of your app exactly.
    */
    'redirect_uri' => env('ZID_REDIRECT_URI'),

    /*
    | Base URLs, as given in Zid's authorization docs.
    */
    'base_url' => env('ZID_BASE_URL', 'https://api.zid.sa/v1'),
    'oauth_url' => env('ZID_OAUTH_URL', 'https://oauth.zid.sa'),

    /*
    | Sent as Accept-Language. Zid only recognises "en" and "ar"; anything
    | else makes it answer in Arabic.
    */
    'locale' => env('ZID_LOCALE', 'en'),

    /*
    | Optional. The product endpoints in Zid's docs list a Store-Id header.
    | When set, it is sent on /products requests.
    */
    'store_id' => env('ZID_STORE_ID'),

    'timeout' => env('ZID_TIMEOUT', 30),

    /*
    | Webhook verification. If you pass a username and password when you
    | create a webhook, Zid sends them back as a Basic Authentication header.
    | The VerifyZidWebhook middleware checks that header against these values.
    */
    'webhook' => [
        'username' => env('ZID_WEBHOOK_USERNAME'),
        'password' => env('ZID_WEBHOOK_PASSWORD'),
    ],
];
