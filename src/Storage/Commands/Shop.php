<?php

namespace Osiset\ShopifyApp\Storage\Commands;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Osiset\ShopifyApp\Contracts\Commands\Shop as ShopCommand;
use Osiset\ShopifyApp\Contracts\Objects\Values\AccessToken as AccessTokenValue;
use Osiset\ShopifyApp\Contracts\Objects\Values\PlanId as PlanIdValue;
use Osiset\ShopifyApp\Contracts\Objects\Values\ShopDomain as ShopDomainValue;
use Osiset\ShopifyApp\Contracts\Objects\Values\ShopId as ShopIdValue;
use Osiset\ShopifyApp\Contracts\Objects\Values\ThemeSupportLevel as ThemeSupportLevelValue;
use Osiset\ShopifyApp\Contracts\Queries\Shop as ShopQuery;
use Osiset\ShopifyApp\Contracts\ShopModel;
use Osiset\ShopifyApp\Util;

/**
 * Represents the commands for shops.
 */
class Shop implements ShopCommand
{
    /**
     * The shop model (configurable).
     *
     * @var ShopModel
     */
    protected $model;

    /**
     * The querier.
     *
     * @var ShopQuery
     */
    protected $query;

    /**
     * Init for shop command.
     */
    public function __construct(ShopQuery $query)
    {
        $this->query = $query;
        $this->model = Util::getShopifyConfig('user_model');
    }

    /**
     * {@inheritdoc}
     */
    public function make(ShopDomainValue $domain, AccessTokenValue $token): ShopIdValue
    {
        $model = $this->model;
        $shop = new $model();
        $shop->name = $domain->toNative();
        $shop->password = $token->isNull() ? '' : $token->toNative();
        $shop->email = "shop@{$domain->toNative()}";
        $shop->save();

        return $shop->getId();
    }

    /**
     * {@inheritdoc}
     */
    public function setToPlan(ShopIdValue $shopId, PlanIdValue $planId): bool
    {
        $shop = $this->getShop($shopId);
        $shop->plan_id = $planId->toNative();
        $shop->shopify_freemium = false;

        return $shop->save();
    }

    /**
     * {@inheritdoc}
     */
    public function setAccessToken(
        ShopIdValue $shopId,
        AccessTokenValue $token,
        ?string $offlineRefreshTokenPlain = null,
        $offlineAccessTokenExpiresAt = null,
        $offlineRefreshTokenExpiresAt = null
    ): bool {
        $shop = $this->getShop($shopId);
        $shop->password = $token->toNative();
        $shop->password_updated_at = Carbon::now();

        if ($offlineRefreshTokenPlain !== null
            && $offlineAccessTokenExpiresAt !== null
            && $offlineRefreshTokenExpiresAt !== null
        ) {
            $shop->shopify_offline_refresh_token = Crypt::encryptString($offlineRefreshTokenPlain);
            $shop->shopify_offline_access_token_expires_at = $offlineAccessTokenExpiresAt;
            $shop->shopify_offline_refresh_token_expires_at = $offlineRefreshTokenExpiresAt;
        } else {
            $shop->shopify_offline_refresh_token = null;
            $shop->shopify_offline_access_token_expires_at = null;
            $shop->shopify_offline_refresh_token_expires_at = null;
        }

        return $shop->save();
    }

    /**
     * {@inheritdoc}
     */
    public function setThemeSupportLevel(ShopIdValue $shopId, ThemeSupportLevelValue $themeSupportLevel): bool
    {
        $shop = $this->getShop($shopId);
        $shop->theme_support_level = $themeSupportLevel->toNative();

        return $shop->save();
    }

    /**
     * {@inheritdoc}
     */
    public function clean(ShopIdValue $shopId): bool
    {
        $shop = $this->getShop($shopId);
        $shop->password = '';
        $shop->shopify_offline_refresh_token = null;
        $shop->shopify_offline_access_token_expires_at = null;
        $shop->shopify_offline_refresh_token_expires_at = null;
        $shop->plan_id = null;

        return $shop->save();
    }

    /**
     * {@inheritdoc}
     */
    public function softDelete(ShopIdValue $shopId): bool
    {
        $shop = $this->getShop($shopId);
        if ($shop === null) {
            // Already soft deleted (e.g. by a duplicate uninstall webhook) or never existed.
            return false;
        }

        $shop->charges()->delete();

        return $shop->delete();
    }

    /**
     * {@inheritdoc}
     */
    public function restore(ShopIdValue $shopId): bool
    {
        $shop = $this->getShop($shopId, true);
        if ($shop === null) {
            return false;
        }

        $shop->charges()->restore();

        return $shop->restore();
    }

    /**
     * {@inheritdoc}
     */
    public function setAsFreemium(ShopIdValue $shopId): bool
    {
        $shop = $this->getShop($shopId);
        $this->setAsFreemiumByRef($shop);

        return $shop->save();
    }

    /**
     * {@inheritdoc}
     */
    public function setNamespace(ShopIdValue $shopId, string $namespace): bool
    {
        $shop = $this->getShop($shopId);
        $this->setNamespaceByRef($shop, $namespace);

        return $shop->save();
    }

    /**
     * Sets a shop as freemium.
     *
     * @param ShopModel $shop The shop model (reference).
     *
     * @return void
     */
    public function setAsFreemiumByRef(ShopModel &$shop): void
    {
        $shop->shopify_freemium = true;
    }

    /**
     * Sets a shop namespace.
     *
     * @param ShopModel $shop      The shop model (reference).
     * @param string    $namespace The namespace.
     *
     * @return void
     */
    public function setNamespaceByRef(ShopModel &$shop, string $namespace): void
    {
        $shop->shopify_namespace = $namespace;
    }

    /**
     * Helper to get the shop.
     *
     * @param ShopIdValue $shopId      The shop's ID.
     * @param bool        $withTrashed Include trashed shops?
     *
     * @return ShopModel|null
     */
    protected function getShop(ShopIdValue $shopId, bool $withTrashed = false): ?ShopModel
    {
        return $this->query->getById($shopId, [], $withTrashed);
    }
}
