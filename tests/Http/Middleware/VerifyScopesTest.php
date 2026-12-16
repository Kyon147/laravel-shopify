<?php

namespace Osiset\ShopifyApp\Test\Http\Middleware;

use Exception;
use Gnikyt\BasicShopifyAPI\Options;
use Gnikyt\BasicShopifyAPI\ResponseAccess;
use Illuminate\Auth\AuthManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Osiset\ShopifyApp\Http\Middleware\VerifyScopes as VerifyScopesMiddleware;
use Osiset\ShopifyApp\Test\Stubs\Api as ApiStub;
use Osiset\ShopifyApp\Test\TestCase;

class VerifyScopesTest extends TestCase
{
    /**
     * @var AuthManager
     */
    protected $auth;

    public function setUp(): void
    {
        parent::setUp();

        $this->auth = $this->app->make(AuthManager::class);
    }

    public function testMissingScopes(): void
    {
        $this->setApiStub();
        ApiStub::stubResponses(['access_scopes']);

        $this->app['config']->set('shopify-app.api_scopes', 'read_products,write_products,read_orders');

        $shop = factory($this->model)->create();
        $this->auth->login($shop);

        $request = Request::create('/', 'GET', ['shop' => $shop->getDomain()->toNative()]);

        $middleware = new VerifyScopesMiddleware();
        $result = $middleware->handle($request, function () {
        });

        $this->assertEquals(302, $result->getStatusCode());
    }

    public function testMatchingScopes(): void
    {
        $this->setApiStub();
        ApiStub::stubResponses(['access_scopes']);

        $this->app['config']->set('shopify-app.api_scopes', 'read_products,write_products');

        $shop = factory($this->model)->create();
        $this->auth->login($shop);

        $request = Request::create('/', 'GET', ['shop' => $shop->getDomain()->toNative()]);

        $middleware = new VerifyScopesMiddleware();
        $result = $middleware->handle($request, function () {
        });

        $this->assertEquals($result, null);
    }

    public function testMissingScopesFromConfigApiCallback(): void
    {
        $this->setApiStub();
        ApiStub::stubResponses(['access_scopes']);

        // Static config matches the granted scopes, so a redirect proves the callback was used
        $this->app['config']->set('shopify-app.api_scopes', 'read_products,write_products');
        $this->setPerShopScopesCallback();

        $shop = factory($this->model)->create(['name' => 'shop-a.myshopify.com']);
        $this->auth->login($shop);

        $request = Request::create('/', 'GET', ['shop' => $shop->getDomain()->toNative()]);

        $middleware = new VerifyScopesMiddleware();
        $result = $middleware->handle($request, function () {
        });

        $this->assertNotNull($result);
        $this->assertEquals(302, $result->getStatusCode());
    }

    public function testMatchingScopesFromConfigApiCallback(): void
    {
        $this->setApiStub();
        ApiStub::stubResponses(['access_scopes']);

        // Static config is missing a scope, so no redirect proves the callback was used
        $this->app['config']->set('shopify-app.api_scopes', 'read_products,write_products,read_orders');
        $this->setPerShopScopesCallback();

        $shop = factory($this->model)->create(['name' => 'shop-b.myshopify.com']);
        $this->auth->login($shop);

        $request = Request::create('/', 'GET', ['shop' => $shop->getDomain()->toNative()]);

        $middleware = new VerifyScopesMiddleware();
        $result = $middleware->handle($request, function () {
        });

        $this->assertNull($result);
    }

    public function testScopeApiFailure(): void
    {
        $this->setApiStub();
        ApiStub::stubResponses(['access_scopes_error']);

        $this->app['config']->set('shopify-app.api_scopes', 'read_products,write_products');

        $shop = factory($this->model)->create();
        $this->auth->login($shop);

        $request = Request::create('/', 'GET', ['shop' => $shop->getDomain()->toNative()]);

        $middleware = new VerifyScopesMiddleware();
        $result = $middleware->handle($request, function () {
        });

        $this->assertEquals($result, null);
    }

    public function testScopeApiFailureIsNotCached(): void
    {
        $this->setApiStub();
        ApiStub::stubResponses(['access_scopes_error', 'access_scopes']);

        $this->app['config']->set('shopify-app.api_scopes', 'read_products,write_products');

        $shop = factory($this->model)->create();
        $this->auth->login($shop);

        $request = Request::create('/', 'GET', ['shop' => $shop->getDomain()->toNative()]);
        $middleware = new VerifyScopesMiddleware();

        // The first request gets an error, which must not be cached
        $middleware->handle($request, function () {
        });
        $this->assertFalse(Cache::has($this->scopesCacheKey($shop)));

        // The second request asks Shopify again, and the successful response is cached
        $middleware->handle($request, function () {
        });
        $this->assertTrue(Cache::has($this->scopesCacheKey($shop)));
        $this->assertEmpty(ApiStub::$stubFiles);
    }

    public function testGraphQLErrorsAreLoggedAndNotCached(): void
    {
        $this->setApiStub();
        ApiStub::stubResponses(['empty_with_error_graphql']);

        $this->app['config']->set('shopify-app.api_scopes', 'read_products,write_products');

        $shop = factory($this->model)->create();
        $this->auth->login($shop);

        Log::shouldReceive('error')
            ->once()
            ->withArgs(fn (string $message) => str_contains($message, 'Error!'));

        $request = Request::create('/', 'GET', ['shop' => $shop->getDomain()->toNative()]);
        $result = (new VerifyScopesMiddleware())->handle($request, function () {
        });

        $this->assertNull($result);
        $this->assertFalse(Cache::has($this->scopesCacheKey($shop)));
    }

    public function testFailedRequestWithoutABodyPassesThrough(): void
    {
        // A failed HTTP request (5xx, 429...) comes back with no response body
        $this->app['config']->set('shopify-app.api_init', function (Options $opts): ApiStub {
            $ts = $this->app['config']->get('shopify-app.api_time_store');
            $ls = $this->app['config']->get('shopify-app.api_limit_store');
            $sd = $this->app['config']->get('shopify-app.api_deferrer');

            return new class ($opts, new $ts(), new $ls(), new $sd()) extends ApiStub {
                public function graph(string $query, array $variables = [], bool $sync = true): array
                {
                    return [
                        'errors' => true,
                        'response' => null,
                        'status' => 503,
                        'body' => null,
                        'exception' => new Exception('Service Unavailable'),
                    ];
                }
            };
        });

        $this->app['config']->set('shopify-app.api_scopes', 'read_products,write_products');

        $shop = factory($this->model)->create();
        $this->auth->login($shop);

        $request = Request::create('/', 'GET', ['shop' => $shop->getDomain()->toNative()]);
        $result = (new VerifyScopesMiddleware())->handle($request, function () {
        });

        $this->assertNull($result);
        $this->assertFalse(Cache::has($this->scopesCacheKey($shop)));
    }

    public function testErrorCachedByAnOlderVersionIsFetchedAgain(): void
    {
        $this->setApiStub();
        ApiStub::stubResponses(['access_scopes']);

        $this->app['config']->set('shopify-app.api_scopes', 'read_products,write_products');

        $shop = factory($this->model)->create();
        $this->auth->login($shop);

        // Older versions cached every response, including errors
        Cache::put($this->scopesCacheKey($shop), [
            'errors' => false,
            'status' => 200,
            'body' => new ResponseAccess(json_decode(file_get_contents(__DIR__.'/../../fixtures/access_scopes_error.json'), true)),
        ], now()->addDay());

        $request = Request::create('/', 'GET', ['shop' => $shop->getDomain()->toNative()]);
        $result = (new VerifyScopesMiddleware())->handle($request, function () {
        });

        $this->assertNull($result);
        $this->assertEmpty(ApiStub::$stubFiles);

        // The cached error was replaced with the successful response
        $cached = Cache::get($this->scopesCacheKey($shop));
        $this->assertNull(data_get($cached['body']->toArray(), 'data.currentAppInstallation.userErrors'));
        $this->assertNotEmpty(data_get($cached['body']->toArray(), 'data.currentAppInstallation.accessScopes'));
    }

    protected function scopesCacheKey($shop): string
    {
        return "{$shop->getDomain()->toNative()}.currentScopes";
    }

    /**
     * Resolve api_scopes per shop: shop-a needs read_orders, every other shop matches the fixture.
     */
    protected function setPerShopScopesCallback(): void
    {
        $this->app['config']->set('shopify-app.config_api_callback', function (string $key, $configShop) {
            if ($key !== 'api_scopes') {
                return config("shopify-app.{$key}");
            }

            $domain = is_object($configShop) && method_exists($configShop, 'getDomain')
                ? $configShop->getDomain()->toNative()
                : (string) $configShop;

            return $domain === 'shop-a.myshopify.com'
                ? 'read_products,write_products,read_orders'
                : 'read_products,write_products';
        });
    }
}
