# Changelog

## 1.1.0 - 2026-12-08

Refreshing is safe to run more than once now. Zid rotates the refresh token and revokes the old one, so two processes refreshing the same store at the same moment meant the second one presented a revoked token and the merchant was logged out. The package owns the refresh, and one process at a time runs it.

### Added

- **`zid:refresh-tokens`**, one scheduled command that refreshes every store whose ten months are up. `--store=` narrows it to one store. Set `ZID_REFRESH_SCHEDULE=true` and the package schedules it daily itself; otherwise add the `Schedule::command` line to your app.
- **`TokenStore`**, a three method contract (`storeIds()`, `get()`, `put()`) that you bind to your merchant table. The package still stores nothing.
- **`TokenRefresher`**, which takes a cache lock named `zid:token-refresh:{storeId}` before it does anything, reads the stored set again inside the lock, and only writes after Zid has answered. A lock it cannot take returns `RefreshResult::held()` with no token set, so a caller cannot mistake the token that is about to be revoked for a fresh one. `zid.refresh.wait` (5 seconds) makes a second process wait for the lock instead of giving up.
- **`RefreshResult`**, with `refreshed`, `not_due`, `held` and `missing`.
- **`Zid::forStore($storeId)`**, a client built from the stored set that never refreshes, for queue workers and request handlers.
- **`TokenSet::fromArray()`**, the other half of `toArray()`.
- Config: `zid.refresh` (`months`, `lock`, `lock_ttl`, `wait`, `store`, `schedule`), and the README section on all of it in both languages.

### Changed

- `composer.json` requires `illuminate/console` for the command.
- `Zid` takes an optional `TokenStore` as its third constructor argument. Existing calls are unaffected, and `OAuth::refresh()` is unchanged: it is still an explicit call that hands back a set and persists nothing.

### Tests

- 56 tests, 186 assertions, green on Laravel 13.45 with PHP 8.3. The concurrent case runs two real PHP processes against a file cache and a file token store, both refreshing the same store at once: exactly one refresh token is spent and the other process ends up with `not_due`. Removing the lock, or the re-read inside the lock, makes that test fail.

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
