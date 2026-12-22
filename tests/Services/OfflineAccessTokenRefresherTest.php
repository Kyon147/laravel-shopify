<?php

namespace Osiset\ShopifyApp\Test\Services;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mockery;
use Osiset\ShopifyApp\Contracts\ApiHelper as IApiHelper;
use Osiset\ShopifyApp\Contracts\Commands\Shop as IShopCommand;
use Osiset\ShopifyApp\Exceptions\ApiException;
use Osiset\ShopifyApp\Exceptions\OAuthTokenRefreshException;
use Osiset\ShopifyApp\Services\OfflineAccessTokenRefresher;
use Osiset\ShopifyApp\Test\Stubs\Api as ApiStub;
use Osiset\ShopifyApp\Test\TestCase;

class OfflineAccessTokenRefresherTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function testRefreshesExpiredOfflineAccessTokenBeforeApiHelper(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = factory($this->model)->create([
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_access_token_expires_at' => Carbon::now()->subMinutes(5),
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(60),
        ]);

        $this->setApiStub();
        ApiStub::stubResponses(['oauth_offline_refresh']);

        $shop->apiHelper();

        $shop->refresh();

        $this->assertSame('shpat_after_refresh', $shop->getAccessToken()->toNative());
        $this->assertSame(
            'shprt_after_refresh',
            Crypt::decryptString($shop->shopify_offline_refresh_token)
        );
    }

    public function testDoesNothingWhenFeatureDisabled(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', false);

        $shop = factory($this->model)->create([
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_access_token_expires_at' => Carbon::now()->subMinutes(5),
        ]);

        $this->setApiStub();
        ApiStub::stubResponses(['oauth_offline_refresh']);

        app(OfflineAccessTokenRefresher::class)->refreshIfNeeded($shop);

        $shop->refresh();

        $this->assertSame('shpat_old', $shop->getAccessToken()->toNative());
    }

    public function testSkipsNetworkWhenAccessTokenAlreadyFreshInsideLock(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = factory($this->model)->create([
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_access_token_expires_at' => Carbon::now()->subMinutes(5),
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(60),
        ]);

        $lock = Mockery::mock(Lock::class);
        $lock->shouldReceive('block')
            ->once()
            ->with(10, Mockery::on(function ($callback) use ($shop) {
                DB::table('users')
                    ->where('id', $shop->id)
                    ->update([
                        'shopify_offline_access_token_expires_at' => Carbon::now()->addHour()->format('Y-m-d H:i:s'),
                    ]);
                $callback();

                return true;
            }))
            ->andReturn(true);

        Cache::shouldReceive('lock')
            ->once()
            ->with('shopify-offline-token:'.$shop->id, 30)
            ->andReturn($lock);

        $this->setApiStub();
        ApiStub::stubResponses(['oauth_offline_refresh']);

        app(OfflineAccessTokenRefresher::class)->refreshIfNeeded($shop);

        $shop->refresh();
        $this->assertSame('shpat_old', $shop->getAccessToken()->toNative());
        $this->assertSame(['oauth_offline_refresh'], ApiStub::$stubFiles);
    }

    public function testReturnsEarlyWhenRefreshTokenClearedInsideLock(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = factory($this->model)->create([
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_access_token_expires_at' => Carbon::now()->subMinutes(5),
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(60),
        ]);

        $lock = Mockery::mock(Lock::class);
        $lock->shouldReceive('block')
            ->once()
            ->with(10, Mockery::on(function ($callback) use ($shop) {
                DB::table('users')
                    ->where('id', $shop->id)
                    ->update(['shopify_offline_refresh_token' => null]);
                $callback();

                return true;
            }))
            ->andReturn(true);

        Cache::shouldReceive('lock')
            ->once()
            ->with('shopify-offline-token:'.$shop->id, 30)
            ->andReturn($lock);

        $this->setApiStub();
        ApiStub::stubResponses(['oauth_offline_refresh']);

        app(OfflineAccessTokenRefresher::class)->refreshIfNeeded($shop);

        $shop->refresh();
        $this->assertSame('shpat_old', $shop->getAccessToken()->toNative());
        $this->assertSame(['oauth_offline_refresh'], ApiStub::$stubFiles);
    }

    public function testThrowsWhenRefreshTokenCannotBeDecrypted(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = factory($this->model)->create([
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => 'not-valid-encrypted-payload',
            'shopify_offline_access_token_expires_at' => Carbon::now()->subMinutes(5),
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(60),
        ]);

        $this->expectException(OAuthTokenRefreshException::class);
        $this->expectExceptionMessage('Unable to decrypt offline refresh token.');

        app(OfflineAccessTokenRefresher::class)->refreshIfNeeded($shop);
    }

    public function testThrowsWhenShopifyReturnsInvalidRefreshPayload(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = factory($this->model)->create([
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_access_token_expires_at' => Carbon::now()->subMinutes(5),
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(60),
        ]);

        $this->setApiStub();
        ApiStub::stubResponses(['oauth_offline_refresh_invalid']);

        $this->expectException(OAuthTokenRefreshException::class);
        $this->expectExceptionMessage('Invalid token refresh response from Shopify.');

        app(OfflineAccessTokenRefresher::class)->refreshIfNeeded($shop);
    }

    public function testRejectedRefreshTokenIsClearedSoTheShopReauthenticates(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = $this->shopWithExpiredAccessToken();

        $this->setApiStub();
        ApiStub::stubResponses(['oauth_offline_refresh_rejected']);
        $log = Log::spy();

        try {
            app(OfflineAccessTokenRefresher::class)->refreshIfNeeded($shop);
            $this->fail('A rejected refresh token must not pass silently.');
        } catch (OAuthTokenRefreshException $e) {
            $this->assertSame(401, $e->getCode());
        }

        $shop->refresh();

        $this->assertNull($shop->shopify_offline_refresh_token);
        $this->assertNull($shop->shopify_offline_refresh_token_expires_at);
        $this->assertSame('shpat_old', $shop->getAccessToken()->toNative());
        $this->assertTrue($shop->hasCorruptExpiringTokenState());

        // Every clear is logged, so a run of them (a configuration mistake, say) is visible.
        $log->shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context) => $context === ['shop' => $shop->getDomain()->toNative()]
        );
    }

    public function testTheDocumentedRejectionIsHandledLikeTheObservedOne(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = $this->shopWithExpiredAccessToken();

        // Shopify's docs give `invalid_request` for this 401; a live request returned `invalid_grant`.
        $this->setApiStub();
        ApiStub::stubResponses(['oauth_offline_refresh_rejected_as_documented']);

        try {
            app(OfflineAccessTokenRefresher::class)->refreshIfNeeded($shop);
            $this->fail('A rejected refresh token must not pass silently.');
        } catch (OAuthTokenRefreshException $e) {
            $this->assertSame(401, $e->getCode());
        }

        $this->assertNull($shop->refresh()->shopify_offline_refresh_token);
    }

    public function testRejectionWhileTheAccessTokenIsStillValidDoesNotFailTheCall(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);
        $this->app['config']->set('shopify-app.offline_refresh_token_renewal_days', 14);

        // The refresh is for the refresh token's renewal window; the access token has an hour left.
        $shop = factory($this->model)->create([
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_access_token_expires_at' => Carbon::now()->addHour(),
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(7),
        ]);

        $this->setApiStub();
        ApiStub::stubResponses(['oauth_offline_refresh_rejected']);
        $log = Log::spy();

        app(OfflineAccessTokenRefresher::class)->refreshIfNeeded($shop);

        $shop->refresh();

        $this->assertNull($shop->shopify_offline_refresh_token);
        $this->assertNull($shop->shopify_offline_refresh_token_expires_at);
        $this->assertSame('shpat_old', $shop->getAccessToken()->toNative());
        $this->assertFalse($shop->hasCorruptExpiringTokenState());

        $log->shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context) => $context === ['shop' => $shop->getDomain()->toNative()]
        );
    }

    public function testRejectedRefreshTokenIsNotPresentedAgain(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = $this->shopWithExpiredAccessToken();

        $this->setApiStub();
        ApiStub::stubResponses(['oauth_offline_refresh_rejected', 'oauth_offline_refresh']);

        try {
            $shop->apiHelper();
        } catch (OAuthTokenRefreshException $e) {
            // Expected on the first call.
        }

        // Neither a second refresh nor a legacy exchange of the expired token.
        $shop->resetApiClient();
        $shop->apiHelper();

        $this->assertSame(['oauth_offline_refresh'], ApiStub::$stubFiles);
    }

    public function testRejectionOfAnOldTokenKeepsAPairStoredInTheMeantime(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = $this->shopWithExpiredAccessToken();
        $replacement = Crypt::encryptString('shprt_from_oauth');

        // An OAuth callback stores a new pair while the refresh request is in flight.
        $apiHelper = Mockery::mock(IApiHelper::class);
        $apiHelper->shouldReceive('make')->andReturnSelf();
        $apiHelper->shouldReceive('refreshOfflineAccessToken')
            ->once()
            ->with('shprt_old')
            ->andReturnUsing(function () use ($shop, $replacement) {
                DB::table('users')->where('id', $shop->id)->update([
                    'password' => 'shpat_from_oauth',
                    'shopify_offline_refresh_token' => $replacement,
                    'shopify_offline_access_token_expires_at' => Carbon::now()->addHour()->format('Y-m-d H:i:s'),
                    'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(90)->format('Y-m-d H:i:s'),
                ]);

                throw new ApiException('invalid_request', 401);
            });

        (new OfflineAccessTokenRefresher($apiHelper, app(IShopCommand::class)))->refreshIfNeeded($shop);

        $this->assertSame('shpat_from_oauth', $shop->getAccessToken()->toNative());
        $this->assertSame($replacement, $shop->shopify_offline_refresh_token);
        $this->assertSame($replacement, DB::table('users')->where('id', $shop->id)->value('shopify_offline_refresh_token'));
    }

    public function testTransientRefreshFailureKeepsTheRefreshToken(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = $this->shopWithExpiredAccessToken();

        $this->setApiStub();
        ApiStub::stubResponses(['oauth_offline_refresh_unavailable']);

        try {
            app(OfflineAccessTokenRefresher::class)->refreshIfNeeded($shop);
            $this->fail('A failed refresh must not pass silently.');
        } catch (ApiException $e) {
            $this->assertSame(503, $e->getCode());
        }

        $shop->refresh();

        $this->assertSame('shprt_old', Crypt::decryptString($shop->shopify_offline_refresh_token));
    }

    public function testAnUnrelatedUnauthorizedResponseKeepsTheRefreshToken(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = $this->shopWithExpiredAccessToken();
        $before = $shop->only(['shopify_offline_refresh_token', 'shopify_offline_refresh_token_expires_at']);

        // A 401 alone is not enough: the error has to be one Shopify uses for a dead refresh token.
        $this->setApiStub();
        ApiStub::stubResponses(['oauth_offline_refresh_other_unauthorized']);

        try {
            app(OfflineAccessTokenRefresher::class)->refreshIfNeeded($shop);
            $this->fail('A failed refresh must not pass silently.');
        } catch (ApiException $e) {
            $this->assertSame(401, $e->getCode());
            $this->assertSame('unauthorized_client', $e->getMessage());
        }

        $this->assertEquals(
            $before,
            $shop->refresh()->only(['shopify_offline_refresh_token', 'shopify_offline_refresh_token_expires_at'])
        );
    }

    public function testRejectedClientSecretKeepsTheRefreshToken(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = $this->shopWithExpiredAccessToken();

        // As observed from Shopify: a wrong client secret is also `invalid_request`
        // ("Missing or invalid client secret"), but with a 400. Only the status tells them apart.
        $this->setApiStub();
        ApiStub::stubResponses(['oauth_offline_refresh_invalid_client_secret']);

        try {
            app(OfflineAccessTokenRefresher::class)->refreshIfNeeded($shop);
            $this->fail('A failed refresh must not pass silently.');
        } catch (ApiException $e) {
            $this->assertSame(400, $e->getCode());
            $this->assertSame('invalid_request', $e->getMessage());
        }

        $shop->refresh();

        $this->assertSame('shprt_old', Crypt::decryptString($shop->shopify_offline_refresh_token));
    }

    public function testOfflineAccessTokenNeedsRefreshFalseWhenExpiryMissing(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = factory($this->model)->create([
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_access_token_expires_at' => null,
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(60),
        ]);

        $this->assertFalse(app(OfflineAccessTokenRefresher::class)->offlineAccessTokenNeedsRefresh($shop));
    }

    public function testOfflineAccessTokenNeedsRefreshTrueWhenExpired(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = factory($this->model)->create([
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_access_token_expires_at' => Carbon::now()->subMinutes(5),
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(60),
        ]);

        $this->assertTrue(app(OfflineAccessTokenRefresher::class)->offlineAccessTokenNeedsRefresh($shop));
    }

    public function testOfflineAccessTokenNeedsRefreshFalseWhenStillFresh(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = factory($this->model)->create([
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_access_token_expires_at' => Carbon::now()->addHour(),
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(60),
        ]);

        $this->assertFalse(app(OfflineAccessTokenRefresher::class)->offlineAccessTokenNeedsRefresh($shop));
    }

    public function testOfflineRefreshTokenNeedsRenewalTrueWhenWithinWindow(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);
        $this->app['config']->set('shopify-app.offline_refresh_token_renewal_days', 14);

        $shop = factory($this->model)->create([
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_access_token_expires_at' => Carbon::now()->addHour(),
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(7),
        ]);

        $this->assertTrue(app(OfflineAccessTokenRefresher::class)->offlineRefreshTokenNeedsRenewal($shop));
    }

    public function testOfflineRefreshTokenNeedsRenewalFalseWhenOutsideWindow(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);
        $this->app['config']->set('shopify-app.offline_refresh_token_renewal_days', 14);

        $shop = factory($this->model)->create([
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_access_token_expires_at' => Carbon::now()->addHour(),
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(30),
        ]);

        $this->assertFalse(app(OfflineAccessTokenRefresher::class)->offlineRefreshTokenNeedsRenewal($shop));
    }

    public function testOfflineRefreshTokenNeedsRenewalFalseWhenAlreadyExpired(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);
        $this->app['config']->set('shopify-app.offline_refresh_token_renewal_days', 14);

        $shop = factory($this->model)->create([
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_access_token_expires_at' => Carbon::now()->addHour(),
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->subDay(),
        ]);

        $this->assertFalse(app(OfflineAccessTokenRefresher::class)->offlineRefreshTokenNeedsRenewal($shop));
    }

    public function testOfflineRefreshTokenNeedsRenewalFalseWhenFeatureDisabled(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', false);

        $shop = factory($this->model)->create([
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(7),
        ]);

        $this->assertFalse(app(OfflineAccessTokenRefresher::class)->offlineRefreshTokenNeedsRenewal($shop));
    }

    public function testRefreshIfNeededWhenOnlyRefreshTokenWithinWindow(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);
        $this->app['config']->set('shopify-app.offline_refresh_token_renewal_days', 14);

        $shop = factory($this->model)->create([
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_access_token_expires_at' => Carbon::now()->addHour(),
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(7),
        ]);

        $this->setApiStub();
        ApiStub::stubResponses(['oauth_offline_refresh']);

        app(OfflineAccessTokenRefresher::class)->refreshIfNeeded($shop);

        $shop->refresh();

        $this->assertSame('shpat_after_refresh', $shop->getAccessToken()->toNative());
        $this->assertSame(
            'shprt_after_refresh',
            Crypt::decryptString($shop->shopify_offline_refresh_token)
        );
    }

    public function testOfflineRefreshTokenNeedsRenewalHonorsRenewalDaysOverride(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);
        $this->app['config']->set('shopify-app.offline_refresh_token_renewal_days', 14);

        $shop = factory($this->model)->create([
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_access_token_expires_at' => Carbon::now()->addHour(),
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(20),
        ]);

        $refresher = app(OfflineAccessTokenRefresher::class);

        $this->assertFalse($refresher->offlineRefreshTokenNeedsRenewal($shop));
        $this->assertTrue($refresher->offlineRefreshTokenNeedsRenewal($shop, 30));
    }

    private function shopWithExpiredAccessToken()
    {
        return factory($this->model)->create([
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_access_token_expires_at' => Carbon::now()->subMinutes(5),
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(60),
        ]);
    }

    public function testDoesNotRefreshWhenPasswordEmpty(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);

        $shop = factory($this->model)->create([
            'password' => '',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_access_token_expires_at' => Carbon::now()->subMinutes(5),
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(7),
        ]);

        $this->setApiStub();
        ApiStub::stubResponses(['oauth_offline_refresh']);

        app(OfflineAccessTokenRefresher::class)->refreshIfNeeded($shop);

        $helper = $shop->apiHelper();

        $shop->refresh();

        $this->assertSame('', $shop->password);
        $this->assertSame(
            'shprt_old',
            Crypt::decryptString($shop->shopify_offline_refresh_token)
        );
        $this->assertNotNull($helper);
    }

    public function testDoesNotRefreshWhenShopIsExcluded(): void
    {
        $this->app['config']->set('shopify-app.expiring_offline_tokens', true);
        $this->app['config']->set('shopify-app.offline_token_excluded_shops', [
            'placeholder.myshopify.com',
        ]);

        $shop = factory($this->model)->create([
            'name' => 'placeholder.myshopify.com',
            'password' => 'shpat_old',
            'shopify_offline_refresh_token' => Crypt::encryptString('shprt_old'),
            'shopify_offline_access_token_expires_at' => Carbon::now()->subMinutes(5),
            'shopify_offline_refresh_token_expires_at' => Carbon::now()->addDays(7),
        ]);

        $this->setApiStub();
        ApiStub::stubResponses(['oauth_offline_refresh']);

        app(OfflineAccessTokenRefresher::class)->refreshIfNeeded($shop);

        $helper = $shop->apiHelper();

        $shop->refresh();

        $this->assertSame('shpat_old', $shop->getAccessToken()->toNative());
        $this->assertSame(
            'shprt_old',
            Crypt::decryptString($shop->shopify_offline_refresh_token)
        );
        $this->assertNotNull($helper);
    }
}
