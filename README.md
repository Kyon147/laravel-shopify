# Laravel Shopify App

![Tests](https://github.com/kyon147/laravel-shopify/workflows/Package%20Test/badge.svg?branch=master)
[![codecov](https://codecov.io/gh/kyon147/laravel-shopify/branch/master/graph/badge.svg?token=qqUuLItqJj)](https://codecov.io/gh/kyon147/laravel-shopify)
[![License](https://poser.pugx.org/kyon147/laravel-shopify/license)](https://packagist.org/packages/osiset/laravel-shopify)

----

This is a maintained version of the wonderful but now deprecated original [Laravel Shopify App](https://github.com/gnikyt/laravel-shopify/). To keep things clean, this has been detached from the original.

----
To install this package run:
```
composer require kyon147/laravel-shopify
```
Publish the config file:
```
php artisan vendor:publish --tag=shopify-config
```
----

A full-featured Laravel package for aiding in Shopify App development, similar to `shopify_app` for Rails. Works for Laravel 8 and up.

![Screenshot](screenshot.png)
![Screenshot: Billable](screenshot-billable.png)

## Table of Contents

__*__ *Wiki pages*

- [Goals](#goals)
- [Documentation](#documentation)
- [Installation](../../wiki/Installation)*
- [Route List](../../wiki/Route-List)*
- [Usage](../../wiki/Usage)*
- [Changelog](../../wiki/Changelog)*
- [Contributing Guide](CONTRIBUTING.md)
- [LICENSE](#license)

For more information, tutorials, etc., please view the project's [wiki](../../wiki).

## Goals

- [ ] Per User Auth Working
- [ ] Better support for SPA apps using VueJS
- [ ] Getting "Blade" templates working better with Shopify's new auth process???

## Documentation

For full resources on this package, see the [wiki](../..//wiki).

### Installation scopes

`SHOPIFY_API_SCOPES` sets the default value of `api_scopes` in Laravel. The `verify.scopes` middleware
checks granted scopes against the value resolved for the current shop.

Which scopes the merchant sees at install time depends on the [installation flow](https://shopify.dev/docs/apps/build/cli-for-apps/app-configuration#access_scopes).

- **Shopify managed installation** (`use_legacy_install_flow` omitted or `false`). Shopify uses the required
  scopes in the active app version. Changing `.env` alone leaves the install prompt unchanged.
- **Legacy installation** (`use_legacy_install_flow = true`). The package passes the shop's resolved
  `api_scopes` in the authorization URL.

For a CLI app using managed installation, set `scopes` under `[access_scopes]` in `shopify.app.toml`.
`shopify app dev` applies changes to the selected development store. Use `shopify app deploy` to
[deploy the updated scopes](https://shopify.dev/docs/apps/build/authentication-authorization/app-installation/manage-access-scopes).
For an app created in the Dev Dashboard, release a new app version with the updated scopes.

### Request authentication

Routes protected by `verify.shopify` require a valid Shopify session token in both SPA and MPA applications. Send it in `Authorization: Bearer <token>` or the `token` input. A store name, installed-store record, or Laravel session cookie alone does not authenticate a protected action.

The token determines the authenticated store. Any supplied `shop`, `shopDomain`, or `X-Shop-Domain` must identify that same store, including values in query parameters, form or JSON bodies, route parameters, and referer query parameters. Conflicting values return HTTP 403 before the controller runs. Controllers should use `$request->user()` to select their store; application-specific store IDs and resource IDs still need ownership checks.

Browser GET requests without a token are redirected through the existing App Bridge token page. Billing callbacks follow this flow and retain their plan and charge parameters. POST and other non-safe requests must carry a token; they cannot use the token-page redirect to replay their bodies. Billing actions also require a valid authenticated store, even when used in custom routes.

When upgrading, update SPA requests and billing forms that relied on a store name or cookie to include a session token. Only the configured authentication and token-bootstrap route names are exempt from session-token authentication.

Billing callbacks also retrieve the charge using the authenticated store's credentials and verify Shopify's stored return URL against the intended store and plan before changing billing state. The charge ID, billing terms, and approval status must match; changing the callback plan or substituting another charge returns HTTP 403. Already active charges do not need a second activation call. Custom billing flows must create charges with the same return URL and terms as `ChargeHelper::details()`. Changes to the app URL, callback host value, or plan terms during approval can require restarting approval. This check adds a Shopify charge lookup, with no database migration or new dependency.

### Expiring offline access tokens

[Shopify requires expiring offline access tokens](https://shopify.dev/changelog/expiring-offline-access-tokens-required-for-public-apps-april-1-2026) for **new public apps** created on or after April 1, 2026. This package supports them when enabled:

1. Run package migrations so your shops table includes `shopify_offline_refresh_token`, `shopify_offline_access_token_expires_at`, and `shopify_offline_refresh_token_expires_at`.
2. Set `SHOPIFY_EXPIRING_OFFLINE_TOKENS=true` in `.env` (see `expiring_offline_tokens`, `auto_migrate_legacy`, `offline_access_token_refresh_skew_seconds`, and `offline_refresh_token_renewal_days` in `config/shopify-app.php`).
3. Keep `APP_KEY` stable: refresh tokens are stored encrypted with Laravel’s encrypter.

Authorization code exchange, session-token exchange, and `refresh_token` grants are handled inside this package (`Osiset\ShopifyApp\Services\ApiHelper` and `OfflineAccessTokenRefresher`), not via `gnikyt/basic-shopify-api` updates. A valid access token is refreshed automatically before `apiHelper()` builds the API session when the offline token is expired or within the configured skew.

**Migrating existing installs (optional):** Shops that already have a non-expiring offline token are not upgraded automatically when you enable the flag alone. Options:

- **Passive (default):** With `SHOPIFY_AUTO_MIGRATE_LEGACY=true` (default), the first `apiHelper()` call for a legacy shop runs Shopify [Step 4](https://shopify.dev/docs/apps/build/authentication-authorization/access-tokens/offline-access-tokens#step-4-migrate-existing-tokens) token exchange synchronously. Failures are logged and the request continues with the legacy token (fail-open).
- **Batch CLI (serverless-safe):** `php artisan shopify-app:migrate-expiring-offline-tokens` (`--dry-run`, `--shop=example.myshopify.com`, `--queue=`, `--connection=`) chunks matching shops and dispatches `MigrateShopTokenJob` to the queue — no HTTP in the command itself (suitable for Laravel Vapor). Without `--queue=` / config, jobs use the app default queue. Set `SHOPIFY_MIGRATE_OFFLINE_TOKENS_JOB_QUEUE` / `SHOPIFY_MIGRATE_OFFLINE_TOKENS_JOB_CONNECTION` (or matching `job_queues` / `job_connections` keys) for a dedicated worker.
- **Action:** `MigrateShopToExpiringOfflineAccessToken` — call per shop from your own code; returns `migrated`, `skipped`, `reason`, and `error` keys.
- **API:** `ApiHelper::exchangeNonExpiringOfflineTokenForExpiring($shopDomain, $currentOfflineToken)` then persist with `ShopCommand::setAccessToken`.

Migration is **one-way**: Shopify revokes the old token on successful exchange.

**Proactive renewal for dormant shops (optional):** Refresh tokens expire after ~90 days. If a shop has no API activity (webhooks, scheduled jobs, etc.) for that long, tokens can lapse. The package provides an opt-in CLI that queues renewal for shops whose refresh token expires within a configurable window (default 14 days via `SHOPIFY_OFFLINE_REFRESH_TOKEN_RENEWAL_DAYS`):

- **Batch CLI:** `php artisan shopify-app:refresh-expiring-offline-tokens` (`--dry-run`, `--shop=example.myshopify.com`, `--days=14`, `--queue=`, `--connection=`) chunks matching shops and dispatches `RefreshShopOfflineTokenJob` to the queue. Use `SHOPIFY_REFRESH_OFFLINE_TOKENS_JOB_QUEUE` / `SHOPIFY_REFRESH_OFFLINE_TOKENS_JOB_CONNECTION` (or CLI overrides) to target a dedicated worker; otherwise jobs use the app default queue.
- **Scheduler (app-owned):** the package does **not** register a schedule automatically. Add to your app's `routes/console.php` or `Kernel`:

```php
Schedule::command('shopify-app:refresh-expiring-offline-tokens')->daily();
```

**Long-running jobs:** Token refresh runs when the API client is first built (`$shop->api()` / `$shop->apiHelper()`). If a job reuses the same shop model for hours, the cached client keeps the old access token even after expiry. Options:

- **Opt-in config:** `SHOPIFY_REFRESH_OFFLINE_TOKEN_BEFORE_API_CALL=true` re-checks expiry before each `api()` / `apiHelper()` call and rebuilds the client when needed.
- **Manual helpers on your shop model:**
  - `$shop->offlineAccessTokenIsFresh()` — `true` when the token is outside the refresh skew window
  - `$shop->refreshOfflineAccessTokenIfNeeded()` — refreshes via Shopify and clears the cached client
  - `$shop->resetApiClient()` — clears the cached client so the next API call rebuilds it

```php
// Per loop iteration in a bulk job
if (! $shop->offlineAccessTokenIsFresh()) {
    $shop->refreshOfflineAccessTokenIfNeeded();
}
$shop->api()->graph('...');
```

If your `User` model overrides `$casts`, merge `datetime` casts for the two `*_expires_at` columns (the `ShopModel` trait uses `mergeCasts` when `initializeShopModel` runs).

Longer term, consider replacing or forking `gnikyt/basic-shopify-api` for REST/Graph traffic if you need an actively maintained HTTP client; expiring offline OAuth is already decoupled from that dependency.

### Script tags

As of October 1, 2026, Shopify no longer lets apps create or update script tags ([changelog](https://shopify.dev/changelog)). This package no longer installs script tags, and the `scripttags` config option (plus its `job_queues` / `job_connections` keys) has been removed. Use a [theme app extension](https://shopify.dev/docs/apps/build/online-store/theme-app-extensions) instead.

Existing script tags keep running. To remove the ones your app installed on a shop:

```bash
php artisan shopify-app:remove-script-tag example.myshopify.com            # remove all of the app's script tags
php artisan shopify-app:remove-script-tag example.myshopify.com --id=123   # remove a single script tag
php artisan shopify-app:remove-script-tag example.myshopify.com --dry-run  # list without deleting
```

### Theme support check

On install, the package checks whether the shop's main theme supports theme app blocks and stores the result on the shop as `theme_support_level`. The check makes several REST calls to the theme and its assets. Nothing in the package uses the result now that script tags are gone, so if your app doesn't read `theme_support_level` either, turn the check off:

```dotenv
SHOPIFY_THEME_SUPPORT_CHECK=false
```

If you published `config/shopify-app.php` before this option existed, add `'enabled' => (bool) env('SHOPIFY_THEME_SUPPORT_CHECK', true),` to its `theme_support` array first. Without it the check stays on.

## Issue or request?

If you have found a bug or would like to request a feature for discussion, please use the `ISSUE_TEMPLATE` in this repo when creating your issue. Any issue submitted without this template will be closed.

## License

This project is released under the MIT [license](LICENSE).

## Misc

### Repository

#### Contributors

Contributions are always welcome! Contibutors are updated each release, pulled from Github. See [`CONTRIBUTORS.txt`](CONTRIBUTORS.txt).

If you're looking to become a contributor, please see [`CONTRIBUTING.md`](CONTRIBUTING.md).

#### Maintainers

Maintainers are users who manage the repository itself, whether it's managing the issues, assisting in releases, or helping with pull requests.

Currently this repository is maintained by:

- [@kyon147](https://github.com/kyon147)
- [@JonPurvis](https://github.com/JonPurvis)
- ~[@gnikyt](https://github.com/gnikyt)~ Original author of the package. See [announcement](https://github.com/gnikyt/laravel-shopify/discussions/1276) for details.

Looking to become a maintainer? E-mail @kyon147 directly.

### Special Note

I develop this package in my spare time, with a busy family/work life like many of you! So, I would like to thank everyone who's helped me out from submitting PRs, to assisting on issues, and plain using the package (I hope its useful). Cheers.
