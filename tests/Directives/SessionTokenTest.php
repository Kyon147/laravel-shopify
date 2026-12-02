<?php

namespace Osiset\ShopifyApp\Test\Directives;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Osiset\ShopifyApp\Directives\SessionToken;
use Osiset\ShopifyApp\Test\TestCase;

class SessionTokenTest extends TestCase
{
    public function testDirective(): void
    {
        $blade = resolve('blade.compiler');
        $result = $blade->compileString('{{ @sessionToken }}');

        $this->assertStringContainsString((new SessionToken())(), $result);
    }

    public function testCompiledViewUsesTheCurrentRequest(): void
    {
        $directory = sys_get_temp_dir().'/session-token-'.uniqid();
        mkdir($directory);
        file_put_contents($directory.'/form.blade.php', '<form>@sessionToken</form>');
        View::addLocation($directory);

        try {
            $this->app->instance('request', Request::create('/', 'GET', ['host' => 'aG9zdC1vbmU', 'shop' => 'one.myshopify.com']));
            $first = View::make('form')->render();

            $this->app->instance('request', Request::create('/', 'GET', ['host' => 'aG9zdC10d28', 'shop' => 'two.myshopify.com']));
            $second = View::make('form')->render();

            $this->assertStringContainsString('name="host" value="aG9zdC1vbmU"', $first);
            $this->assertStringContainsString('name="shop" value="one.myshopify.com"', $first);
            $this->assertStringContainsString('name="host" value="aG9zdC10d28"', $second);
            $this->assertStringContainsString('name="shop" value="two.myshopify.com"', $second);
            $this->assertStringNotContainsString('one.myshopify.com', $second);
        } finally {
            unlink($directory.'/form.blade.php');
            rmdir($directory);
        }
    }

    public function testValuesAreEscaped(): void
    {
        $this->app->instance('request', Request::create('/', 'GET', ['host' => '"><script>', 'shop' => 'a"b']));

        $html = $this->app['blade.compiler']->render('@sessionToken');

        $this->assertStringNotContainsString('"><script>', $html);
        $this->assertStringContainsString('value="&quot;&gt;&lt;script&gt;"', $html);
        $this->assertStringContainsString('value="a&quot;b"', $html);
    }
}
