<?php

namespace Osiset\ShopifyApp\Actions;

use Exception;
use Gnikyt\BasicShopifyAPI\Session;
use Illuminate\Support\Carbon;
use Osiset\ShopifyApp\Contracts\ApiHelper as IApiHelper;
use Osiset\ShopifyApp\Contracts\Commands\Shop as IShopCommand;
use Osiset\ShopifyApp\Contracts\Queries\Shop as IShopQuery;
use Osiset\ShopifyApp\Contracts\ShopModel as IShopModel;
use Osiset\ShopifyApp\Objects\Enums\AuthMode;
use Osiset\ShopifyApp\Objects\Enums\ThemeSupportLevel as ThemeSupportLevelEnum;
use Osiset\ShopifyApp\Objects\Values\AccessToken;
use Osiset\ShopifyApp\Objects\Values\NullAccessToken;
use Osiset\ShopifyApp\Objects\Values\ShopDomain;
use Osiset\ShopifyApp\Objects\Values\ThemeSupportLevel;
use Osiset\ShopifyApp\Util;

class InstallShop
{
    public function __construct(
        protected IShopQuery $shopQuery,
        protected IShopCommand $shopCommand,
        protected IApiHelper $apiHelper,
        protected VerifyThemeSupport $verifyThemeSupport
    ) {
    }

    public function __invoke(ShopDomain $shopDomain, ?string $code = null, ?string $idToken = null): array
    {
        $shop = $this->shopQuery->getByDomain($shopDomain, [], true);

        if ($shop === null) {
            $this->shopCommand->make($shopDomain, NullAccessToken::fromNative(null));
            $shop = $this->shopQuery->getByDomain($shopDomain);
        }

        $apiHelper = $this->apiHelper->make(new Session(
            $shop->getDomain()->toNative(),
            $shop->getAccessToken()->toNative()
        ));
        $grantMode = $shop->hasOfflineAccess()
            ? AuthMode::fromNative(Util::getShopifyConfig('api_grant_mode', $shop))
            : AuthMode::OFFLINE();

        if (empty($code) && empty($idToken)) {
            return $this->authRedirect($shop, $apiHelper, $grantMode);
        }

        try {
            if ($shop->trashed()) {
                $shop->restore();
            }

            // Get the data and set the access token
            $data = $idToken !== null
                ? $apiHelper->performOfflineTokenExchange($idToken)
                : $apiHelper->getAccessData($code, $grantMode);
            $this->persistShopifyOAuthTokens($shop, $data, $grantMode);

            $themeSupportLevel = $this->checkThemeSupport($shop);

            return [
                'completed' => true,
                'url' => null,
                'shop_id' => $shop->getId(),
                'theme_support_level' => $themeSupportLevel,
            ];
        } catch (Exception $e) {
            if ($idToken !== null) {
                // The token exchange failed, so send the merchant through OAuth instead.
                return $this->authRedirect($shop, $apiHelper, $grantMode);
            }

            return [
                'completed' => false,
                'url' => null,
                'shop_id' => null,
                'theme_support_level' => null,
            ];
        }
    }

    /**
     * Check the theme support level and store it on the shop, unless
     * `theme_support.enabled` is false. A failed check is not stored.
     *
     * @param IShopModel $shop
     *
     * @return int|null
     */
    protected function checkThemeSupport(IShopModel $shop): ?int
    {
        if (Util::getShopifyConfig('theme_support.enabled', $shop) === false) {
            return ThemeSupportLevelEnum::NONE;
        }

        try {
            $themeSupportLevel = call_user_func($this->verifyThemeSupport, $shop->getId());
            $this->shopCommand->setThemeSupportLevel($shop->getId(), ThemeSupportLevel::fromNative($themeSupportLevel));
        } catch (Exception $e) {
            return ThemeSupportLevelEnum::NONE;
        }

        return $themeSupportLevel;
    }

    /**
     * The result that sends the merchant through the OAuth authorization redirect.
     *
     * @param IShopModel $shop
     * @param IApiHelper $apiHelper
     * @param AuthMode   $grantMode
     *
     * @return array
     */
    protected function authRedirect(IShopModel $shop, IApiHelper $apiHelper, AuthMode $grantMode): array
    {
        return [
            'completed' => false,
            'url' => $apiHelper->buildAuthUrl($grantMode, Util::getShopifyConfig('api_scopes', $shop)),
            'shop_id' => $shop->getId(),
        ];
    }

    /**
     * Persist OAuth tokens and optional expiring-offline metadata.
     *
     * @param IShopModel $shop
     * @param mixed      $data
     * @param AuthMode   $grantMode
     *
     * @return void
     */
    protected function persistShopifyOAuthTokens(IShopModel $shop, $data, AuthMode $grantMode): void
    {
        $expiringEnabled = Util::getShopifyConfig('expiring_offline_tokens', $shop);
        $isOfflineGrant = $grantMode->isSame(AuthMode::OFFLINE());

        if ($expiringEnabled && $isOfflineGrant && isset($data['refresh_token'])) {
            $this->shopCommand->setAccessToken(
                $shop->getId(),
                AccessToken::fromNative($data['access_token']),
                $data['refresh_token'],
                Carbon::now()->addSeconds((int) $data['expires_in']),
                Carbon::now()->addSeconds((int) $data['refresh_token_expires_in'])
            );

            return;
        }

        $this->shopCommand->setAccessToken(
            $shop->getId(),
            AccessToken::fromNative($data['access_token'])
        );
    }
}
