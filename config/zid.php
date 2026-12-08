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
    | Zid allows 60 requests per minute per app per store. A 429 or a 5xx is
    | retried this many extra times, waiting for Retry-After when Zid sends it
    | and backing off otherwise. 401, 403 and 422 are never retried: the answer
    | will not change and the retry only spends the quota.
    */
    'retry' => [
        'times' => env('ZID_RETRY_TIMES', 2),
        'sleep_ms' => env('ZID_RETRY_SLEEP_MS', 500),
        'max_wait_ms' => env('ZID_RETRY_MAX_WAIT_MS', 5000),
    ],

    /*
    | Token refresh. Zid rotates the refresh token on every refresh and revokes
    | the old one, so two processes refreshing the same store at the same moment
    | means the second one presents a revoked token and the merchant is logged
    | out. zid:refresh-tokens takes a cache lock per store before it refreshes,
    | so only one process ever refreshes a store. The lock needs a cache store
    | that every process shares: redis, database, file or memcached. The array
    | store is per process and cannot hold a lock across workers.
    */
    'refresh' => [
        'months' => env('ZID_REFRESH_MONTHS', 10),
        'lock' => env('ZID_REFRESH_LOCK', 'zid:token-refresh'),
        'lock_ttl' => env('ZID_REFRESH_LOCK_TTL', 120),
        'wait' => env('ZID_REFRESH_LOCK_WAIT', 5),
        'store' => env('ZID_REFRESH_CACHE_STORE'),
        'schedule' => env('ZID_REFRESH_SCHEDULE', false),
    ],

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
