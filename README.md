# laravel-zid

Part of [Arabikit](https://mohamed-haroun.github.io/arabikit/), Arabic-first Laravel packages.

A Laravel client for the Zid (زد) store API: OAuth for merchant installs, the merchant API, webhook verification, and the operational bits that decide whether an integration survives its first year.

[العربية](#بالعربي) | English

```bash
composer require mohamed-haroun/laravel-zid
php artisan vendor:publish --tag=zid-config
```

Built against Zid's docs as they stand on 7 December 2026.

## Config

```php
// config/zid.php, filled from .env
'client_id' => env('ZID_CLIENT_ID'),
'client_secret' => env('ZID_CLIENT_SECRET'),
'app_id' => env('ZID_APP_ID'),              // original_id on webhooks
'redirect_uri' => env('ZID_REDIRECT_URI'),
'base_url' => env('ZID_BASE_URL', 'https://api.zid.sa/v1'),
'oauth_url' => env('ZID_OAUTH_URL', 'https://oauth.zid.sa'),
'locale' => env('ZID_LOCALE', 'en'),        // only "en" and "ar" are recognised
'store_id' => env('ZID_STORE_ID'),          // sent as Store-Id on product calls
'timeout' => env('ZID_TIMEOUT', 30),
'retry' => ['times' => 2, 'sleep_ms' => 500, 'max_wait_ms' => 5000],
'refresh' => ['months' => 10, 'lock' => 'zid:token-refresh', 'lock_ttl' => 120, 'wait' => 5, 'store' => null, 'schedule' => false],
'webhook' => ['username' => env('ZID_WEBHOOK_USERNAME'), 'password' => env('ZID_WEBHOOK_PASSWORD')],
```

`Accept-Language` is always sent. Zid answers in Arabic when the header is missing or holds anything other than `en` or `ar`, error messages included.

## OAuth: installing the app on a merchant's store

```php
use MohamedHaroun\Zid\Facades\Zid;

// 1. Send the merchant to Zid. Store the state in the session first.
$state = Zid::oauth()->newState();
session(['zid_state' => $state]);

return redirect(Zid::oauth()->authorizationUrl($state));
```

```php
// 2. The callback. Compare state before spending the code.
abort_unless($request->input('state') === session('zid_state'), 403);

$tokens = Zid::oauth()->exchangeCode($request->string('code'));
// Persist $tokens->toArray() against the store. Then:
$client = Zid::connectWith($tokens);
```

The code is valid for 10 minutes and works once. Exchange it in the callback request, never in a queued job, and do not retry it after a failure: restart the flow for a fresh code.

### The token rule that kills integrations

Zid's authorization token lives 3 years, the refresh token lives 1. Refreshing "when a request returns 401" never fires, because nothing fails at month 12. The refresh token expires quietly, and two years later the installation is dead and only a merchant reinstall brings it back.

Refresh on a calendar. This package gives you the date:

```php
$tokens->refreshDueAt();          // issuedAt + 10 months
$tokens->needsRefresh($now);      // true once that date passes
$tokens->isExpired($now);         // authorization token expiry
```

### Refreshing under a lock

A refresh returns a new refresh token and revokes the old one. Two processes refreshing the same store at the same moment means the second one presents a revoked token, gets an error, and the merchant is logged out of your app. That is not a race you can retry your way out of, so the package owns the refresh and lets one process at a time run it.

Tell it where your tokens live. The package still stores nothing itself:

```php
// app/Providers/AppServiceProvider.php
use MohamedHaroun\Zid\Auth\TokenStore;

public function register(): void
{
    $this->app->bind(TokenStore::class, \App\Support\MerchantTokenStore::class);
}
```

```php
// app/Support/MerchantTokenStore.php
namespace App\Support;

use App\Models\Merchant;
use MohamedHaroun\Zid\Auth\TokenSet;
use MohamedHaroun\Zid\Auth\TokenStore;

class MerchantTokenStore implements TokenStore
{
    public function storeIds(): array
    {
        return Merchant::query()->whereNotNull('zid_refresh_token')->pluck('zid_store_id')->all();
    }

    public function get(string $storeId): ?TokenSet
    {
        $merchant = Merchant::query()->where('zid_store_id', $storeId)->first();

        return $merchant?->zid_tokens === null ? null : TokenSet::fromArray($merchant->zid_tokens);
    }

    public function put(string $storeId, TokenSet $tokens): void
    {
        Merchant::query()->where('zid_store_id', $storeId)->update(['zid_tokens' => $tokens->toArray()]);
    }
}
```

Cast `zid_tokens` as `encrypted:array` in the model, and add a `zid_refresh_token` column or whatever your query needs to find the stores worth looking at.

Then one scheduled command does all the refreshing:

```bash
php artisan zid:refresh-tokens                 # every store in the TokenStore
php artisan zid:refresh-tokens --store=8812    # one store
```

```php
// routes/console.php. Or set ZID_REFRESH_SCHEDULE=true and the package schedules it daily itself.
Schedule::command('zid:refresh-tokens')->daily();
```

Daily is fine: a store only does work on the day it passes its ten month mark. For each store the command takes a cache lock named `zid:token-refresh:{storeId}` (config `zid.refresh.lock`) before it reads anything, and `TokenRefresher::refresh()` reports what happened:

| Result | What it means |
| --- | --- |
| `refreshed` | Zid answered with a new set and it is stored |
| `not_due` | The stored set is younger than `zid.refresh.months`, nothing was sent |
| `held` | Another process holds the store's lock. Nothing was read or written |
| `missing` | The store has no tokens stored |

`held` carries no token set, on purpose. The set that was there a moment ago is the one the other process is about to revoke, so handing it back would let a caller treat a dead token as a fresh one. With `zid.refresh.wait` at its default of 5 seconds the command waits for the lock first, then reads the store again: the process that waited normally finds the new set already written and sends nothing at all.

Reads never refresh. A queue worker that needs a client reads the stored set:

```php
$zid = Zid::forStore($merchant->zid_store_id);
```

`forStore()` reads the tokens and builds a client. It never calls the token endpoint, so the only thing in your app that spends a refresh token is the scheduled command.

Two things to get right:

- The lock needs a cache store that every process shares: redis, database, file or memcached. The `array` store lives in one process and cannot hold a lock across workers. Set `zid.refresh.store` when your default is not shared.
- A failed refresh throws and stores nothing. The merchant keeps the tokens they have, the command exits non-zero so your scheduler can alert, and the next run tries again.

## Calling the merchant API

```php
$zid = Zid::connect($tokens->authorization, $tokens->managerToken);

$zid->account()->me();                 // GET /managers/account/profile
$zid->account()->store();              // GET /managers/account/store
$zid->subscription()->current();       // GET /market/app/subscription

$zid->products()->list(['page' => 1, 'page_size' => 50]);
$zid->products()->find('product-uuid');
$zid->products()->create(['name' => ['en' => 'Bag'], 'price' => 120]);
$zid->products()->update('product-uuid', ['price' => 99]);
$zid->products()->delete('product-uuid');

$zid->orders()->list(['order_status' => 'new']);
$zid->orders()->find(1234);
$zid->orders()->changeStatus(1234, 'ready', ['inventory_address_id' => 'uuid']);

$zid->customers()->list(['search_term' => 'سارة']);
$zid->customers()->find(9);
$zid->customers()->create([...]);
$zid->customers()->update(9, [...]);
$zid->customers()->delete(9);

$zid->webhooks()->list();
$zid->webhooks()->create('order.create', 'https://app.test/zid/hook', null, ['status' => 'new'], 'user', 'secret');
$zid->webhooks()->delete();
$zid->webhooks()->healthSummary();
$zid->webhooks()->broken();
$zid->webhooks()->recover([['broken_webhook_id' => 'uuid', 'target_url' => 'https://app.test/new-hook']]);
```

Every request sends `Authorization: Bearer <authorization>` and `X-Manager-Token: <access_token>`. Product calls add `Access-Token`, `Role: Manager` and `Store-Id`, which is what Zid's product endpoints document. One value, three names: Zid returns it as `access_token` and accepts it as `X-Manager-Token` or `Access-Token`.

### Pagination

Three different shapes, all handled:

| Resource | How to walk it | Stops when |
| --- | --- | --- |
| Products | `products()->each($filters, $pageSize)` | `next` is empty |
| Customers | `customers()->each($filters, $perPage)` | `next_cursor` is null |
| Orders | `orders()->each($filters, $perPage)` | `grand_total` reached, or a short page |

Orders need `page` and `per_page` on every call; the resource defaults them to 1 and 15.

## Errors and rate limits

```php
use MohamedHaroun\Zid\Exceptions\RateLimitException;
use MohamedHaroun\Zid\Exceptions\ZidException;

try {
    $zid->orders()->list();
} catch (RateLimitException $e) {
    $e->retryAfter;          // seconds from Retry-After, when Zid sends it
} catch (ZidException $e) {
    $e->status;              // HTTP status
    $e->errorCode();         // message.code, e.g. ERROR_SESSION_INVALID
    $e->fields();            // 422 field errors
    $e->isUnauthorized();
    $e->isValidationError();
}
```

Branch on `message.code`, never on the description: descriptions are localised and editorial. The three you will meet:

| What you see | What it means |
| --- | --- |
| `401` with no code, a scope message | The token lacks a scope. Refreshing returns the same missing scope and loops. |
| `403 APP_PERMISSIONS_PENDING_APPROVAL` | You added a scope; the merchant must re-approve. Only they can clear it. |
| `401 ERROR_SESSION_INVALID` after a refresh | The merchant uninstalled the app. Stop retrying and mark the installation inactive. |

Zid allows **60 requests per minute per app per store**. A 429, a 408 or a 5xx is retried `retry.times` times (2 by default), waiting for `Retry-After` when it is present and backing off otherwise, capped by `retry.max_wait_ms`. A 401, 403 or 422 is never retried: the answer will not change and the retry only spends quota.

## Webhooks

Verify what arrives. When you create a webhook with a username and password, Zid sends them back as Basic Authentication:

```php
Route::post('/zid/hook', ZidWebhookController::class)->middleware('zid.webhook');
```

The `zid.webhook` alias checks the header against `zid.webhook.username` / `zid.webhook.password` in constant time and answers 401 otherwise. Set both values, or the middleware rejects everything.

Events you can subscribe to through the API (`Webhooks::EVENTS`): `order.create`, `order.status.update`, `order.payment_status.update`, `product.create`, `product.update`, `product.publish`, `product.delete`, `abandoned_cart.created`, `abandoned_cart.completed`, `customer.create`, `customer.update`, `customer.merchant.update`, `customer.login`, `category.create`, `category.update`, `category.delete`.

Conditions work only on `order.create` and `order.status.update`, with the keys `delivery_option_id`, `status`, `payment_method` (`Webhooks::CONDITION_KEYS`).

App and subscription events are a different channel: you tick them in the Partner Dashboard, they arrive at your app's own URL, and they are not created through `/managers/webhooks`. They are listed in `Webhooks::APP_EVENTS`, including `app.market.application.uninstall`, which is the only reliable way to learn that a merchant removed your app and every token you hold for that store is now dead.

### Broken webhooks

Zid tracks delivery health per webhook: 10 failures in an hour marks it degraded, 30 marks it broken, and a broken webhook receives nothing until you recover it, with a new target URL, through `webhooks()->recover()`. Poll `healthSummary()` on a schedule and alert on a non-zero broken count; the alternative is discovering it from the merchant.

## Scopes

Reads and writes need the scopes the merchant approved: `products.read`, `orders.read`, `orders.read_write`, `third_customers_read`, `third_customers_write`, `third_webhook_read`, `third_webhook_write`, `third_subscription_read`. A scope you did not request fails with a 401 whose message names the scope.

## What this package does not do

- **No token storage.** No migrations, no models. Tokens belong to your merchant table, encrypted at rest. `TokenSet::toArray()` gives you the columns, `TokenSet::fromArray()` takes them back, and `Zid::connectWith()` builds the client.
- **No scheduler running unless you ask for it.** `zid:refresh-tokens` is the command and the lock is in the package, but the schedule is yours: `ZID_REFRESH_SCHEDULE=true` hands it to the package, or you add the `Schedule::command` line yourself.
- **No queue or job wrappers.** Calls are synchronous. Wrap them if you need background work.
- **No inbound rate limiting.** The 60/min limit is Zid's limit on you; protecting your webhook route from abuse is your middleware's job.
- **No webhook payload classes.** The payload schemas differ per event and change; you get the verified request and your own models.
- **No storefront API.** Zid has a second, public API served from the merchant's own domain (`{store_url}/api/v1/products`) for themes and popups. It does not use these tokens and this package does not wrap it.

## Tests

```bash
composer install
vendor/bin/phpunit
```

56 tests, 186 assertions, run green on Laravel 13.45 with PHP 8.3 through Orchestra Testbench. HTTP is faked, so the suite proves the requests the package builds (paths, headers, bodies, pagination, retries, error mapping) and not Zid's live responses.

The refresh lock is tested against two real PHP processes sharing a file cache and a file token store, both trying to refresh the same store at once: one spends the refresh token, the other finds the new set and sends nothing. Take the lock out, or take the re-read inside the lock out, and that test fails.

## Further reading

[Building a Laravel client for Zid's API: the parts the docs don't spell out](https://dev.to/mohamedharoun/building-a-laravel-client-for-zids-api-the-parts-the-docs-dont-spell-out-445) walks through the token refresh trap, the headers that are not uniform, the per-app rate limit and the two webhook gotchas this package works around.

## License

MIT

---

## بالعربي

كلاس PHP لـ Laravel بيشتغل مع API متجر زد: تسجيل دخول التاجر بـ OAuth، واجهة المتجر (منتجات، طلبات، عملاء، ويب هوكس)، والتحقق من الويب هوكس.

```bash
composer require mohamed-haroun/laravel-zid
php artisan vendor:publish --tag=zid-config
```

### التثبيت على متجر تاجر

```php
$state = Zid::oauth()->newState();
session(['zid_state' => $state]);
return redirect(Zid::oauth()->authorizationUrl($state));
```

وفي الـ callback: قارن `state` الأول، وبعدها `Zid::oauth()->exchangeCode($request->string('code'))`. الكود صالح 10 دقايق وبيتستخدم مرة واحدة، فبدّله في نفس الطلب مش في job.

### أهم قاعدة في التوكن

توكن التفويض بيعيش 3 سنين، وتوكن التحديث سنة واحدة. لو استنيت 401 عشان تحدّد، مش هتوصل لحاجة: في الشهر الـ12 كل حاجة شغالة، وتوكن التحديث بيموت في الهدوء، وبعد سنتين التثبيت بيموت ومفيش طريقة ترجّعه غير إن التاجر يثبّت التطبيق من جديد.

جدّد على التقويم مش على الخطأ:

```php
$tokens->refreshDueAt();     // تاريخ الاستحقاق: 10 شهور من الإصدار
$tokens->needsRefresh();
```

### التحديث تحت lock

التحديث بيرجّع refresh token جديد ويلغي القديم. لو اتنين processes جدّدوا نفس المتجر في نفس اللحظة، التاني بيبعت توكن ملغي، الطلب بيفشل، والتاجر بيتطرد بره التطبيق. ده مش خطأ بيتصلّح بإعادة المحاولة، فالباكدج هي اللي بتعمل التحديث، وprocess واحد بس لكل متجر.

قولها التوكنات فين. الباكدج لسه مش بتخزّن حاجة:

```php
// app/Providers/AppServiceProvider.php
$this->app->bind(TokenStore::class, \App\Support\MerchantTokenStore::class);
```

الـ`TokenStore` فيها تلات methods: `storeIds()` بترجّع المتاجر اللي عايز تفحصها، و`get($storeId)` بترجّع `TokenSet` أو `null`، و`put($storeId, $tokens)` بتحفظ الطقم الجديد. اقرأ الطقم المخزّن بـ`TokenSet::fromArray()` واكتبه بـ`toArray()`، واعمل cast للعمود `encrypted:array`.

وبعدها command واحد مجدول بيعمل الشغل كله:

```bash
php artisan zid:refresh-tokens                 # كل المتاجر
php artisan zid:refresh-tokens --store=8812    # متجر واحد
```

```php
// routes/console.php. أو حط ZID_REFRESH_SCHEDULE=true والباكدج تجدوله يومي بنفسها.
Schedule::command('zid:refresh-tokens')->daily();
```

يومي عادي: المتجر مش بيعمل حاجة غير في اليوم اللي بيخلص فيه الـ10 شهور. الـcommand بياخد cache lock اسمه `zid:token-refresh:{storeId}` قبل ما يقرأ أي حاجة، والنتيجة واحدة من أربعة:

| النتيجة | معناها |
| --- | --- |
| `refreshed` | زد ردت بطقم جديد واتحفظ |
| `not_due` | الطقم المخزّن أحدث من المدة، ومفيش أي طلب اتبعت |
| `held` | process تاني ماسك اللوك. مفيش قراية ولا كتابة |
| `missing` | مفيش توكنات مخزّنة للمتجر ده |

`held` بترجّع من غير أي توكنات، وده مقصود: التوكن اللي كان موجود قبل لحظة هو اللي الـprocess التاني بيلغيه، فلو رجّعناه ممكن حد يستخدمه كأنه جديد. و`zid.refresh.wait` (5 ثواني افتراضي) بيخلّي الـcommand يستنى اللوك الأول ويقرأ المخزّن تاني، واللي استنى عادةً بيلاقي الطقم الجديد متحفظ فمش بيبعت حاجة.

القراءة مش بتجدّد أبداً. أي queue worker محتاج client بيعمل كده:

```php
$zid = Zid::forStore($merchant->zid_store_id);
```

`forStore()` بتقرأ المخزّن وتبني client، ومش بتلمس token endpoint. يعني الحاجة الوحيدة اللي بتصرف refresh token هي الـcommand المجدول.

حاجتين لازم يتظبطوا:

- اللوك محتاج cache store مشترك بين كل الـprocesses: redis أو database أو file أو memcached. الـ`array` عايش جوه process واحد ومش بيحمل لوك بين workers. حط `zid.refresh.store` لو الافتراضي مش مشترك.
- لو التحديث فشل بيرمي exception ومش بيكتب حاجة. التاجر بيفضل معاه التوكنات اللي عنده، والـcommand بيرجع بخطأ عشان الـscheduler ينبّهك، والمحاولة الجاية بتجرّب تاني.

### الاستخدام

```php
$zid = Zid::connect($tokens->authorization, $tokens->managerToken);

$zid->account()->me();
$zid->orders()->list(['order_status' => 'new']);
$zid->orders()->changeStatus(1234, 'ready', ['inventory_address_id' => 'uuid']);
$zid->products()->each(['extended' => true]);
$zid->customers()->each([], 500);
$zid->webhooks()->healthSummary();
```

### الحدود والأخطاء

زد بتسمح بـ 60 طلب في الدقيقة لكل تطبيق لكل متجر. الحزمة بتعيد المحاولة عند 429 أو 408 أو 5xx، وبتحترم `Retry-After`. أخطاء 401 و403 و422 مش بتتعاد لأن الإجابة مش هتتغير.

افحص `message.code` مش الوصف، لأن الوصف مترجم وبيتغير:

- `403 APP_PERMISSIONS_PENDING_APPROVAL`: ضفت scope والتاجر لسه ماوافقش.
- `401 ERROR_SESSION_INVALID` بعد التحديث: التاجر شال التطبيق، وكل التوكنات بقت ميتة.

### الويب هوكس

```php
Route::post('/zid/hook', ZidWebhookController::class)->middleware('zid.webhook');
```

الميدلوير بيتحقق من هيدر Basic Authentication اللي زد بيبعته لما تنشئ الويب هوك باسم مستخدم وباسورد. لو في ويب هوك بقى `broken` (30 فشل في ساعة) مش بيوصله أي حدث لحد ما تعمل recover برابط جديد: `webhooks()->broken()` و`webhooks()->recover()`.

أحداث التطبيق والاشتراك (`app.market.*`) مش بتتعمل من الـ API، بتتعلّم في لوحة الشركاء وبتوصل على رابط تطبيقك. أهمها `app.market.application.uninstall`: الطريقة الوحيدة اللي تعرف بيها إن التاجر شال التطبيق.

### اللي الحزمة مش بتعمله

- مفيش تخزين للتوكنات ولا migrations. التوكنات مكانها جدول التجار عندك، مشفّرة.
- مفيش scheduler شغال لوحده: فيه command `zid:refresh-tokens` واللوك جوه الباكدج، لكن الجدولة عليك. `ZID_REFRESH_SCHEDULE=true` بيسلّمها للباكدج، أو تضيف سطر `Schedule::command` بنفسك.
- مفيش كلاسات لحمولة الويب هوك، ولا تغطية لـ API الواجهة العامة (`{store_url}/api/v1`) اللي بتشتغل من دومين المتجر.
