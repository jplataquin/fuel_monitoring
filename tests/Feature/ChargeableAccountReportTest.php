<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetType;
use App\Models\ChargeableAccount;
use App\Models\FuelOrder;
use App\Models\SubAccount;
use App\Models\SubAccountBudget;
use App\Models\User;
use App\Models\UtilizationEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChargeableAccountReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Asset $asset;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'administrator']);

        $assetType = AssetType::create(['name' => 'Truck']);
        $this->asset = Asset::create([
            'fleet_no' => 'T-500',
            'asset_type_id' => $assetType->id,
            'fuel_factor_km' => 2.0,
            'fuel_factor_hr' => 1.0,
            'tank_capacity' => 150,
        ]);
    }

    public function test_running_account_requires_and_uses_provided_dates(): void
    {
        $account = ChargeableAccount::create([
            'name' => 'Running Project',
            'classification' => 'Running',
            'status' => 'Active',
        ]);

        $subAccount = SubAccount::create([
            'chargeable_account_id' => $account->id,
            'name' => 'Sub 1',
        ]);

        // Fuel order created in June
        $orderInJune = FuelOrder::create([
            'asset_id' => $this->asset->id,
            'status' => 'DONE',
            'actual_quantity' => 100,
        ]);
        $orderInJune->created_at = '2026-06-15 10:00:00';
        $orderInJune->save();

        UtilizationEntry::create([
            'asset_id' => $this->asset->id,
            'date' => '2026-06-15',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'chargeable_account_id' => $account->id,
            'sub_account_id' => $subAccount->id,
            'fuel_order_id' => $orderInJune->id,
            'calculation_type' => 'Timeframe',
            'driver_operator_name' => 'Operator',
            'reference' => 'REF-01',
            'particulars' => 'Job task',
        ]);

        // Fuel order created in July
        $orderInJuly = FuelOrder::create([
            'asset_id' => $this->asset->id,
            'status' => 'DONE',
            'actual_quantity' => 50,
        ]);
        $orderInJuly->created_at = '2026-07-15 10:00:00';
        $orderInJuly->save();

        UtilizationEntry::create([
            'asset_id' => $this->asset->id,
            'date' => '2026-07-15',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'chargeable_account_id' => $account->id,
            'sub_account_id' => $subAccount->id,
            'fuel_order_id' => $orderInJuly->id,
            'calculation_type' => 'Timeframe',
            'driver_operator_name' => 'Operator',
            'reference' => 'REF-02',
            'particulars' => 'Job task',
        ]);

        // Request report for June
        $response = $this->actingAs($this->admin)->get(route('reports.chargeable-accounts', [
            'account_id' => $account->id,
            'date_from' => '2026-06-01',
            'date_to' => '2026-06-30',
        ]));

        $response->assertStatus(200);
        $response->assertViewHas('accountSummaries');

        $summaries = $response->viewData('accountSummaries');
        $this->assertCount(1, $summaries);

        // Prorated June quantity is 100
        $this->assertEquals(100.0, $summaries['Running Project']['actual_fuel']);
    }

    public function test_scoped_account_automatically_filters_by_scoped_dates(): void
    {
        // Account scoped to July
        $account = ChargeableAccount::create([
            'name' => 'July Scoped Project',
            'classification' => 'Scoped',
            'start_date' => '2026-07-01',
            'end_date' => '2026-07-31',
            'status' => 'Active',
        ]);

        $subAccount = SubAccount::create([
            'chargeable_account_id' => $account->id,
            'name' => 'Sub July',
        ]);

        // Fuel order created in June (should be ignored by report because account scope is July)
        $orderInJune = FuelOrder::create([
            'asset_id' => $this->asset->id,
            'status' => 'DONE',
            'actual_quantity' => 100,
        ]);
        $orderInJune->created_at = '2026-06-15 10:00:00';
        $orderInJune->save();

        UtilizationEntry::create([
            'asset_id' => $this->asset->id,
            'date' => '2026-06-15',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'chargeable_account_id' => $account->id,
            'sub_account_id' => $subAccount->id,
            'fuel_order_id' => $orderInJune->id,
            'calculation_type' => 'Timeframe',
            'driver_operator_name' => 'Operator',
            'reference' => 'REF-01',
            'particulars' => 'Job task',
        ]);

        // Fuel order created in July (should be included in report)
        $orderInJuly = FuelOrder::create([
            'asset_id' => $this->asset->id,
            'status' => 'DONE',
            'actual_quantity' => 80,
        ]);
        $orderInJuly->created_at = '2026-07-15 10:00:00';
        $orderInJuly->save();

        UtilizationEntry::create([
            'asset_id' => $this->asset->id,
            'date' => '2026-07-15',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'chargeable_account_id' => $account->id,
            'sub_account_id' => $subAccount->id,
            'fuel_order_id' => $orderInJuly->id,
            'calculation_type' => 'Timeframe',
            'driver_operator_name' => 'Operator',
            'reference' => 'REF-02',
            'particulars' => 'Job task',
        ]);

        // Request report without specifying any dates (simulate hidden JS fields being empty)
        $response = $this->actingAs($this->admin)->get(route('reports.chargeable-accounts', [
            'account_id' => $account->id,
        ]));

        $response->assertStatus(200);
        $response->assertViewHas('accountSummaries');

        $summaries = $response->viewData('accountSummaries');
        $this->assertCount(1, $summaries);

        // It should automatically filter and only include July data (80 L), ignoring June data
        $this->assertEquals(80.0, $summaries['July Scoped Project']['actual_fuel']);
    }

    public function test_report_displays_total_actu_and_calculates_rem_as_budget_minus_total_actu(): void
    {
        $account = ChargeableAccount::create([
            'name' => 'Mining Account',
            'classification' => 'Running',
            'status' => 'Active',
        ]);

        $subAccount = SubAccount::create([
            'chargeable_account_id' => $account->id,
            'name' => 'Excavation',
        ]);

        SubAccountBudget::create([
            'sub_account_id' => $subAccount->id,
            'budget_quantity' => 500,
            'status' => 'Approved',
            'created_by' => $this->admin->id,
        ]);

        // Asset fuel_factor_hr is 1.0. 200 hours * 1.0 = 200 L calculated.
        // Pump actual quantity is 180 L.
        $order = FuelOrder::create([
            'asset_id' => $this->asset->id,
            'status' => 'DONE',
            'actual_quantity' => 180,
            'calculated_quantity' => 200,
        ]);
        $order->created_at = '2026-08-10 10:00:00';
        $order->save();

        UtilizationEntry::create([
            'asset_id' => $this->asset->id,
            'date' => '2026-08-10',
            'start_time' => '08:00',
            'start_hour_reading' => 100,
            'end_hour_reading' => 300,
            'fuel_factor_hr' => 1.0,
            'chargeable_account_id' => $account->id,
            'sub_account_id' => $subAccount->id,
            'fuel_order_id' => $order->id,
            'calculation_type' => 'Hour',
            'driver_operator_name' => 'Operator',
            'reference' => 'REF-10',
            'particulars' => 'Mining',
        ]);

        $response = $this->actingAs($this->admin)->get(route('reports.chargeable-accounts', [
            'account_id' => $account->id,
            'date_from' => '2026-08-01',
            'date_to' => '2026-08-31',
        ]));

        $response->assertStatus(200);
        $response->assertSee('Total Actu.');
        // Total Calc: 200.00 L
        $response->assertSee('200.00 L');
        // Total Actu: 180.00 L
        $response->assertSee('180.00 L');
        // Total Budget: 500.00 L
        $response->assertSee('500.00 L');
        // Remaining: 500 - 180 = 320.00 L (NOT 500 - 200 = 300.00 L)
        $response->assertSee('320.00 L');
        $response->assertDontSee('300.00 L');

        // Check Involved Assets table
        $response->assertViewHas('involvedAssets');
        $response->assertSee('Assets Involved (1)');
        $response->assertSee('T-500');
        $response->assertSee('Truck');

        // Check Involved Fuel Orders table
        $response->assertViewHas('involvedFuelOrders');
        $response->assertSee('Fuel Orders Involved (1)');
        $response->assertSee('#'.str_pad($order->id, 5, '0', STR_PAD_LEFT));

        // Verify print view as well
        $printResponse = $this->actingAs($this->admin)->get(route('reports.chargeable-accounts', [
            'account_id' => $account->id,
            'date_from' => '2026-08-01',
            'date_to' => '2026-08-31',
            'print' => 1,
        ]));

        $printResponse->assertStatus(200);
        $printResponse->assertSee('Total Actu');
        $printResponse->assertSee('180.00');
        $printResponse->assertSee('320.00');
        $printResponse->assertSee('Assets Involved (1)');
        $printResponse->assertSee('T-500');
        $printResponse->assertSee('Fuel Orders Involved (1)');
    }

    public function test_report_includes_direct_fuel_orders_in_summary_and_fuel_orders_table(): void
    {
        $account = ChargeableAccount::create([
            'name' => 'Direct Generator Account',
            'classification' => 'Running',
            'status' => 'Active',
        ]);

        $subAccount = SubAccount::create([
            'chargeable_account_id' => $account->id,
            'name' => 'Generator 1',
        ]);

        SubAccountBudget::create([
            'sub_account_id' => $subAccount->id,
            'budget_quantity' => 1000,
            'status' => 'Approved',
            'created_by' => $this->admin->id,
        ]);

        // Direct fuel order (no asset_id)
        $directOrder = FuelOrder::create([
            'asset_id' => null,
            'chargeable_account_id' => $account->id,
            'sub_account_id' => $subAccount->id,
            'status' => 'DONE',
            'actual_quantity' => 250,
            'calculated_quantity' => 250,
        ]);
        $directOrder->created_at = '2026-09-15 11:00:00';
        $directOrder->save();

        $response = $this->actingAs($this->admin)->get(route('reports.chargeable-accounts', [
            'account_id' => $account->id,
            'date_from' => '2026-09-01',
            'date_to' => '2026-09-30',
        ]));

        $response->assertStatus(200);
        $response->assertSee('250.00 L'); // Actual fuel
        $response->assertSee('750.00 L'); // Remaining: 1000 - 250 = 750

        // Check Fuel Orders Involved table contains Direct Order
        $response->assertSee('Fuel Orders Involved (1)');
        $response->assertSee('Direct Order');
        $response->assertSee('#'.str_pad($directOrder->id, 5, '0', STR_PAD_LEFT));
    }
}
