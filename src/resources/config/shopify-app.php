<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Debug Mode
    |--------------------------------------------------------------------------
    |
    | (Not yet complete) A verbose logged output of processes.
    |
    */

    'debug' => (bool) env('SHOPIFY_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Manual migrations
    |--------------------------------------------------------------------------
    |
    | This option allows you to use:
    | `php artisan vendor:publish --tag=shopify-migrations` to push migrations
    | to your app's folder so you're free to modify before migrating.
    |
    */

    'manual_migrations' => (bool) env('SHOPIFY_MANUAL_MIGRATIONS', false),

    /*
    |--------------------------------------------------------------------------
    | Sub Domain
    |--------------------------------------------------------------------------
    |
    | This is the subdomain where Shopify will be accessible from. If the
    | setting is null, Shopify will reside under the same domain as the
    | application. Otherwise, this value will be used as the subdomain.
    |
    */

    'domain' => env('SHOPIFY_DOMAIN'),
    /*
    |--------------------------------------------------------------------------
    | Manual routes
    |--------------------------------------------------------------------------
    |
    | This option allows you to ignore the package's built-in routes.
    | Use `false` (default) for allowing the built-in routes. Otherwise, you
    | can list out which route "names" you would like excluded.
    | See `resources/routes/shopify.php` and `resources/routes/api.php`
    | for a list of available route names.
    | Example: `home,billing` would ignore both "home" and "billing" routes.
    |
    | Please note that if you override the route names
    | (see "route_names" below), the route names that are used in this
    | option DO NOT change!
    |
    */

    'manual_routes' => env('SHOPIFY_MANUAL_ROUTES', false),

    /*
    |--------------------------------------------------------------------------
    | Route names
    |--------------------------------------------------------------------------
    |
    | This option allows you to override the package's built-in route names.
    | This can help you avoid collisions with your existing route names.
    |
    */

    'route_names' => [
        'home' => env('SHOPIFY_ROUTE_NAME_HOME', 'home'),
        'authenticate' => env('SHOPIFY_ROUTE_NAME_AUTHENTICATE', 'authenticate'),
        'authenticate.token' => env('SHOPIFY_ROUTE_NAME_AUTHENTICATE_TOKEN', 'authenticate.token'),
        'billing' => env('SHOPIFY_ROUTE_NAME_BILLING', 'billing'),
        'billing.process' => env('SHOPIFY_ROUTE_NAME_BILLING_PROCESS', 'billing.process'),
        'billing.usage_charge' => env('SHOPIFY_ROUTE_NAME_BILLING_USAGE_CHARGE', 'billing.usage_charge'),
        'webhook' => env('SHOPIFY_ROUTE_NAME_WEBHOOK', 'webhook'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Shop auth guard
    |--------------------------------------------------------------------------
    |
    | This option allows you to override auth guard used by package middlewares
    |
    */
    'shop_auth_guard' => env('SHOPIFY_SHOP_AUTH_GUARD', null),

    /*
    |--------------------------------------------------------------------------
    | Shop auth provider
    |--------------------------------------------------------------------------
    |
    | This option allows you to override package's build-in auth model
    | If you need to keep User model intact, add custom auth provider and route middlewares for it
    |
    */
    'shop_auth_provider' => env('SHOPIFY_SHOP_AUTH_PROVIDER', 'users'),

    /*
    |--------------------------------------------------------------------------
    | App Namespace
    |--------------------------------------------------------------------------
    |
    | This option allows you to set a namespace for the users in the DB.
    | Useful for running multiple apps using the same database instance.
    | Meaning, one shop can be part of many apps on the same database.
    |
    */

    'namespace' => env('SHOPIFY_APP_NAMESPACE', null),

    /*
    |--------------------------------------------------------------------------
    | Shopify Jobs Namespace
    |--------------------------------------------------------------------------
    |
    | This option allows you to change out the default job namespace
    | which is \App\Jobs. This option is mainly used if any custom
    | configuration is done in autoload and does not need to be changed
    | unless required.
    |
    */

    'job_namespace' => env('SHOPIFY_JOB_NAMESPACE', '\\App\\Jobs\\'),

    /*
    |--------------------------------------------------------------------------
    | Prefix
    |--------------------------------------------------------------------------
    |
    | This option allows you to set a prefix for URLs.
    | Useful for multiple apps using the same database instance.
    |
    */

    'prefix' => env('SHOPIFY_APP_PREFIX', ''),

    /*
    |--------------------------------------------------------------------------
    | Shopify App Name
    |--------------------------------------------------------------------------
    |
    | This option simply lets you display your app's name.
    |
    */

    'app_name' => env('SHOPIFY_APP_NAME', 'Shopify App'),

    /*
    |--------------------------------------------------------------------------
    | Shopify API Version
    |--------------------------------------------------------------------------
    |
    | This option is for the app's API version string.
    | Use "YYYY-MM" or "unstable". Refer to Shopify documentation
    | at https://shopify.dev/api/usage/versioning#release-schedule
    | for the current stable version.
    |
    */

    'api_version' => env('SHOPIFY_API_VERSION', '2024-04'),

    /*
    |--------------------------------------------------------------------------
    | Shopify API Key
    |--------------------------------------------------------------------------
    |
    | This option is for the app's API key.
    |
    */

    'api_key' => env('SHOPIFY_API_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | Shopify API Secret
    |--------------------------------------------------------------------------
    |
    | This option is for the app's API secret.
    |
    */

    'api_secret' => env('SHOPIFY_API_SECRET', ''),

    /*
    |--------------------------------------------------------------------------
    | Shopify API Secret (Old)
    |--------------------------------------------------------------------------
    |
    | This option is for the app's previous API secret while rotating it.
    | Shopify can keep signing requests and webhooks with the old secret
    | during the rotation, so signatures that fail with `api_secret` are
    | checked against this one as well. Leave it empty once the rotation
    | is complete.
    |
    */

    'api_secret_old' => env('SHOPIFY_API_SECRET_OLD', ''),

    /*
    |--------------------------------------------------------------------------
    | Shopify API Scopes
    |--------------------------------------------------------------------------
    |
    | This option is for the scopes your application needs in the API.
    |
    */

    'api_scopes' => env('SHOPIFY_API_SCOPES', 'read_products,write_products,read_themes'),

    /*
    |--------------------------------------------------------------------------
    | Shopify API Grant Mode
    |--------------------------------------------------------------------------
    |
    | This option is for the grant mode when authenticating.
    | Default is "OFFLINE", "PERUSER" is available as well.
    | Note: Install will always be in offline mode.
    |
    */

    'api_grant_mode' => env('SHOPIFY_API_GRANT_MODE', 'OFFLINE'),

    /*
    |--------------------------------------------------------------------------
    | Expiring offline access tokens
    |--------------------------------------------------------------------------
    |
    | When true, new offline token exchanges use Shopify's expiring offline
    | access tokens (refresh_token + rotation). Required for public apps
    | created on or after April 1, 2026. Existing installs without refresh
    | metadata continue using the stored access token until re-auth or migration.
    |
    | @see https://shopify.dev/docs/apps/build/authentication-authorization/access-tokens/offline-access-tokens
    |
    */

    'expiring_offline_tokens' => (bool) env('SHOPIFY_EXPIRING_OFFLINE_TOKENS', false),

    /*
    |--------------------------------------------------------------------------
    | Auto-migrate legacy offline tokens
    |--------------------------------------------------------------------------
    |
    | When true (and expiring_offline_tokens is enabled), shops with a legacy
    | non-expiring offline token are migrated to expiring tokens on-the-fly
    | before the first API call via apiHelper(). Failures are logged and the
    | request continues with the legacy token. Disable to require explicit
    | migration via the Artisan command or MigrateShopToExpiringOfflineAccessToken.
    |
    | Default stays true so real legacy shops "just work". Denylisted shops and
    | shops with an empty password are never cycled, even when this is true.
    |
    */

    'auto_migrate_legacy' => (bool) env('SHOPIFY_AUTO_MIGRATE_LEGACY', true),

    /*
    |--------------------------------------------------------------------------
    | Offline access token refresh skew (seconds)
    |--------------------------------------------------------------------------
    |
    | Refresh the offline access token this many seconds before it expires.
    |
    */

    'offline_access_token_refresh_skew_seconds' => (int) env('SHOPIFY_OFFLINE_ACCESS_TOKEN_REFRESH_SKEW', 60),

    /*
    |--------------------------------------------------------------------------
    | Refresh offline token before each API call
    |--------------------------------------------------------------------------
    |
    | When true, each shop->api() / apiHelper() call checks whether the offline
    | access token is within the refresh skew window. If so, the cached API
    | client is discarded and rebuilt with a fresh token. Useful for long-running
    | queue jobs that reuse the same shop model instance across token expiry.
    |
    */

    'refresh_offline_token_before_api_call' => (bool) env('SHOPIFY_REFRESH_OFFLINE_TOKEN_BEFORE_API_CALL', false),

    /*
    |--------------------------------------------------------------------------
    | Offline refresh token renewal window (days)
    |--------------------------------------------------------------------------
    |
    | When running shopify-app:refresh-expiring-offline-tokens, shops whose
    | refresh token expires within this many days are queued for renewal.
    | Also used by OfflineAccessTokenRefresher to trigger proactive refresh.
    |
    */

    'offline_refresh_token_renewal_days' => (int) env('SHOPIFY_OFFLINE_REFRESH_TOKEN_RENEWAL_DAYS', 14),

    /*
    |--------------------------------------------------------------------------
    | Offline token excluded shops
    |--------------------------------------------------------------------------
    |
    | Shop domains (name / *.myshopify.com) skipped for offline-token cycle
    | and refresh (Artisan commands, auto-migrate, and refreshIfNeeded).
    | Does not block api() / apiHelper() from building a client, and is not
    | an auth or uninstall bypass. Apps with a published config copy must
    | add this key to pick up the env var.
    |
    */

    'offline_token_excluded_shops' => array_values(array_filter(array_map(
        static fn (string $domain): string => strtolower(trim($domain)),
        explode(',', (string) env('SHOPIFY_OFFLINE_TOKEN_EXCLUDED_SHOPS', ''))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Application-only offline access (client assertion)
    |--------------------------------------------------------------------------
    |
    | Used to acquire and renew short-lived offline tokens without a refresh
    | grant. The encrypted refresh column stores application_only_refresh_sentinel.
    |
    | @see https://shopify.dev/docs/apps/build/authentication-authorization/application-only-access-tokens
    |
    */

    'application_only' => [
        'key_id' => env('SHOPIFY_APPLICATION_ONLY_KEY_ID', ''),
        'private_key_b64' => env('SHOPIFY_APPLICATION_ONLY_PRIVATE_KEY_B64', ''),
        'private_key_path' => env('SHOPIFY_APPLICATION_ONLY_PRIVATE_KEY_PATH', ''),
    ],

    'application_only_refresh_sentinel' => env(
        'SHOPIFY_APPLICATION_ONLY_REFRESH_SENTINEL',
        'shopify-app:application-only-offline-access-v1'
    ),

    /*
    |--------------------------------------------------------------------------
    | Shopify API Redirect
    |--------------------------------------------------------------------------
    |
    | This option is for the redirect after authentication.
    |
    */

    'api_redirect' => env('SHOPIFY_API_REDIRECT', '/authenticate'),

    /*
    |--------------------------------------------------------------------------
    | Shopify API Time Store
    |--------------------------------------------------------------------------
    |
    | This option is for the class which will hold the timestamps for
    | API calls.
    |
    */

    'api_time_store' => env('SHOPIFY_API_TIME_STORE', \Gnikyt\BasicShopifyAPI\Store\Memory::class),

    /*
    |--------------------------------------------------------------------------
    | Shopify API Limit Store
    |--------------------------------------------------------------------------
    |
    | This option is for the class which will hold the call limits for REST
    | and GraphQL.
    |
    */

    'api_limit_store' => env('SHOPIFY_API_LIMIT_STORE', \Gnikyt\BasicShopifyAPI\Store\Memory::class),

    /*
    |--------------------------------------------------------------------------
    | Shopify API Deferrer
    |--------------------------------------------------------------------------
    |
    | This option is for the class which will handle sleep deferrals for
    | API calls.
    |
    */

    'api_deferrer' => env('SHOPIFY_API_DEFERRER', \Gnikyt\BasicShopifyAPI\Deferrers\Sleep::class),

    /*
    |--------------------------------------------------------------------------
    | Shopify API Init Function
    |--------------------------------------------------------------------------
    |
    | This option is for initializing the BasicShopifyAPI package yourself.
    | The first param injected in is the current options.
    |    (\Gnikyt\BasicShopifyAPI\Options)
    | The second param injected in is the session (if available) .
    |    (\Gnikyt\BasicShopifyAPI\Session)
    | The third param injected in is the current request input/query array.
        (\Illuminate\Http\Request::all())
    | With all this, you can customize the options, change params, and more.
    |
    | Value for this option must be a callable (callable, Closure, etc).
    |
    */

    'api_init' => null,

    /*
    |--------------------------------------------------------------------------
    | Shopify "MyShopify" domain
    |--------------------------------------------------------------------------
    |
    | The internal URL used by shops. This will not change but in the future
    | it may.
    |
    */

    'myshopify_domain' => env('SHOPIFY_MYSHOPIFY_DOMAIN', 'myshopify.com'),

    /*
    |--------------------------------------------------------------------------
    | Enable Billing
    |--------------------------------------------------------------------------
    |
    | Enable billing component to the package.
    |
    */

    'billing_enabled' => (bool) env('SHOPIFY_BILLING_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Enable Freemium Mode
    |--------------------------------------------------------------------------
    |
    | Allow a shop use the app in "freemium" mode.
    | Shop will get a `freemium` flag on their record in the table.
    |
    */

    'billing_freemium_enabled' => (bool) env('SHOPIFY_BILLING_FREEMIUM_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Billing Redirect
    |--------------------------------------------------------------------------
    |
    | Required redirection URL for billing when
    | a customer accepts or declines the charge presented.
    |
    */

    'billing_redirect' => env('SHOPIFY_BILLING_REDIRECT', '/billing/process'),


    /*
    |--------------------------------------------------------------------------
    | Enable legacy support for features
    |--------------------------------------------------------------------------
    |
    */
    'app_legacy_supports' => [
        'after_authenticate_job' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Register listeners to the events
    |--------------------------------------------------------------------------
    |
    | In Laravel version 11 and later, event listeners located in the `App\Listeners`
    | directory are automatically registered by default. Therefore, manual registration
    | in this configuration file is unnecessary.
    |
    | If you register the listeners manually again here, the listener will be called twice.
    |
    | If you plan to store your listeners in a different directory like `App\Shopify\Listeners`
    | or within multiple directories, then you should register them here.
    |
    | If you are using Laravel version 10 or earlier, then corresponding listeners
    | must be registered here.
    |
    */

    'listen' => [
        \Osiset\ShopifyApp\Messaging\Events\AppInstalledEvent::class => [
            // \App\Listeners\MyListener::class,
        ],
        \Osiset\ShopifyApp\Messaging\Events\ShopAuthenticatedEvent::class => [
            // \App\Listeners\MyListener::class,
        ],
        \Osiset\ShopifyApp\Messaging\Events\ShopDeletedEvent::class => [
            // \App\Listeners\MyListener::class,
        ],
        \Osiset\ShopifyApp\Messaging\Events\AppUninstalledEvent::class => [
            // \App\Listeners\MyListener::class,
        ],
        \Osiset\ShopifyApp\Messaging\Events\PlanActivatedEvent::class => [
            // \App\Listeners\MyListener::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Shopify Webhooks
    |--------------------------------------------------------------------------
    |
    | This option is for defining webhooks.
    | `topic` is the GraphQL value of the Shopify webhook event.
    | `address` is the endpoint to call.
    |
    | Valid values for `topic` can be found here:
    | https://shopify.dev/api/admin/graphql/reference/events/webhooksubscriptiontopic
    |
    */

    'webhooks' => [
        /*
            [
                'topic' => env('SHOPIFY_WEBHOOK_1_TOPIC', 'ORDERS_CREATE'),
                'address' => env('SHOPIFY_WEBHOOK_1_ADDRESS', 'https://example.com/webhook/orders-create')
            ], [
                'topic' => env('SHOPIFY_WEBHOOK_2_TOPIC', 'APP_PURCHASES_ONE_TIME_UPDATE'),
                'address' => env('SHOPIFY_WEBHOOK_2_ADDRESS', 'https://example.com/webhook/purchase'),
            ]
            // In certain situations you may wish to map the webhook to a specific class
            // To do this, change the array to an associative array with a 'class' key
            'orders-create' => [
                'topic' => env('SHOPIFY_WEBHOOK_3_TOPIC', 'ORDERS_PAID'),
                'address' => env('SHOPIFY_WEBHOOK_3_ADDRESS', 'https://example.com/webhook/orders-create'),
                'class' => \App\Shopify\Actions\ExampleAppJob::class
            ],
        */],

    /*
    |--------------------------------------------------------------------------
    | After Authenticate Job
    |--------------------------------------------------------------------------
    |
    | This option is for firing a job after a shop has been authenticated.
    | This, like webhook jobs, will fire every time a shop
    | authenticates, not just once.
    |
    |
    */

    /*
     * @deprecated This will be removed in the next major version.
     * @see
     */
    'after_authenticate_job' => [
        /*
            [
                'job' => env('AFTER_AUTHENTICATE_JOB'), // example: \App\Jobs\AfterAuthorizeJob::class
                'inline' => env('AFTER_AUTHENTICATE_JOB_INLINE', false) // False = dispatch job for later, true = dispatch immediately
            ],
        */],

    /*
    |--------------------------------------------------------------------------
    | Job Queues
    |--------------------------------------------------------------------------
    |
    | This option is for setting a specific job queue for webhooks,
    | after_authenticate_job, and offline-token migrate/refresh batch jobs.
    | Override per run with --queue= on the migrate/refresh Artisan commands.
    |
    */

    'job_queues' => [
        'webhooks' => env('WEBHOOKS_JOB_QUEUE', null),
        'after_authenticate' => env('AFTER_AUTHENTICATE_JOB_QUEUE', null),
        'migrate_expiring_offline_tokens' => env('SHOPIFY_MIGRATE_OFFLINE_TOKENS_JOB_QUEUE', null),
        'refresh_expiring_offline_tokens' => env('SHOPIFY_REFRESH_OFFLINE_TOKENS_JOB_QUEUE', null),
    ],
    /*
    |--------------------------------------------------------------------------
    | Job Connections
    |--------------------------------------------------------------------------
    |
    | This option is for setting a specific job connection for webhooks,
    | after_authenticate_job, and offline-token migrate/refresh batch jobs.
    | Override per run with --connection= on the migrate/refresh Artisan commands.
    |
    */

    'job_connections' => [
        'webhooks' => env('WEBHOOKS_JOB_CONNECTION', null),
        'after_authenticate' => env('AFTER_AUTHENTICATE_JOB_CONNECTION', null),
        'migrate_expiring_offline_tokens' => env('SHOPIFY_MIGRATE_OFFLINE_TOKENS_JOB_CONNECTION', null),
        'refresh_expiring_offline_tokens' => env('SHOPIFY_REFRESH_OFFLINE_TOKENS_JOB_CONNECTION', null),
    ],
    /*
    |--------------------------------------------------------------------------
    | Config API Callback
    |--------------------------------------------------------------------------
    |
    | This option can be used to modify what returns when `getConfig('api_*')`
    | is used. A use-case for this is modifying the return of `api_secret`
    | or something similar. Every `api_*` key is routed through it, including
    | `api_scopes`, which is resolved per shop both when building the install
    | URL and when the `verify.scopes` middleware checks granted scopes.
    |
    | A closure/callable is required.
    | The first argument will be the key string.
    | The second argument will be something to help identify the shop. It may
    | be a shop model, a shop domain string, or null, so handle each case.
    |
    */

    'config_api_callback' => null,

    /*
    |--------------------------------------------------------------------------
    | Customize Models and Table Name
    |--------------------------------------------------------------------------
    |
    | You can customize you model and extend them
    | also you can customize tables name for charge and plan models.
    |
    */

    'models' => [
        /*
        * The fully qualified class name of the Charge model.
        */
        'charge' => Osiset\ShopifyApp\Storage\Models\Charge::class,

        /*
        * The fully qualified class name of the Plan model.
        */
        'plan' => Osiset\ShopifyApp\Storage\Models\Plan::class,
    ],

    'table_names' => [
        /*
        * The table name for Charge model.
        */
        'charges' => 'charges',

        /*
        * The table name for Plan model.
        */
        'plans' => 'plans',

        /*
         * The table name for the Shop.
         */
        'shops' => 'users',
    ],

    /*
    |--------------------------------------------------------------------------
    | Checking theme compatibility
    |--------------------------------------------------------------------------
    |
    | On install, the package checks whether the shop's main theme supports
    | theme app blocks and stores the result on the shop
    | (`theme_support_level`). The check makes several REST calls to the
    | theme and its assets. The package no longer acts on the result now that
    | script tags have been removed, so turn it off if your app does not read
    | `theme_support_level` itself.
    |
    */

    'theme_support' => [
        /*
         * Whether to check theme support on install.
         * If you published this config before this option existed, the check
         * stays on until you add it.
         */
        'enabled' => (bool) env('SHOPIFY_THEME_SUPPORT_CHECK', true),
        /*
         * Specify the name of the template the app will integrate with
         */
        'templates' => ['product', 'collection', 'index'],
        /*
         * Interval for caching the request: minutes, seconds, hours, days, etc.
         */
        'cache_interval' => 'hours',
        /*
         * Cache duration
         */
        'cache_duration' => 12,
    ],

    /*
    |--------------------------------------------------------------------------
    | Session token refresh
    |--------------------------------------------------------------------------
    |
    | For AppBridge, how often to refresh the session token for the user.
    |
    */

    'session_token_refresh_interval' => env('SESSION_TOKEN_REFRESH_INTERVAL', 2000),

    /*
    |--------------------------------------------------------------------------
    | Frontend type used
    |--------------------------------------------------------------------------
    |
    | Available types: "SPA" (single-page application), "MPA" (multiple-page application).
    | For example, if you use SPA, you do not need to be redirected to a separate page to get the JWT token.
    |
    */
    'frontend_type' => env('SHOPIFY_FRONTEND_TYPE', 'MPA'),

    'iframe_ancestors' => '',

    /*
    |--------------------------------------------------------------------------
    | Iframe protection middleware groups
    |--------------------------------------------------------------------------
    |
    | The middleware groups the IframeProtection middleware is added to.
    | Use this when your Shopify routes live in their own group, so the
    | rest of your web routes are left alone. Set it to an empty array
    | to add the middleware to your routes yourself.
    |
    */
    'iframe_protection_middleware_groups' => ['web'],

    /*
    |--------------------------------------------------------------------------
    | Forbidden middleware groups
    |--------------------------------------------------------------------------
    |
    | Routes prohibited from being opened in the browser.
    |
    */
    'forbidden_web_middleware_groups' => [
        'api',
    ],

    /*
    |--------------------------------------------------------------------------
    | API route prefixes
    |--------------------------------------------------------------------------
    |
    | Path prefixes that identify API routes. A request whose path starts with
    | one of these is treated as an API request even when it carries no bearer
    | token and no AJAX/JSON headers (e.g. a browser opening the route directly).
    |
    */
    'api_route_prefixes' => [
        'api',
    ],
];
