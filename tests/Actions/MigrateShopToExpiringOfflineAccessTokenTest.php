<?php

namespace Osiset\ShopifyApp\Test\Actions;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Osiset\ShopifyApp\Actions\MigrateShopToExpiringOfflineAccessToken;
use Osiset\ShopifyApp\Test\Stubs\Api as ApiStub;
use Osiset\ShopifyApp\Test\TestCase;

class MigrateShopToExpiringOfflineAccessTokenTest extends TestCase
{
    public function testMigratesShopWithLegacyOfflineToken(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = factory($this->model)->create([
            'password' => 'shpat_legacy_token',
            'shopify_offline_refresh_token' => null,
        ]);

        $this->setApiStub();
        ApiStub::stubResponses(['access_token_expiring']);

        $result = $this->app->make(MigrateShopToExpiringOfflineAccessToken::class)($shop);

        $this->assertTrue($result['migrated']);
        $this->assertFalse($result['skipped']);
        $this->assertNull($result['error']);

        $shop->refresh();
        $this->assertSame('shpat_expiring_test_token', $shop->getAccessToken()->toNative());
        $this->assertNotNull($shop->shopify_offline_refresh_token);
        $this->assertSame(
            'shprt_expiring_test_refresh',
            Crypt::decryptString($shop->shopify_offline_refresh_token)
        );
    }

    public function testSkipsWhenAlreadyOnExpiringTokens(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = factory($this->model)->create([
            'password' => 'shpat_token',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_existing'),
        ]);

        $result = $this->app->make(MigrateShopToExpiringOfflineAccessToken::class)($shop);

        $this->assertFalse($result['migrated']);
        $this->assertTrue($result['skipped']);
        $this->assertSame(MigrateShopToExpiringOfflineAccessToken::REASON_ALREADY_EXPIRING, $result['reason']);
    }

    public function testSkipsWhenFeatureDisabled(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', false);

        $shop = factory($this->model)->create(['password' => 'shpat_token']);

        $result = $this->app->make(MigrateShopToExpiringOfflineAccessToken::class)($shop);

        $this->assertTrue($result['skipped']);
        $this->assertSame(MigrateShopToExpiringOfflineAccessToken::REASON_FEATURE_DISABLED, $result['reason']);
    }

    public function testSkipsWhenTheShopNeedsToReauthenticate(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = factory($this->model)->create([
            'password' => 'shpat_expired',
            'shopify_offline_refresh_token' => null,
            'shopify_offline_access_token_expires_at' => Carbon::now()->subHour(),
        ]);

        $this->setApiStub();
        ApiStub::stubResponses(['oauth_offline_refresh']);

        $result = app(MigrateShopToExpiringOfflineAccessToken::class)($shop);

        $this->assertTrue($result['skipped']);
        $this->assertSame(MigrateShopToExpiringOfflineAccessToken::REASON_REAUTH_REQUIRED, $result['reason']);
        $this->assertSame(['oauth_offline_refresh'], ApiStub::$stubFiles);
    }

    public function testSkipsWhenAStaleModelHidesThatTheShopNeedsToReauthenticate(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        // Loaded while the shop still looked like a legacy one.
        $shop = factory($this->model)->create([
            'password' => 'shpat_legacy',
            'shopify_offline_refresh_token' => null,
            'shopify_offline_access_token_expires_at' => null,
        ]);

        DB::table('users')->where('id', $shop->id)->update([
            'password' => 'shpat_expired',
            'shopify_offline_access_token_expires_at' => Carbon::now()->subHour()->format('Y-m-d H:i:s'),
        ]);

        $this->setApiStub();
        ApiStub::stubResponses(['oauth_offline_refresh']);

        $result = app(MigrateShopToExpiringOfflineAccessToken::class)($shop);

        $this->assertTrue($result['skipped']);
        $this->assertSame(MigrateShopToExpiringOfflineAccessToken::REASON_REAUTH_REQUIRED, $result['reason']);
        $this->assertSame(['oauth_offline_refresh'], ApiStub::$stubFiles);
    }

    public function testSkipsWhenPasswordEmpty(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = factory($this->model)->create([
            'password' => '',
            'shopify_offline_refresh_token' => null,
        ]);

        $this->setApiStub();
        ApiStub::stubResponses(['access_token_expiring']);

        $result = $this->app->make(MigrateShopToExpiringOfflineAccessToken::class)($shop);

        $this->assertFalse($result['migrated']);
        $this->assertTrue($result['skipped']);
        $this->assertSame(MigrateShopToExpiringOfflineAccessToken::REASON_NO_OFFLINE_TOKEN, $result['reason']);

        $shop->refresh();
        $this->assertSame('', $shop->password);
        $this->assertNull($shop->shopify_offline_refresh_token);
    }

    public function testSkipsWhenShopIsExcluded(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);
        $this->app['config']->set('shopify-app.offline_token_excluded_shops', [
            'placeholder.myshopify.com',
        ]);

        $shop = factory($this->model)->create([
            'name' => 'placeholder.myshopify.com',
            'password' => 'shpat_legacy_token',
            'shopify_offline_refresh_token' => null,
        ]);

        $this->setApiStub();
        ApiStub::stubResponses(['access_token_expiring']);

        $result = $this->app->make(MigrateShopToExpiringOfflineAccessToken::class)($shop);

        $this->assertFalse($result['migrated']);
        $this->assertTrue($result['skipped']);
        $this->assertSame(MigrateShopToExpiringOfflineAccessToken::REASON_EXCLUDED, $result['reason']);

        $shop->refresh();
        $this->assertSame('shpat_legacy_token', $shop->getAccessToken()->toNative());
        $this->assertNull($shop->shopify_offline_refresh_token);
    }
}
