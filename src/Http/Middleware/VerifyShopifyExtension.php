<?php

namespace Osiset\ShopifyApp\Http\Middleware;

use Assert\Assert;
use Assert\AssertionFailedException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Osiset\ShopifyApp\Contracts\Queries\Shop as IShopQuery;
use Osiset\ShopifyApp\Exceptions\HttpException;
use Osiset\ShopifyApp\Objects\Values\SessionToken;

/**
 * Verifies session tokens from checkout and customer account UI extensions.
 *
 * These tokens are issued to buyers, not to the merchant, so this middleware never logs
 * in as the shop. It only confirms the token is valid for an installed shop and exposes
 * the verified token to the route. Routes using it must only do what a buyer is allowed to do.
 */
class VerifyShopifyExtension
{
    /**
     * The request attribute holding the verified extension session token.
     *
     * @var string
     */
    public const TOKEN_ATTRIBUTE = 'shopify_extension_token';

    /**
     * The shop querier.
     *
     * @var IShopQuery
     */
    protected $shopQuery;

    /**
     * Constructor.
     *
     * @param IShopQuery $shopQuery The shop querier.
     *
     * @return void
     */
    public function __construct(IShopQuery $shopQuery)
    {
        $this->shopQuery = $shopQuery;
    }

    /**
     * Handle an incoming request.
     *
     * @param Request $request The request object.
     * @param Closure $next    The next action.
     *
     * @throws HttpException If the token is missing, invalid, expired or the shop is not installed.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $tokenSource = $request->bearerToken();
        if (!is_string($tokenSource) || $tokenSource === '') {
            throw new HttpException(SessionToken::EXCEPTION_INVALID, Response::HTTP_BAD_REQUEST);
        }

        try {
            $token = SessionToken::fromNative($tokenSource);

            // Admin session tokens belong on verify.shopify routes
            Assert::that($token->isFromExtension())->true(SessionToken::EXCEPTION_INVALID);
        } catch (AssertionFailedException $e) {
            $isExpired = $e->getMessage() === SessionToken::EXCEPTION_EXPIRED;

            throw new HttpException(
                $e->getMessage(),
                $isExpired ? Response::HTTP_FORBIDDEN : Response::HTTP_BAD_REQUEST
            );
        }

        $shop = $this->shopQuery->getByDomain($token->getShopDomain());
        if (!$shop || $shop->getAccessToken()->isEmpty() || $shop->hasCorruptExpiringTokenState()) {
            throw new HttpException('Shop is not installed or missing data.', Response::HTTP_FORBIDDEN);
        }

        $request->attributes->set(self::TOKEN_ATTRIBUTE, $token);

        return $next($request);
    }
}
