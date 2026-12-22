<?php

namespace Osiset\ShopifyApp\Services;

use Gnikyt\BasicShopifyAPI\Session;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Osiset\ShopifyApp\Contracts\ApiHelper as IApiHelper;
use Osiset\ShopifyApp\Contracts\Commands\Shop as IShopCommand;
use Osiset\ShopifyApp\Contracts\ShopModel;
use Osiset\ShopifyApp\Exceptions\ApiException;
use Osiset\ShopifyApp\Exceptions\OAuthTokenRefreshException;
use Osiset\ShopifyApp\Objects\Values\AccessToken;
use Osiset\ShopifyApp\Support\ApplicationOnlyOfflineAccess;
use Osiset\ShopifyApp\Util;

/**
 * Refreshes expiring offline access tokens before API use.
 */
class OfflineAccessTokenRefresher
{
    protected const HTTP_UNAUTHORIZED = 401;

    /**
     * The errors Shopify gives, with a 401, for a refresh token that is expired, revoked, replaced
     * or unknown. Its docs say `invalid_request`; a live request returned `invalid_grant`.
     *
     * @link https://shopify.dev/docs/apps/build/authentication-authorization/implement-token-exchange
     */
    protected const REJECTED_REFRESH_TOKEN_ERRORS = ['invalid_grant', 'invalid_request'];

    public function __construct(
        protected IApiHelper $apiHelper,
        protected IShopCommand $shopCommand,
        protected ?ApplicationOnlyOfflineAccessSynchronizer $applicationOnlySynchronizer = null,
    ) {
    }

    /**
     * Refresh the shop's offline access token if it is expired or near expiry.
     *
     * @param ShopModel  $shop
     * @param int|null   $renewalDays Override the refresh-token renewal window in days (defaults to config)
     *
     * @throws OAuthTokenRefreshException
     *
     * @return void
     */
    public function refreshIfNeeded(ShopModel $shop, ?int $renewalDays = null): void
    {
        if (! Util::getShopifyConfig('expiring_offline_tokens', $shop)) {
            return;
        }

        if (! $shop->hasOfflineAccess()) {
            return;
        }

        if (Util::shopIsExcludedFromOfflineTokenLifecycle($shop)) {
            return;
        }

        if (! $shop->hasExpiringOfflineAccess()) {
            return;
        }

        if (! $this->offlineTokenNeedsRefresh($shop, $renewalDays)) {
            return;
        }

        Cache::lock('shopify-offline-token:'.$shop->getId()->toNative(), 30)->block(10, function () use ($shop, $renewalDays) {
            $shop->refresh();

            if (! $this->offlineTokenNeedsRefresh($shop, $renewalDays)) {
                return;
            }

            if (ApplicationOnlyOfflineAccess::shopUses($shop)) {
                $this->applicationOnlySynchronizer()->syncOrFail($shop);

                $shop->refresh();

                return;
            }

            $encrypted = $shop->shopify_offline_refresh_token ?? '';
            if ($encrypted === '') {
                return;
            }

            try {
                $refreshPlain = Crypt::decryptString($encrypted);
            } catch (\Throwable $e) {
                throw new OAuthTokenRefreshException(
                    'Unable to decrypt offline refresh token.',
                    0,
                    $e
                );
            }

            $session = new Session(
                $shop->getDomain()->toNative(),
                $shop->getAccessToken()->toNative()
            );

            try {
                $data = $this->apiHelper->make($session)->refreshOfflineAccessToken($refreshPlain);
            } catch (ApiException $e) {
                if (! $this->refreshTokenWasRejected($e)) {
                    throw $e;
                }

                // Shopify never accepts this token again. Drop it so the shop is treated as needing
                // re-authentication (see hasCorruptExpiringTokenState) instead of failing every call.
                // Only the token that was rejected is dropped: an OAuth callback does not take this
                // lock, so a new pair may have been stored while the request was in flight.
                $cleared = $shop->newQueryWithoutScopes()
                    ->whereKey($shop->getKey())
                    ->where('shopify_offline_refresh_token', $encrypted)
                    ->update([
                        'shopify_offline_refresh_token' => null,
                        'shopify_offline_refresh_token_expires_at' => null,
                    ]);

                $shop->refresh();

                if ($cleared === 0) {
                    return;
                }

                Log::warning('Shopify rejected an offline refresh token; the shop must re-authenticate.', [
                    'shop' => $shop->getDomain()->toNative(),
                ]);

                // A refresh can start while the access token is still usable (inside the skew
                // window, or to renew the refresh token). The caller carries on with it.
                if (! $shop->hasCorruptExpiringTokenState()) {
                    return;
                }

                throw new OAuthTokenRefreshException(
                    'Shopify rejected the offline refresh token; the shop must re-authenticate.',
                    self::HTTP_UNAUTHORIZED,
                    $e
                );
            }

            $expiresIn = (int) ($data['expires_in'] ?? 0);
            $refreshExpiresIn = (int) ($data['refresh_token_expires_in'] ?? 0);
            $newRefresh = $data['refresh_token'] ?? null;

            if ($expiresIn <= 0 || $refreshExpiresIn <= 0 || empty($newRefresh)) {
                throw new OAuthTokenRefreshException('Invalid token refresh response from Shopify.');
            }

            $this->shopCommand->setAccessToken(
                $shop->getId(),
                AccessToken::fromNative($data['access_token']),
                $newRefresh,
                Carbon::now()->addSeconds($expiresIn),
                Carbon::now()->addSeconds($refreshExpiresIn)
            );

            $shop->refresh();
        });
    }

    /**
     * Whether the shop's offline access token is expired or within the refresh skew window.
     *
     * @param ShopModel $shop
     *
     * @return bool
     */
    public function offlineAccessTokenNeedsRefresh(ShopModel $shop): bool
    {
        if (! Util::getShopifyConfig('expiring_offline_tokens', $shop)) {
            return false;
        }

        if (! $shop->hasExpiringOfflineAccess()) {
            return false;
        }

        $expiresAt = $shop->shopify_offline_access_token_expires_at ?? null;
        if ($expiresAt === null) {
            return false;
        }

        $skew = (int) Util::getShopifyConfig('offline_access_token_refresh_skew_seconds', $shop);
        $expires = $expiresAt instanceof Carbon ? $expiresAt : Carbon::parse((string) $expiresAt);
        $threshold = $expires->copy()->subSeconds($skew);

        return Carbon::now()->greaterThanOrEqualTo($threshold);
    }

    /**
     * Whether the shop's offline refresh token expires within the renewal window.
     *
     * Already-expired refresh tokens return false because they cannot be renewed
     * via the refresh-token grant.
     *
     * @param ShopModel  $shop
     * @param int|null   $renewalDays Override the renewal window in days (defaults to config)
     *
     * @return bool
     */
    public function offlineRefreshTokenNeedsRenewal(ShopModel $shop, ?int $renewalDays = null): bool
    {
        if (! Util::getShopifyConfig('expiring_offline_tokens', $shop)) {
            return false;
        }

        if (! $shop->hasExpiringOfflineAccess()) {
            return false;
        }

        if (ApplicationOnlyOfflineAccess::shopUses($shop)) {
            return false;
        }

        $expiresAt = $shop->shopify_offline_refresh_token_expires_at ?? null;
        if ($expiresAt === null) {
            return false;
        }

        $days = $renewalDays ?? (int) Util::getShopifyConfig('offline_refresh_token_renewal_days', $shop);
        $expires = $expiresAt instanceof Carbon ? $expiresAt : Carbon::parse((string) $expiresAt);
        $now = Carbon::now();

        // Expired refresh tokens cannot be renewed via the refresh-token grant.
        if ($expires->lessThanOrEqualTo($now)) {
            return false;
        }

        $threshold = $now->copy()->addDays($days);

        return $threshold->greaterThanOrEqualTo($expires);
    }

    /**
     * Whether the shop's offline access or refresh token should be renewed.
     *
     * @param ShopModel  $shop
     * @param int|null   $renewalDays Override the refresh-token renewal window in days (defaults to config)
     *
     * @return bool
     */
    protected function offlineTokenNeedsRefresh(ShopModel $shop, ?int $renewalDays = null): bool
    {
        return $this->offlineAccessTokenNeedsRefresh($shop)
            || $this->offlineRefreshTokenNeedsRenewal($shop, $renewalDays);
    }

    /**
     * Whether Shopify refused the refresh token for good, as opposed to a failure worth retrying.
     *
     * The status matters as much as the error: Shopify answers a wrong client secret with
     * `invalid_request` too, as a 400. Clearing the token on that would force every shop to
     * re-authenticate over a configuration mistake.
     */
    protected function refreshTokenWasRejected(ApiException $e): bool
    {
        return $e->getCode() === self::HTTP_UNAUTHORIZED
            && in_array($e->getMessage(), self::REJECTED_REFRESH_TOKEN_ERRORS, true);
    }

    protected function applicationOnlySynchronizer(): ApplicationOnlyOfflineAccessSynchronizer
    {
        if ($this->applicationOnlySynchronizer === null) {
            $this->applicationOnlySynchronizer = app(ApplicationOnlyOfflineAccessSynchronizer::class);
        }

        return $this->applicationOnlySynchronizer;
    }
}
