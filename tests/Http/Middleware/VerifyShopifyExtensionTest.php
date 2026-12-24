<?php

namespace Osiset\ShopifyApp\Test\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Osiset\ShopifyApp\Http\Middleware\VerifyShopifyExtension;
use Osiset\ShopifyApp\Objects\Values\SessionToken;
use Osiset\ShopifyApp\Test\TestCase;

class VerifyShopifyExtensionTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        // A route meant only for the merchant, inside the embedded admin
        Route::middleware(['web', 'verify.shopify'])->get('/merchant-only', function () {
            return response()->json(['logged_in_as' => Auth::user()?->getDomain()->toNative()]);
        });

        // A route a checkout or customer account extension calls
        Route::middleware('verify.shopify.extension')->get('/extension', function (Request $request) {
            /** @var SessionToken $token */
            $token = $request->attributes->get(VerifyShopifyExtension::TOKEN_ATTRIBUTE);

            return response()->json([
                'shop' => $token->getShopDomain()->toNative(),
                'customer' => $token->getSubject(),
                'guest' => Auth::guest(),
            ]);
        });
    }

    public function testExtensionTokenCannotAuthenticateAsMerchant(): void
    {
        factory($this->model)->create(['name' => 'shop-name.myshopify.com']);

        $this->getJson('/merchant-only', ['Authorization' => "Bearer {$this->buildExtensionToken()}"])
            ->assertStatus(400)
            ->assertJsonMissing(['logged_in_as' => 'shop-name.myshopify.com']);

        $this->assertTrue(Auth::guest());
    }

    public function testAdminTokenStillAuthenticatesAsMerchant(): void
    {
        factory($this->model)->create(['name' => 'shop-name.myshopify.com']);

        $this->getJson('/merchant-only', ['Authorization' => "Bearer {$this->buildToken()}"])
            ->assertOk()
            ->assertJson(['logged_in_as' => 'shop-name.myshopify.com']);
    }

    public function testExtensionRouteAcceptsExtensionTokenWithoutLoggingIn(): void
    {
        factory($this->model)->create(['name' => 'shop-name.myshopify.com']);

        $this->getJson('/extension', ['Authorization' => "Bearer {$this->buildExtensionToken()}"])
            ->assertOk()
            ->assertJson([
                'shop' => 'shop-name.myshopify.com',
                'customer' => 'gid://shopify/Customer/123456789',
                'guest' => true,
            ]);
    }

    public function testExtensionRouteRejectsAdminToken(): void
    {
        factory($this->model)->create(['name' => 'shop-name.myshopify.com']);

        $this->getJson('/extension', ['Authorization' => "Bearer {$this->buildToken()}"])
            ->assertStatus(400);
    }

    public function testExtensionRouteRejectsMissingToken(): void
    {
        $this->getJson('/extension')->assertStatus(400);
    }

    public function testExtensionRouteRejectsTokenSignedWithAnotherSecret(): void
    {
        factory($this->model)->create(['name' => 'shop-name.myshopify.com']);

        $secret = $this->app['config']->get('shopify-app.api_secret');
        $this->app['config']->set('shopify-app.api_secret', 'not-the-app-secret');
        $token = $this->buildExtensionToken();
        $this->app['config']->set('shopify-app.api_secret', $secret);

        $this->getJson('/extension', ['Authorization' => "Bearer {$token}"])->assertStatus(400);
    }

    public function testExtensionRouteRejectsTokenForAnotherApp(): void
    {
        factory($this->model)->create(['name' => 'shop-name.myshopify.com']);

        $token = $this->buildExtensionToken(['aud' => 'another-apps-client-id']);

        $this->getJson('/extension', ['Authorization' => "Bearer {$token}"])->assertStatus(400);
    }

    public function testMalformedClaimsAreRejected(): void
    {
        $token = $this->buildToken(['exp' => '1798088857']);
        $this->getJson('/merchant-only', ['Authorization' => "Bearer {$token}"])->assertStatus(400);

        $token = $this->buildExtensionToken(['dest' => ['shop-name.myshopify.com']]);
        $this->getJson('/extension', ['Authorization' => "Bearer {$token}"])->assertStatus(400);
    }

    public function testExtensionRouteRejectsExpiredToken(): void
    {
        factory($this->model)->create(['name' => 'shop-name.myshopify.com']);

        $token = $this->buildExtensionToken(['exp' => $this->now->subMinute()->unix()]);

        $this->getJson('/extension', ['Authorization' => "Bearer {$token}"])->assertStatus(403);
    }

    public function testExtensionRouteRejectsShopThatIsNotInstalled(): void
    {
        $this->getJson('/extension', ['Authorization' => "Bearer {$this->buildExtensionToken()}"])
            ->assertStatus(403);
    }

    public function testExtensionRouteRejectsUninstalledShop(): void
    {
        $shop = factory($this->model)->create(['name' => 'shop-name.myshopify.com']);
        $shop->delete();

        $this->getJson('/extension', ['Authorization' => "Bearer {$this->buildExtensionToken()}"])
            ->assertStatus(403);
    }
}
