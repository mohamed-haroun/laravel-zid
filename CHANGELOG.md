# Changelog

## 1.0.0 - 2026-12-07

First stable release. Checked endpoint by endpoint against Zid's docs on 7 December 2026.

### Fixed

- **`Account::me()` called the wrong path.** It used `/managers/account/me`, which is not an endpoint. The manager profile is `/managers/account/profile`.
- The `@me` call in the test suite asserted the wrong URL too, so the bug survived 0.1.0. Both are corrected.

### Added

- **Retries.** 429, 408 and 5xx are retried `zid.retry.times` times (default 2), honouring `Retry-After` and capped by `zid.retry.max_wait_ms`. 401, 403 and 422 are never retried. The docs now carry Zid's 60 requests per minute per app per store limit.
- **Validation fields.** `ZidException::fields()` and `firstFieldError()` expose `error.fields` from a 422.
- **Subscriptions.** `ZidClient::subscription()->current()` calls `GET /market/app/subscription` (scope `third_subscription_read`).
- **Webhook health.** `Webhooks::healthSummary()`, `broken()` and `recover()` for `GET /managers/webhooks/health-summary`, `GET /managers/webhooks/broken` and `POST /managers/webhooks/broken/recover`. A broken webhook gets no events until it is recovered with a new target URL.
- **App events.** `Webhooks::APP_EVENTS` lists the `app.market.*` events, which are subscribed in the Partner Dashboard and not through `/managers/webhooks`. `Webhooks::CONDITION_KEYS` names the three condition keys Zid accepts.
- **`Orders::each()`.** Walks pages, using `grand_total` when Zid sends it and falling back to a short-page check.
- **Refresh scheduling.** `TokenSet` now records `issuedAt` and exposes `refreshDueAt()`, `needsRefresh()` and `isExpired()`. The refresh token lives one year and the authorization token three, so refreshing on a 401 never happens; refresh around month 10.
- Bilingual README with the token lifetime trap, the error codes, the webhook health thresholds and a "what this does not do" section.

### Tests

- 40 tests, 105 assertions, green on Laravel 13.45 with PHP 8.3. New coverage for retries and their limits, 422 fields, the subscription and webhook health endpoints, app versus merchant events, order pagination and token refresh scheduling.

## 0.1.0

- OAuth 2.0 authorization code flow: authorize URL, code exchange, refresh.
- Store account, products, orders, customers and webhooks resources.
- Webhook Basic Authentication verifier and `zid.webhook` route middleware.
- Typed exceptions for API errors and rate limits (429 with `Retry-After`).
