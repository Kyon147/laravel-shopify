<?php

namespace Osiset\ShopifyApp\Directives;

/**
 * Provides a Blade directive for session tokens.
 */
class SessionToken
{
    /**
     * Output for the directive.
     *
     * The host and shop are read when the view renders, not when it compiles,
     * so a compiled view never carries the values of the request that compiled it.
     *
     * @return string
     */
    public function __invoke(): string
    {
        return '<input type="hidden" class="session-token" name="token" value="" /><input type="hidden" name="host" value="<?php echo e(request(\'host\')); ?>"><input type="hidden" name="shop" value="<?php echo e(request(\'shop\')); ?>">';
    }
}
