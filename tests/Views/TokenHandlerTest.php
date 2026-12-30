<?php

namespace Osiset\ShopifyApp\Test\Views;

use Illuminate\Support\Facades\View;
use Osiset\ShopifyApp\Test\TestCase;

class TokenHandlerTest extends TestCase
{
    public function testLivewireRequestsKeepTheirOwnContentType(): void
    {
        $html = View::make('shopify-app::partials.token_handler')->render();

        $this->assertStringContainsString("options.headers['Authorization']", $html);
        // Livewire sends this header itself. A second one makes Chrome join both values.
        $this->assertStringNotContainsStringIgnoringCase('content-type', $html);
    }
}
