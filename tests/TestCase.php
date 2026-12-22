<?php

namespace Osiset\ShopifyApp\Test;

use Carbon\CarbonImmutable;
use Closure;
use Gnikyt\BasicShopifyAPI\Options;
use Illuminate\Contracts\Http\Kernel as HttpKernelContract;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Request as FacadesRequest;
use Orchestra\Testbench\TestCase as OrchestraTestCase;
use Osiset\ShopifyApp\Contracts\ShopModel;
use Osiset\ShopifyApp\Objects\Values\Hmac;
use Osiset\ShopifyApp\ShopifyAppProvider;
use Osiset\ShopifyApp\Test\Stubs\Api as ApiStub;
use Osiset\ShopifyApp\Test\Stubs\Kernel as StubKernel;
use Osiset\ShopifyApp\Test\Stubs\User as UserStub;
use Osiset\ShopifyApp\Util;

abstract class TestCase extends OrchestraTestCase
{
    /**
     * User model.
     *
     * @var ShopModel
     */
    protected $model;

    /**
     * Token creation defaults.
     *
     * @var array
     */
    protected $tokenDefaults;

    /**
     * Carbon time.
     *
     * @var CarbonImmutable
     */
    protected $now;

    /*
     * Fixes the issue with test bench core.
     * */
    public static $latestResponse = null;

    public function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow($this->now = CarbonImmutable::now());

        // Setup database
        $this->setupDatabase($this->app);
        $this->withFactories(__DIR__.'/../src/resources/database/factories');

        // Assign the user model
        $this->model = $this->app['config']->get('auth.providers.users.model');

        // Token defaults
        $now = Carbon::now()->unix();
        $this->tokenDefaults = [
            'iss' => 'https://shop-name.myshopify.com/admin',
            'dest' => 'https://shop-name.myshopify.com',
            'aud' => Util::getShopifyConfig('api_key'),
            'sub' => '123',
            'exp' => $now + 60,
            'nbf' => $now,
            'iat' => $now,
            'jti' => '00000000-0000-0000-0000-000000000000',
            'sid' => '1234567890ABCDEFGHIJKLMNOPQRSTUVWXYZ',
        ];
    }

    protected function getPackageProviders($app): array
    {
        return [
            ShopifyAppProvider::class,
        ];
    }

    protected function resolveApplicationHttpKernel($app): void
    {
        // For adding custom the shop middleware
        $app->singleton(HttpKernelContract::class, StubKernel::class);
    }

    protected function getEnvironmentSetUp($app): void
    {
        // Use memory SQLite, cleans it self up
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $app['config']->set('auth.providers.users.model', UserStub::class);
        $app['config']->set('logging.deprecations', 'errorlog');
    }

    protected function setupDatabase($app): void
    {
        // Run Laravel migrations
        $this->loadLaravelMigrations();

        // Run package migration
        $this->artisan('migrate')->run();
    }

    protected function swapEnvironment(string $env, Closure $fn): void
    {
        // Get the current environment
        $currentEnv = App::environment();

        // Set the environment
        App::detectEnvironment(function () use ($env) {
            return $env;
        });

        // Run the closure
        $fn();

        // Reset
        App::detectEnvironment(function () use ($currentEnv) {
            return $currentEnv;
        });
    }

    /**
     * Swap in a new API secret, as if the client secret was rotated after the request was signed.
     */
    protected function rotateApiSecret(bool $keepOldSecret = true): void
    {
        $oldSecret = $this->app['config']->get('shopify-app.api_secret');
        $this->app['config']->set('shopify-app.api_secret', 'rotated-secret');
        $this->app['config']->set('shopify-app.api_secret_old', $keepOldSecret ? $oldSecret : '');
    }

    protected function setApiStub(): void
    {
        $this->app['config']->set(
            'shopify-app.api_init',
            function (Options $opts): ApiStub {
                $ts = $this->app['config']->get('shopify-app.api_time_store');
                $ls = $this->app['config']->get('shopify-app.api_limit_store');
                $sd = $this->app['config']->get('shopify-app.api_deferrer');

                return new ApiStub(
                    $opts,
                    new $ts(),
                    new $ls(),
                    new $sd()
                );
            }
        );
    }

    protected function buildToken(array $values = []): string
    {
        $body = Util::base64UrlEncode(json_encode(array_merge($this->tokenDefaults, $values)));
        $payload = sprintf('eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.%s', $body);
        $hmac = Util::createHmac(['data' => $payload, 'raw' => true], Util::getShopifyConfig('api_secret'));
        $encodedHmac = Hmac::fromNative(Util::base64UrlEncode($hmac->toNative()));

        return sprintf('%s.%s', $payload, $encodedHmac->toNative());
    }

    /**
     * Build a checkout or customer account UI extension session token.
     * Unlike admin tokens, these have no iss or sid, dest is the bare shop domain, and sub is the buyer.
     */
    protected function buildExtensionToken(array $values = []): string
    {
        $defaults = $this->tokenDefaults;
        $this->tokenDefaults = array_merge(
            [
                'dest' => 'shop-name.myshopify.com',
                'aud' => Util::getShopifyConfig('api_key'),
                'sub' => 'gid://shopify/Customer/123456789',
                'exp' => $defaults['exp'],
                'nbf' => $defaults['nbf'],
                'iat' => $defaults['iat'],
                'jti' => '11111111-1111-1111-1111-111111111111',
            ],
            $values
        );

        try {
            return $this->buildToken();
        } finally {
            $this->tokenDefaults = $defaults;
        }
    }

    protected function runMiddleware(string $middleware, Request $requestInstance = null, Closure $cb = null): array
    {
        $called = false;
        $requestInstance = $requestInstance ?? FacadesRequest::instance();
        $response = ($this->app->make($middleware))->handle($requestInstance, function (Request $request) use (&$called, $cb) {
            $called = true;
            if ($cb) {
                $cb($request);
            }
        });

        return [$called, $response];
    }
}
