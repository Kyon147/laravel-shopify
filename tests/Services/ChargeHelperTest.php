<?php

namespace Osiset\ShopifyApp\Test\Services;

use Gnikyt\BasicShopifyAPI\ResponseAccess;
use Illuminate\Foundation\Application;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use Osiset\ShopifyApp\Objects\Enums\ChargeStatus;
use Osiset\ShopifyApp\Objects\Transfers\PlanDetails;
use Osiset\ShopifyApp\Services\ChargeHelper;
use Osiset\ShopifyApp\Storage\Models\Charge;
use Osiset\ShopifyApp\Storage\Models\Plan;
use Osiset\ShopifyApp\Test\Stubs\Api as ApiStub;
use Osiset\ShopifyApp\Test\TestCase;
use Osiset\ShopifyApp\Util;

class ChargeHelperTest extends TestCase
{
    /**
     * @var \Osiset\ShopifyApp\Services\ChargeHelper
     */
    protected $chargeHelper;

    public function setUp(): void
    {
        parent::setUp();

        $this->chargeHelper = $this->app->make(ChargeHelper::class);
    }

    public function testUseAndGetCharge(): void
    {
        // Seed
        $seed = $this->seedData();
        $this->chargeHelper->useCharge($seed['charge']->getReference());

        $this->assertSame(
            $seed['charge']->id,
            $this->chargeHelper->getCharge()->id
        );
    }

    public function testRetrieveCharge(): void
    {
        // Seed
        $seed = $this->seedData();
        $this->chargeHelper->useCharge($seed['charge']->getReference());

        // Response stubbing
        $this->setApiStub();
        ApiStub::stubResponses(['get_application_charge']);

        $data = $this->chargeHelper->retrieve($seed['shop']);
        $this->assertInstanceOf(ResponseAccess::class, $data);
        $this->assertSame('accepted', $data['status']);
    }

    public function testTrial(): void
    {
        // Seed
        $seed = $this->seedData([
            'trial_days' => 7,
            'trial_ends_on' => $this->now->today()->addDays(7)->format('Y-m-d'),
        ]);
        $this->chargeHelper->useCharge($seed['charge']->getReference());

        $this->assertTrue($this->chargeHelper->isActiveTrial());
        $this->assertSame(7, $this->chargeHelper->remainingTrialDays());
        $this->assertSame(0, $this->chargeHelper->remainingTrialDaysFromCancel());
        $this->assertFalse($this->chargeHelper->hasExpired());
        $this->assertSame(0, $this->chargeHelper->usedTrialDays());
    }

    public function testNonTrial(): void
    {
        // Seed
        $seed = $this->seedData([
            'trial_days' => 0,
        ]);
        $this->chargeHelper->useCharge($seed['charge']->getReference());

        $this->assertFalse($this->chargeHelper->isActiveTrial());
        $this->assertNull($this->chargeHelper->remainingTrialDays());
        $this->assertNull($this->chargeHelper->remainingTrialDaysFromCancel());
        $this->assertFalse($this->chargeHelper->hasExpired());
        $this->assertNull($this->chargeHelper->usedTrialDays());
    }

    public function testTrialCancelled(): void
    {
        // Seed
        $seed = $this->seedData([
            'status' => ChargeStatus::CANCELLED()->toNative(),
            'trial_days' => 7,
            'trial_ends_on' => '2020-01-10',
            'cancelled_on' => '2020-01-05',
            'expires_on' => '2020-01-11',
        ]);
        $this->chargeHelper->useCharge($seed['charge']->getReference());

        $this->assertFalse($this->chargeHelper->isActiveTrial());
        $this->assertSame(4, $this->chargeHelper->remainingTrialDaysFromCancel());
        $this->assertNull($this->chargeHelper->pastDaysForPeriod());
        $this->assertTrue($this->chargeHelper->hasExpired());
        $this->assertSame(0, $this->chargeHelper->remainingDaysForPeriod());
    }

    public function testTrialCancelledOnTheDayOfInstallUsesADay(): void
    {
        $seed = $this->seedData([
            'status' => ChargeStatus::CANCELLED()->toNative(),
            'trial_days' => 3,
            'activated_on' => '2024-06-12',
            'trial_ends_on' => '2024-06-15',
            'cancelled_on' => '2024-06-12',
        ]);
        $this->chargeHelper->useCharge($seed['charge']->getReference());

        $this->assertSame(2, $this->chargeHelper->remainingTrialDaysFromCancel());
    }

    public function testRepeatedSameDayReinstallsUseUpTheTrial(): void
    {
        $trialDays = 3;
        $day = Carbon::parse('2024-06-12');
        $seen = [];

        while ($trialDays > 0 && count($seen) < 10) {
            $seed = $this->seedData([
                'charge_id' => 20000 + count($seen),
                'status' => ChargeStatus::CANCELLED()->toNative(),
                'trial_days' => $trialDays,
                'activated_on' => $day->format('Y-m-d'),
                'trial_ends_on' => $day->copy()->addDays($trialDays)->format('Y-m-d'),
                'cancelled_on' => $day->format('Y-m-d'),
            ]);
            $this->chargeHelper->useCharge($seed['charge']->getReference());

            $trialDays = $this->chargeHelper->remainingTrialDaysFromCancel();
            $seen[] = $trialDays;
            $day->addDay();
        }

        $this->assertSame([2, 1, 0], $seen);
    }

    public function testTrialCancelledOnTheLastDayLeavesNothing(): void
    {
        $seed = $this->seedData([
            'status' => ChargeStatus::CANCELLED()->toNative(),
            'trial_days' => 7,
            'trial_ends_on' => '2020-01-10',
            'cancelled_on' => '2020-01-09',
        ]);
        $this->chargeHelper->useCharge($seed['charge']->getReference());

        $this->assertSame(0, $this->chargeHelper->remainingTrialDaysFromCancel());
    }

    public function testBeginEndPeriod(): void
    {
        // Seed
        $seed = $this->seedData();
        $this->chargeHelper->useCharge($seed['charge']->getReference());

        $this->assertSame(
            $this->now->today()->format('Y-m-d'),
            $this->chargeHelper->periodBeginDate()
        );
        $this->assertSame(
            $this->now->today()->addDays(30)->format('Y-m-d'),
            $this->chargeHelper->periodEndDate()
        );
        $this->assertSame(30, $this->chargeHelper->remainingDaysForPeriod());
        $this->assertSame(0, $this->chargeHelper->pastDaysForPeriod());
    }

    public function testChargeForPlan(): void
    {
        // Seed
        $seed = $this->seedData();

        $this->assertInstanceOf(
            Util::getShopifyConfig('models.charge', Charge::class),
            $this->chargeHelper->chargeForPlan($seed['plan']->getId(), $seed['shop'])
        );
    }

    public function testDetails(): void
    {
        // Seed (trial)
        $seed = $this->seedData();
        $hostValue = base64_encode('cool-shop-example.myshopify.com/admin');
        $result = $this->chargeHelper->details($seed['plan'], $seed['shop'], $hostValue);
        $this->assertInstanceOf(PlanDetails::class, $result);
        $this->assertTrue(Str::contains($result->returnUrl, '&host='.urlencode($hostValue)));



        // Seed (no trial)
        $hostValue = base64_encode('example.myshopify.com/admin');
        $seed = $this->seedData([], ['trial_days' => 0]);
        $result = $this->chargeHelper->details($seed['plan'], $seed['shop'], $hostValue);
        $this->assertInstanceOf(PlanDetails::class, $result);
        $this->assertTrue(Str::contains($result->returnUrl, '&host='.urlencode($hostValue)));
    }

    public function testDetails2(): void
    {
        // Create a plan
        $plan = factory(Util::getShopifyConfig('models.plan', Plan::class))->states('type_recurring')->create([
            'trial_days' => 7,
        ]);

        // Create the shop with the plan attached
        $shop = factory($this->model)->create([
            'plan_id' => $plan->getId()->toNative(),
        ]);
        $hostValue = base64_encode($shop->getDomain()->toNative().'/admin');
        $result = $this->chargeHelper->details($plan, $shop, $hostValue);
        $this->assertInstanceOf(PlanDetails::class, $result);
        $this->assertTrue(Str::contains($result->returnUrl, '&host='.urlencode($hostValue)));
    }

    public function testDetailsReturnUrlWithoutAPrefix(): void
    {
        $seed = $this->seedData([], [], 'recurring');
        $result = $this->chargeHelper->details($seed['plan'], $seed['shop'], 'aG9zdA');

        $this->assertSame($this->returnUrl('https://localhost/billing/process', $seed), $result->returnUrl);
    }

    #[DefineEnvironment('usePrefix')]
    public function testDetailsReturnUrlIncludesThePrefix(): void
    {
        $seed = $this->seedData([], [], 'recurring');
        $result = $this->chargeHelper->details($seed['plan'], $seed['shop'], 'aG9zdA');

        $this->assertSame($this->returnUrl('https://localhost/shopify-app/billing/process', $seed), $result->returnUrl);
    }

    #[DefineEnvironment('usePrefix')]
    public function testDetailsReturnUrlKeepsACustomBillingRedirectAsSet(): void
    {
        $seed = $this->seedData([], [], 'recurring');

        $redirects = [
            '/shopify-billing/process' => 'https://localhost/shopify-billing/process',
            '/shopify-app/billing/process' => 'https://localhost/shopify-app/billing/process',
        ];

        foreach ($redirects as $redirect => $expected) {
            $this->app['config']->set('shopify-app.billing_redirect', $redirect);
            $result = $this->chargeHelper->details($seed['plan'], $seed['shop'], 'aG9zdA');

            $this->assertSame($this->returnUrl($expected, $seed), $result->returnUrl);
        }

        // A full URL is used as it is
        $this->app['config']->set('shopify-app.billing_redirect', 'https://billing.example.com/process');
        $result = $this->chargeHelper->details($seed['plan'], $seed['shop'], 'aG9zdA');

        $this->assertSame('https://billing.example.com/process?'.http_build_query([
            'shop' => $seed['shop']->getDomain()->toNative(),
            'host' => 'aG9zdA',
        ]), $result->returnUrl);
    }

    #[DefineEnvironment('usePrefixWithManualBillingProcess')]
    public function testDetailsReturnUrlKeepsTheDefaultWhenTheAppRegistersBillingProcess(): void
    {
        // The app registers its own billing process route, outside the package's prefix
        Route::get('/billing/process/{plan}', fn () => '')->name('billing.process');
        Route::getRoutes()->refreshNameLookups();

        $seed = $this->seedData([], [], 'recurring');
        $result = $this->chargeHelper->details($seed['plan'], $seed['shop'], 'aG9zdA');

        $this->assertSame($this->returnUrl('https://localhost/billing/process', $seed), $result->returnUrl);
    }

    protected function usePrefix(Application $app): void
    {
        $app['config']->set('shopify-app.prefix', 'shopify-app');
    }

    protected function usePrefixWithManualBillingProcess(Application $app): void
    {
        $this->usePrefix($app);
        $app['config']->set('shopify-app.manual_routes', 'billing.process');
    }

    protected function returnUrl(string $path, array $seed): string
    {
        return $path.'/'.$seed['plan']->getId()->toNative().'?'.http_build_query([
            'shop' => $seed['shop']->getDomain()->toNative(),
            'host' => 'aG9zdA',
        ]);
    }

    protected function seedData($extraCharge = [], $extraPlan = [], $type = 'onetime'): array
    {
        // Create a plan
        $plan = factory(Util::getShopifyConfig('models.plan', Plan::class))->states("type_{$type}")->create(
            array_merge(
                ['trial_days' => 7],
                $extraPlan
            )
        );

        // Create the shop with the plan attached
        $shop = factory($this->model)->create([
            'plan_id' => $plan->getId()->toNative(),
        ]);

        // Create a charge for the plan and shop
        $charge = factory(Util::getShopifyConfig('models.charge', Charge::class))->states("type_{$type}")->create(
            array_merge(
                [
                    'charge_id' => 12345,
                    'plan_id' => $plan->getId()->toNative(),
                    'user_id' => $shop->getId()->toNative(),
                ],
                $extraCharge
            )
        );

        return [
            'plan' => $plan,
            'shop' => $shop,
            'charge' => $charge,
        ];
    }
}
