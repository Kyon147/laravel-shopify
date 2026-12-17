<?php

namespace Osiset\ShopifyApp\Test\Http\Middleware;

use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Route;
use Osiset\ShopifyApp\Exceptions\HttpException;
use Osiset\ShopifyApp\Exceptions\SignatureVerificationException;
use Osiset\ShopifyApp\Http\Middleware\VerifyShopify;
use Osiset\ShopifyApp\Objects\Values\SessionToken;
use Osiset\ShopifyApp\Test\TestCase;

class VerifyShopifyTest extends TestCase
{
    public function testHmacFail(): void
    {
        $this->expectException(SignatureVerificationException::class);

        // Setup request
        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            [
                'shop' => 'mystore123.myshopify.com',
                'hmac' => '9f4d79eb5ab1806c390b3dda0bfc7be714a92df165d878f22cf3cc8145249ca8',
                'timestamp' => 'oops',
                'code' => 'oops',
            ],
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            []
        );

        // Run the middleware
        $this->runMiddleware(VerifyShopify::class, $newRequest);
    }

    public function testHmacPassesOnBillingReturnToTokenRoute(): void
    {
        // App Bridge reloads the token page with Shopify signing the whole query, including the target
        $signed = [
            'embedded' => '1',
            'host' => 'YWRtaW4uc2hvcGlmeS5jb20vc3RvcmUvbXlzdG9yZTEyMw',
            'locale' => 'en',
            'shop' => 'mystore123.myshopify.com',
            'target' => '/billing/process/1?host=YWRtaW4uc2hvcGlmeS5jb20vc3RvcmUvbXlzdG9yZTEyMw&charge_id=111',
            'timestamp' => '1337178173',
        ];
        // Shopify escapes "%" and "&" inside values before signing
        $message = implode('&', array_map(
            fn ($key, $value) => $key.'='.strtr($value, ['%' => '%25', '&' => '%26']),
            array_keys($signed),
            $signed
        ));
        $hmac = hash_hmac('sha256', $message, $this->app['config']->get('shopify-app.api_secret'));

        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            array_merge($signed, ['hmac' => $hmac]),
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            ['REQUEST_URI' => '/authenticate/token']
        );

        $newRequest->setRouteResolver(fn () => Route::getRoutes()->getByName('authenticate.token'));

        // Run the middleware
        $result = $this->runMiddleware(VerifyShopify::class, $newRequest);
        $this->assertTrue($result[0]);
    }

    public function testHmacPassesWithEmptyQueryValue(): void
    {
        // Shopify signs an empty value as "foo="
        $signed = [
            'foo' => '',
            'shop' => 'mystore123.myshopify.com',
            'timestamp' => '1337178173',
        ];
        $hmac = hash_hmac('sha256', urldecode(http_build_query($signed)), $this->app['config']->get('shopify-app.api_secret'));

        // Setup request, as seen after ConvertEmptyStringsToNull has run
        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            array_merge($signed, ['foo' => null, 'hmac' => $hmac]),
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            ['REQUEST_URI' => '/authenticate']
        );

        $newRequest->setRouteResolver(fn () => Route::getRoutes()->getByName('authenticate'));

        // Run the middleware
        $result = $this->runMiddleware(VerifyShopify::class, $newRequest);
        $this->assertTrue($result[0]);
    }

    public function testSkipNamedAuthenticationRoute(): void
    {
        // Setup the request
        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            [],
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            ['REQUEST_URI' => '/authenticate']
        );

        $newRequest->setRouteResolver(fn () => Route::getRoutes()->getByName('authenticate'));

        // Run the middleware
        $result = $this->runMiddleware(VerifyShopify::class, $newRequest);
        $this->assertTrue($result[0]);
    }

    public function testMissingToken(): void
    {
        // Create a shop
        $shop = factory($this->model)->create(['name' => 'shop-name.myshopify.com']);

        // Setup the request
        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            ['shop' => $shop->name],
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            null
        );

        // Run the middleware
        $result = $this->runMiddleware(VerifyShopify::class, $newRequest);
        $this->assertFalse($result[0]);
    }

    public function testMissingTokenAjax(): void
    {
        $this->expectException(HttpException::class);

        // Create a shop
        $shop = factory($this->model)->create(['name' => 'shop-name.myshopify.com']);

        // Setup the request
        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            [],
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            [
                'HTTP_X-Requested-With' => 'XMLHttpRequest',
                'HTTP_X-Shop-Domain' => $shop->name,
            ]
        );

        // Run the middleware
        $result = $this->runMiddleware(VerifyShopify::class, $newRequest);
        $this->assertFalse($result[0]);
    }

    public function testTokenProcessingAndLoginShop(): void
    {
        // Create a shop that matches the token from buildToken
        factory($this->model)->create(['name' => 'shop-name.myshopify.com']);

        // Setup the request
        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            [],
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            [
                'HTTP_Authorization' => "Bearer {$this->buildToken()}",
                'HTTP_X-Requested-With' => 'XMLHttpRequest',
            ]
        );

        // Run the middleware
        $result = $this->runMiddleware(VerifyShopify::class, $newRequest);
        $this->assertTrue($result[0]);
    }

    public function testTokenProcessingAndNotInstalledShop(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionCode(Response::HTTP_FORBIDDEN);

        // Setup the request
        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            [
                'token' => $this->buildToken(),
                'shop' => 'non-existent.myshopify.com',
            ],
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            []
        );

        // Run the middleware
        $this->runMiddleware(VerifyShopify::class, $newRequest);
    }

    public function testTokenProcessingAndNotInstalledShopAjax(): void
    {
        $this->expectException(HttpException::class);

        // Setup the request
        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            [],
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            [
                'HTTP_Authorization' => "Bearer {$this->buildToken()}",
                'HTTP_X-Requested-With' => 'XMLHttpRequest',
            ]
        );

        // Run the middleware
        $result = $this->runMiddleware(VerifyShopify::class, $newRequest);
        $this->assertFalse($result);
    }

    public function testInvalidToken(): void
    {
        // Setup the request
        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            ['token' => $this->buildToken().'OOPS'],
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            []
        );

        // Run the middleware
        $result = $this->runMiddleware(VerifyShopify::class, $newRequest);
        $this->assertFalse($result[0]);
    }

    public function testInvalidTokenAjax(): void
    {
        $this->expectException(HttpException::class);

        // Setup the request
        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            [],
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            [
                'HTTP_Authorization' => "Bearer {$this->buildToken()}OOPS",
                'HTTP_X-Requested-With' => 'XMLHttpRequest',
            ]
        );

        // Run the middleware
        $result = $this->runMiddleware(VerifyShopify::class, $newRequest);
        $this->assertFalse($result[0]);
    }

    public function testExtensionTokenIsRejectedAjax(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage(SessionToken::EXCEPTION_INVALID);
        $this->expectExceptionCode(Response::HTTP_BAD_REQUEST);

        // An installed shop, and a validly signed checkout / customer account extension token for it
        factory($this->model)->create(['name' => 'shop-name.myshopify.com']);

        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            [],
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            [
                'HTTP_Authorization' => "Bearer {$this->buildExtensionToken()}",
                'HTTP_X-Requested-With' => 'XMLHttpRequest',
            ]
        );

        try {
            $this->runMiddleware(VerifyShopify::class, $newRequest);
        } finally {
            $this->assertTrue($this->app['auth']->guest());
        }
    }

    public function testExtensionTokenIsRejectedFromBrowser(): void
    {
        factory($this->model)->create(['name' => 'shop-name.myshopify.com']);

        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            ['token' => $this->buildExtensionToken()],
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            []
        );

        // Treated like any other invalid token: redirected to get a new one, never logged in
        $result = $this->runMiddleware(VerifyShopify::class, $newRequest);
        $this->assertFalse($result[0]);
        $this->assertTrue($this->app['auth']->guest());
    }

    public function testTokenProcessingAndMissMatchingShops(): void
    {
        // Create a shop that matches the token from buildToken
        factory($this->model)->create(['name' => 'shop-name.myshopify.com']);
        factory($this->model)->create(['name' => 'some-other-shop.myshopify.com']);

        // Setup the request
        $token = $this->buildToken();
        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            [],
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            [
                'HTTP_Authorization' => "Bearer {$token}",
                'HTTP_X-Requested-With' => 'XMLHttpRequest',
            ]
        );
        Request::swap($newRequest);

        // Run the middleware
        $result = $this->runMiddleware(VerifyShopify::class, $newRequest);
        $this->assertTrue($result[0]);

        // Run the middleware and change the shop
        $token = $this->buildToken(['dest' => 'https://some-other-shop.myshopify.com', 'iss' => 'https://some-other-shop.myshopify.com/admin']);
        $newRequest = $newRequest->duplicate(
            // Query Params
            [],
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            [
                'HTTP_Authorization' => "Bearer {$token}",
                'HTTP_X-Requested-With' => 'XMLHttpRequest',
            ]
        );

        $this->expectException(HttpException::class);
        $this->runMiddleware(VerifyShopify::class, $newRequest);
    }

    public function testNotNativeAppBridgeWithTokenProcessingAndLoginShop(): void
    {
        // Create a shop that matches the token from buildToken
        factory($this->model)->create(['name' => 'shop-name.myshopify.com']);
        $this->app['config']->set('shopify-app.frontend_type', 'SPA');

        // Setup the request
        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            [
                'shop' => 'shop-name.myshopify.com',
            ],
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            [
                'HTTP_Authorization' => "Bearer {$this->buildToken()}",
            ]
        );

        // Run the middleware
        $result = $this->runMiddleware(VerifyShopify::class, $newRequest);
        $this->assertTrue($result[0]);
    }

    public function testCorruptExpiringTokenStateTriggersInstallRedirect(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        // Shop with corrupt state: password present but refresh token deleted and access token expired
        factory($this->model)->create([
            'name' => 'shop-name.myshopify.com',
            'password' => 'shpat_expired_token',
            'shopify_offline_refresh_token' => null,
            'shopify_offline_access_token_expires_at' => Carbon::now()->subHours(2),
        ]);

        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            ['shop' => 'shop-name.myshopify.com'],
            null,
            null,
            null,
            null,
            null
        );

        $result = $this->runMiddleware(VerifyShopify::class, $newRequest);

        // Request must not pass through to the app
        $this->assertFalse($result[0]);

        // Should redirect to the install/OAuth route, not just to fetch a new App Bridge session token
        $this->assertStringContainsString('/authenticate', $result[1]->getTargetUrl());
        $this->assertStringNotContainsString('/authenticate/token', $result[1]->getTargetUrl());
    }

    public function testSpaApiRequestWithoutTokenReceivesInvalidTokenError(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage(SessionToken::EXCEPTION_INVALID);
        $this->expectExceptionCode(Response::HTTP_BAD_REQUEST);

        factory($this->model)->create(['name' => 'shop-name.myshopify.com']);
        $this->app['config']->set('shopify-app.frontend_type', 'SPA');

        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            query: [],
            server: [
                'HTTP_X-Shop-Domain' => 'shop-name.myshopify.com',
                'REQUEST_URI' => 'api/some/endpoint',
            ]
        );

        $this->runMiddleware(VerifyShopify::class, $newRequest);
    }

    public function testAccessingForbiddenMiddlewareRouteFromBrowserReceivedAccessError(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Access denied');
        $this->expectExceptionCode(Response::HTTP_FORBIDDEN);

        // Create a shop that matches the token from buildToken
        factory($this->model)->create(['name' => 'shop-name.myshopify.com']);
        $this->app['config']->set('shopify-app.frontend_engine', 'REACT');
        $this->app['config']->set('shopify-app.forbidden_web_middleware_groups', ['api']);
        $this->app['router']->get('/api/some/endpoint', fn () => true)->middleware(['api']);

        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            query: [
                'shop' => 'shop-name.myshopify.com',
            ],
            server: [
                'REQUEST_URI' => 'api/some/endpoint',
            ]
        );
        $route = Route::getRoutes()->match($newRequest);
        $newRequest->setRouteResolver(fn () => $route);

        $this->runMiddleware(VerifyShopify::class, $newRequest);
    }
}
