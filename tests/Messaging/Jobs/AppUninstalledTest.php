<?php

namespace Osiset\ShopifyApp\Test\Messaging\Jobs;

use Illuminate\Support\Facades\Event;
use Mockery\MockInterface;
use Osiset\ShopifyApp\Contracts\Commands\Shop as IShopCommand;
use Osiset\ShopifyApp\Messaging\Events\AppUninstalledEvent;
use Osiset\ShopifyApp\Messaging\Jobs\AppUninstalledJob;
use Osiset\ShopifyApp\Objects\Enums\ChargeStatus;
use Osiset\ShopifyApp\Storage\Models\Charge;
use Osiset\ShopifyApp\Storage\Models\Plan;
use Osiset\ShopifyApp\Test\TestCase;
use Osiset\ShopifyApp\Util;

class AppUninstalledTest extends TestCase
{
    public function testJobSoftDeletesShopAndCharges(): void
    {
        // Create a plan
        $plan = factory(Util::getShopifyConfig('models.plan', Plan::class))->states('type_recurring')->create();

        // Create a shop attached to the plan
        $shop = factory($this->model)->create([
            'plan_id' => $plan->getId()->toNative(),
            'shopify_offline_refresh_token' => 'encrypted-placeholder',
            'shopify_offline_access_token_expires_at' => now()->addHour(),
        ]);

        // Create a charge for the shop and plan
        factory(Util::getShopifyConfig('models.charge', Charge::class))->states('type_recurring')->create([
            'plan_id' => $plan->getId()->toNative(),
            'user_id' => $shop->getId()->toNative(),
            'status' => ChargeStatus::ACTIVE()->toNative(),
        ]);

        // Ensure shop is not trashed, and has charges
        $this->assertFalse($shop->trashed());
        $this->assertTrue($shop->hasCharges());
        $this->assertNotNull($shop->plan);
        $this->assertNotEmpty($shop->password);

        Event::fake();
        // Run the job
        AppUninstalledJob::dispatchSync(
            $shop->getDomain()->toNative(),
            json_decode(file_get_contents(__DIR__.'/../../fixtures/app_uninstalled.json'))
        );

        // Refresh both models to see the changes
        $shop->refresh();

        // Confirm job worked...
        $this->assertTrue($shop->trashed());
        $this->assertFalse($shop->hasCharges());
        $this->assertNull($shop->plan);
        $this->assertEmpty($shop->password);
        $this->assertNull($shop->shopify_offline_refresh_token);
        $this->assertNull($shop->shopify_offline_access_token_expires_at);
        Event::assertDispatched(AppUninstalledEvent::class);
    }

    public function testJobDoesNotDispatchEventWhenShopWasAlreadySoftDeleted(): void
    {
        $shop = factory($this->model)->create();

        // A duplicate uninstall webhook soft deleted the shop after this job looked it up
        $this->mock(IShopCommand::class, function (MockInterface $mock): void {
            $mock->shouldReceive('clean')->andReturn(true);
            $mock->shouldReceive('setAsFreemium')->andReturn(true);
            $mock->shouldReceive('softDelete')->once()->andReturn(false);
        });

        Event::fake();
        AppUninstalledJob::dispatchSync(
            $shop->getDomain()->toNative(),
            json_decode(file_get_contents(__DIR__.'/../../fixtures/app_uninstalled.json'))
        );

        Event::assertNotDispatched(AppUninstalledEvent::class);
    }
}
