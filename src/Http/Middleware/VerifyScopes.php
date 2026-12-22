<?php

namespace Osiset\ShopifyApp\Http\Middleware;

use Closure;
use Gnikyt\BasicShopifyAPI\ResponseAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, Log, Redirect};
use Osiset\ShopifyApp\Contracts\ShopModel;
use Osiset\ShopifyApp\Util;

class VerifyScopes
{
    private const CURRENT_SCOPES_CACHE_KEY = 'currentScopes';

    /**
     * Handle an incoming request.
     *
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        /** @var ?ShopModel */
        $shop = auth()->user();

        if ($shop) {
            $response = $this->currentScopes($shop);

            if ($response['hasErrors']) {
                return $next($request);
            }

            $hasMissingScopes = filled(
                array_diff(
                    explode(',', Util::getShopifyConfig('api_scopes', $shop)),
                    $response['result']
                )
            );

            if ($hasMissingScopes) {
                Cache::forget($this->cacheKey($shop->getDomain()->toNative()));

                return Redirect::route(Util::getShopifyConfig('route_names.authenticate'), [
                    'shop' => $shop->getDomain()->toNative(),
                    'host' => $request->get('host'),
                    'locale' => $request->get('locale'),
                ]);
            }
        }

        return $next($request);
    }

    /**
     * Fetches the current Shopify app access scopes.
     *
     * Only successful responses are cached. Shopify errors can be temporary (rate limits,
     * outages), so an error is never cached and the next request asks Shopify again.
     *
     * @return array{hasErrors: bool, result: string[]}
     */
    private function currentScopes(ShopModel $shop): array
    {
        $cacheKey = $this->cacheKey($shop->getDomain()->toNative());

        /** @var array{errors: mixed, status: ?int, body: mixed}|null $response */
        $response = Cache::get($cacheKey);

        // Older versions cached every response, so a cached error is fetched again too
        if ($response === null || $this->responseHasErrors($response)) {
            $response = $shop->api()->graph('{
                currentAppInstallation {
                    accessScopes {
                        handle
                    }
                }
            }');

            if ($this->responseHasErrors($response)) {
                Cache::forget($cacheKey);

                Log::error('Fetch current app installation access scopes error: '.json_encode($this->responseErrors($response)));

                return [
                    'hasErrors' => true,
                    'result' => [],
                ];
            }

            Cache::put($cacheKey, $response, now()->addDay());
        }

        return [
            'hasErrors' => false,
            'result' => array_column(
                data_get($response['body'], 'data.currentAppInstallation.accessScopes')->toArray(),
                'handle'
            ),
        ];
    }

    /**
     * Did the access scopes request fail?
     *
     * Covers a failed HTTP request (no body), GraphQL errors in `errors`, and `userErrors`.
     *
     * @param array{errors: mixed, status: ?int, body: mixed} $response
     */
    private function responseHasErrors(array $response): bool
    {
        return (bool) $response['errors']
            || ! $response['body'] instanceof ResponseAccess
            || filled(data_get($response['body']->toArray(), 'data.currentAppInstallation.userErrors'))
            || ! data_get($response['body'], 'data.currentAppInstallation.accessScopes') instanceof ResponseAccess;
    }

    /**
     * The errors from a failed access scopes request, for logging.
     *
     * @param array{errors: mixed, status: ?int, body: mixed} $response
     */
    private function responseErrors(array $response): array
    {
        $body = $response['body'];

        return [
            'status' => $response['status'] ?? null,
            'errors' => $response['errors'] === true ? null : $response['errors'],
            'userErrors' => $body instanceof ResponseAccess
                ? data_get($body->toArray(), 'data.currentAppInstallation.userErrors')
                : null,
            // A failed HTTP request has the error body (or nothing) here instead of a response
            'body' => $body instanceof ResponseAccess ? null : $body,
        ];
    }

    private function cacheKey(string $shopDomain): string
    {
        return sprintf("{$shopDomain}.%s", self::CURRENT_SCOPES_CACHE_KEY);
    }
}
