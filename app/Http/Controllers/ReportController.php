<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\ChargeableAccount;
use App\Models\FuelOrder;
use App\Models\SubAccountBudget;
use App\Models\SubAccountOffset;
use App\Models\UtilizationEntry;
use App\Traits\DashboardDataTrait;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    use DashboardDataTrait;

    public function assetUtilization(Request $request)
    {
        $assets = Asset::with('assetType')->orderBy('fleet_no')->get();

        $query = UtilizationEntry::with(['asset', 'chargeableAccount', 'subAccount', 'fuelOrder'])
            ->whereHas('fuelOrder', function ($q) {
                $q->where('status', 'DONE');
            });

        $assetId = $request->input('asset_id');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');

        if ($assetId) {
            $query->where('asset_id', $assetId);
        }

        if ($dateFrom) {
            $query->whereDate('date', '>=', $dateFrom);
        }

        if ($dateTo) {
            $query->whereDate('date', '<=', $dateTo);
        }

        $entries = collect();
        if ($assetId || $dateFrom || $dateTo) {
            $entries = $query->orderBy('date', 'asc')
                ->get()
                ->sortBy(function ($entry) {
                    return $entry->asset->fleet_no ?? '';
                })
                ->groupBy('fuel_order_id');
        }

        $isPrint = $request->boolean('print');
        $view = $isPrint ? 'reports.print.asset-utilization' : 'reports.asset-utilization';

        return view($view, compact('assets', 'entries', 'assetId', 'dateFrom', 'dateTo', 'isPrint'));
    }

    public function fuelOrdersSummary(Request $request)
    {
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $assetId = $request->input('asset_id');
        $isPrint = $request->boolean('print');

        $query = FuelOrder::with('asset.assetType')
            ->where('status', 'DONE')
            ->orderBy('created_at', 'asc'); // Order ASC for chart timeline

        if ($dateFrom) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        if ($assetId) {
            $query->where('asset_id', $assetId);
        }

        $fuelOrders = collect();
        if ($dateFrom || $dateTo || $assetId) {
            $fuelOrders = $query->get();
        }

        // Prepare chart data
        $chartData = [
            'labels' => [],
            'actual' => [],
            'say' => [],
            'trend' => [],
        ];

        if ($fuelOrders->isNotEmpty()) {
            $dailyConsumption = [];
            $dailySayConsumption = [];

            // Group by date to get actual and say consumption
            foreach ($fuelOrders as $order) {
                $dateString = Carbon::parse($order->created_at)->format('Y-m-d');
                if (! isset($dailyConsumption[$dateString])) {
                    $dailyConsumption[$dateString] = 0;
                    $dailySayConsumption[$dateString] = 0;
                }
                $dailyConsumption[$dateString] += $order->actual_quantity;
                $dailySayConsumption[$dateString] += $order->say_quantity;
            }

            ksort($dailyConsumption); // Ensure chronological order
            ksort($dailySayConsumption);

            $labels = array_keys($dailyConsumption);
            $actualData = array_values($dailyConsumption);
            $sayData = array_values($dailySayConsumption);

            // Calculate a simple trend line (Linear Regression)
            $n = count($actualData);
            $sumX = 0;
            $sumY = 0;
            $sumXY = 0;
            $sumXX = 0;

            for ($i = 0; $i < $n; $i++) {
                $sumX += $i;
                $sumY += $actualData[$i];
                $sumXY += ($i * $actualData[$i]);
                $sumXX += ($i * $i);
            }

            $slope = 0;
            $intercept = 0;

            if ($n > 1 && ($n * $sumXX - $sumX * $sumX) > 0) {
                $slope = ($n * $sumXY - $sumX * $sumY) / ($n * $sumXX - $sumX * $sumX);
                $intercept = ($sumY - $slope * $sumX) / $n;
            } elseif ($n > 0) {
                $intercept = $sumY / $n;
            }

            $trendData = [];
            for ($i = 0; $i < $n; $i++) {
                $trendData[] = round($slope * $i + $intercept, 2);
            }

            // Project into the future (e.g., next 3 days)
            if ($n > 0) {
                $lastDate = Carbon::parse(end($labels));
                for ($j = 1; $j <= 3; $j++) {
                    $nextDate = $lastDate->copy()->addDays($j)->format('Y-m-d');
                    $labels[] = $nextDate;
                    $actualData[] = null; // No actual data yet
                    $sayData[] = null; // No say data yet
                    $trendData[] = round($slope * ($n - 1 + $j) + $intercept, 2);
                }
            }

            // Format labels for display
            foreach ($labels as &$label) {
                $label = Carbon::parse($label)->format('M d');
            }

            $chartData = [
                'labels' => $labels,
                'actual' => $actualData,
                'say' => $sayData,
                'trend' => $trendData,
            ];
        }

        // Order by asset fleet_no as requested
        $fuelOrders = $fuelOrders->sortBy(function ($order) {
            return $order->asset->fleet_no ?? '';
        })->values();

        $assets = Asset::orderBy('fleet_no')->get();

        $view = $isPrint ? 'reports.print.fuel-orders-summary' : 'reports.fuel-orders-summary';

        return view($view, compact('fuelOrders', 'dateFrom', 'dateTo', 'assetId', 'assets', 'chartData', 'isPrint'));
    }

    public function chargeableAccountSummary(Request $request)
    {
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $accountId = $request->input('account_id');
        $isPrint = $request->boolean('print');

        if ($accountId) {
            $selectedAccount = ChargeableAccount::find($accountId);
            if ($selectedAccount && $selectedAccount->classification === 'Scoped') {
                $dateFrom = $selectedAccount->start_date ? $selectedAccount->start_date->format('Y-m-d') : null;
                $dateTo = $selectedAccount->end_date ? $selectedAccount->end_date->format('Y-m-d') : null;
            }
        }

        $query = FuelOrder::with(['utilizationEntries.chargeableAccount', 'utilizationEntries.subAccount', 'asset.assetType', 'utilizationEntries.asset.assetType'])
            ->where('status', 'DONE')
            ->orderBy('created_at', 'desc');

        if ($dateFrom) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        if ($accountId) {
            $query->whereHas('utilizationEntries', function ($q) use ($accountId) {
                $q->where('chargeable_account_id', $accountId);
            });
        }

        $fuelOrders = collect();
        if ($dateFrom || $dateTo || $accountId) {
            $fuelOrders = $query->get();
        }

        $accountSummaries = [];
        $involvedAssets = [];
        $involvedFuelOrders = [];

        foreach ($fuelOrders as $order) {
            $orderTotalCalcQty = 0;
            $orderActualQty = (float) $order->actual_quantity;

            foreach ($order->utilizationEntries as $entry) {
                if ($entry->trashed() || $entry->fuel_order_id === null) {
                    continue;
                }

                // ... existing calc logic ...
                $calcType = strtolower($entry->calculation_type ?? '');
                $qty = 0;

                if (str_contains($calcType, 'kilometer')) {
                    $calcKm = max(0, $entry->end_kilometer_reading - $entry->start_kilometer_reading);
                    $qty = $entry->fuel_factor_km > 0 ? $calcKm / $entry->fuel_factor_km : 0;
                } elseif (str_contains($calcType, 'timeframe')) {
                    if ($entry->end_time && $entry->start_time) {
                        $start = Carbon::parse($entry->date->format('Y-m-d').' '.$entry->start_time->format('H:i:s'));
                        $end = Carbon::parse($entry->date->format('Y-m-d').' '.$entry->end_time->format('H:i:s'));
                        $calcHours = max(0, $start->diffInMinutes($end) / 60);
                        $qty = $calcHours * $entry->fuel_factor_hr;
                    }
                } elseif (str_contains($calcType, 'actual')) {
                    $qty = ($entry->actual_hours ?? 0) * $entry->fuel_factor_hr;
                } elseif (str_contains($calcType, 'hour')) {
                    $calcHours = max(0, $entry->end_hour_reading - $entry->start_hour_reading);
                    $qty = $calcHours * $entry->fuel_factor_hr;
                }

                $entry->_calculated_qty = $qty;
                $orderTotalCalcQty += $qty;
            }

            $orderChargedActual = 0;
            $orderChargedCalc = 0;
            $hasMatchingEntry = false;

            foreach ($order->utilizationEntries as $entry) {
                if ($entry->trashed() || $entry->fuel_order_id === null) {
                    continue;
                }

                if ($accountId && $entry->chargeable_account_id != $accountId) {
                    continue;
                }

                $hasMatchingEntry = true;
                $account = $entry->chargeableAccount;
                $accountName = $account->name ?? 'Unassigned';
                $subAccount = $entry->subAccount;
                $subAccountName = $subAccount ? $subAccount->display_name : 'No Sub-Account';

                if (! isset($accountSummaries[$accountName])) {
                    // Fetch the sum of all approved budgets and offsets for all sub-accounts of this chargeable account
                    $totalBudget = 0;
                    if ($account) {
                        foreach ($account->subAccounts as $sa) {
                            $sumSubBudget = SubAccountBudget::where('sub_account_id', $sa->id)
                                ->where('status', 'Approved')
                                ->sum('budget_quantity');
                            $sumSubOffset = SubAccountOffset::where('sub_account_id', $sa->id)
                                ->where('status', 'Approved')
                                ->sum('quantity');
                            $totalBudget += ($sumSubBudget + $sumSubOffset);
                        }
                    }

                    $accountSummaries[$accountName] = [
                        'name' => $accountName,
                        'classification' => $account ? $account->classification : null,
                        'start_date' => $account && $account->start_date ? $account->start_date->format('Y-m-d') : null,
                        'end_date' => $account && $account->end_date ? $account->end_date->format('Y-m-d') : null,
                        'total_budget' => $totalBudget,
                        'total_km' => 0,
                        'total_hours' => 0,
                        'budgeted_fuel' => 0,
                        'unbudgeted_fuel' => 0,
                        'total_calculated_fuel' => 0,
                        'actual_fuel' => 0,
                        'sub_accounts' => [],
                    ];
                }

                if (! isset($accountSummaries[$accountName]['sub_accounts'][$subAccountName])) {
                    $subAccountBudget = 0;
                    if ($subAccount) {
                        $subAccountBudget = SubAccountBudget::where('sub_account_id', $subAccount->id)
                            ->where('status', 'Approved')
                            ->sum('budget_quantity');
                        $subAccountOffset = SubAccountOffset::where('sub_account_id', $subAccount->id)
                            ->where('status', 'Approved')
                            ->sum('quantity');
                        $subAccountBudget += $subAccountOffset;
                    }

                    $accountSummaries[$accountName]['sub_accounts'][$subAccountName] = [
                        'name' => $subAccountName,
                        'total_budget' => $subAccountBudget,
                        'total_km' => 0,
                        'total_hours' => 0,
                        'budgeted_fuel' => 0,
                        'unbudgeted_fuel' => 0,
                        'total_calculated_fuel' => 0,
                        'actual_fuel' => 0,
                    ];
                }

                // ... rest of loop ...

                $calcType = strtolower($entry->calculation_type ?? '');
                $calcKm = 0;
                $calcHours = 0;

                if (str_contains($calcType, 'kilometer')) {
                    $calcKm = max(0, $entry->end_kilometer_reading - $entry->start_kilometer_reading);
                } elseif (str_contains($calcType, 'timeframe')) {
                    if ($entry->end_time && $entry->start_time) {
                        $start = Carbon::parse($entry->date->format('Y-m-d').' '.$entry->start_time->format('H:i:s'));
                        $end = Carbon::parse($entry->date->format('Y-m-d').' '.$entry->end_time->format('H:i:s'));
                        $calcHours = max(0, $start->diffInMinutes($end) / 60);
                    }
                } elseif (str_contains($calcType, 'actual')) {
                    $calcHours = $entry->actual_hours ?? 0;
                } elseif (str_contains($calcType, 'hour')) {
                    $calcHours = max(0, $entry->end_hour_reading - $entry->start_hour_reading);
                }

                $accountSummaries[$accountName]['total_km'] += $calcKm;
                $accountSummaries[$accountName]['total_hours'] += $calcHours;
                $accountSummaries[$accountName]['sub_accounts'][$subAccountName]['total_km'] += $calcKm;
                $accountSummaries[$accountName]['sub_accounts'][$subAccountName]['total_hours'] += $calcHours;

                $entryCalcQty = $entry->_calculated_qty;
                if ($entry->unbudgeted) {
                    $accountSummaries[$accountName]['unbudgeted_fuel'] += $entryCalcQty;
                    $accountSummaries[$accountName]['sub_accounts'][$subAccountName]['unbudgeted_fuel'] += $entryCalcQty;
                } else {
                    $accountSummaries[$accountName]['budgeted_fuel'] += $entryCalcQty;
                    $accountSummaries[$accountName]['sub_accounts'][$subAccountName]['budgeted_fuel'] += $entryCalcQty;
                }
                $accountSummaries[$accountName]['total_calculated_fuel'] += $entryCalcQty;
                $accountSummaries[$accountName]['sub_accounts'][$subAccountName]['total_calculated_fuel'] += $entryCalcQty;

                $proratedActual = 0;
                if ($orderTotalCalcQty > 0) {
                    $proratedActual = ($entryCalcQty / $orderTotalCalcQty) * $orderActualQty;
                } else {
                    $proratedActual = $orderActualQty / max(1, $order->utilizationEntries->count());
                }
                $accountSummaries[$accountName]['actual_fuel'] += $proratedActual;
                $accountSummaries[$accountName]['sub_accounts'][$subAccountName]['actual_fuel'] += $proratedActual;

                $orderChargedActual += $proratedActual;
                $orderChargedCalc += $entryCalcQty;

                // Track Involved Asset
                $entryAsset = $entry->asset ?? $order->asset;
                if ($entryAsset) {
                    $assetId = $entryAsset->id;
                    if (! isset($involvedAssets[$assetId])) {
                        $involvedAssets[$assetId] = [
                            'id' => $entryAsset->id,
                            'fleet_no' => $entryAsset->fleet_no,
                            'plate_no' => $entryAsset->plate_no,
                            'asset_type' => $entryAsset->assetType->name ?? '—',
                            'total_km' => 0,
                            'total_hours' => 0,
                            'total_calc_qty' => 0,
                            'total_actual_qty' => 0,
                            'order_ids' => [],
                        ];
                    }
                    $involvedAssets[$assetId]['total_km'] += $calcKm;
                    $involvedAssets[$assetId]['total_hours'] += $calcHours;
                    $involvedAssets[$assetId]['total_calc_qty'] += $entryCalcQty;
                    $involvedAssets[$assetId]['total_actual_qty'] += $proratedActual;
                    $involvedAssets[$assetId]['order_ids'][$order->id] = true;
                }
            }

            if ($hasMatchingEntry) {
                $assetLabel = $order->asset
                    ? ($order->asset->fleet_no.($order->asset->plate_no ? ' ('.$order->asset->plate_no.')' : ''))
                    : '—';

                $involvedFuelOrders[$order->id] = [
                    'id' => $order->id,
                    'date' => $order->created_at,
                    'is_direct' => false,
                    'asset_label' => $assetLabel,
                    'asset_id' => $order->asset_id,
                    'order_calc_qty' => (float) $order->calculated_quantity,
                    'order_actual_qty' => $orderActualQty,
                    'charged_calc_qty' => $orderChargedCalc,
                    'charged_actual_qty' => $orderChargedActual,
                    'status' => $order->status,
                ];
            }
        }

        // Fetch DONE direct fuel orders (orders without an asset)
        $directQuery = FuelOrder::with(['chargeableAccount.subAccounts', 'subAccount'])
            ->whereNull('asset_id')
            ->where('status', 'DONE')
            ->orderBy('created_at', 'desc');

        if ($accountId) {
            $directQuery->where('chargeable_account_id', $accountId);
        }

        if ($dateFrom) {
            $directQuery->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo) {
            $directQuery->whereDate('created_at', '<=', $dateTo);
        }

        if ($dateFrom || $dateTo || $accountId) {
            $directOrders = $directQuery->get();
            foreach ($directOrders as $order) {
                $account = $order->chargeableAccount;
                $accountName = $account->name ?? 'Unassigned';
                $subAccount = $order->subAccount;
                $subAccountName = $subAccount ? $subAccount->display_name : 'No Sub-Account';

                if (! isset($accountSummaries[$accountName])) {
                    $totalBudget = 0;
                    if ($account) {
                        foreach ($account->subAccounts as $sa) {
                            $sumSubBudget = SubAccountBudget::where('sub_account_id', $sa->id)
                                ->where('status', 'Approved')
                                ->sum('budget_quantity');
                            $sumSubOffset = SubAccountOffset::where('sub_account_id', $sa->id)
                                ->where('status', 'Approved')
                                ->sum('quantity');
                            $totalBudget += ($sumSubBudget + $sumSubOffset);
                        }
                    }

                    $accountSummaries[$accountName] = [
                        'name' => $accountName,
                        'classification' => $account ? $account->classification : null,
                        'start_date' => $account && $account->start_date ? $account->start_date->format('Y-m-d') : null,
                        'end_date' => $account && $account->end_date ? $account->end_date->format('Y-m-d') : null,
                        'total_budget' => $totalBudget,
                        'total_km' => 0,
                        'total_hours' => 0,
                        'budgeted_fuel' => 0,
                        'unbudgeted_fuel' => 0,
                        'total_calculated_fuel' => 0,
                        'actual_fuel' => 0,
                        'sub_accounts' => [],
                    ];
                }

                if (! isset($accountSummaries[$accountName]['sub_accounts'][$subAccountName])) {
                    $subAccountBudget = 0;
                    if ($subAccount) {
                        $subAccountBudget = SubAccountBudget::where('sub_account_id', $subAccount->id)
                            ->where('status', 'Approved')
                            ->sum('budget_quantity');
                        $subAccountOffset = SubAccountOffset::where('sub_account_id', $subAccount->id)
                            ->where('status', 'Approved')
                            ->sum('quantity');
                        $subAccountBudget += $subAccountOffset;
                    }

                    $accountSummaries[$accountName]['sub_accounts'][$subAccountName] = [
                        'name' => $subAccountName,
                        'total_budget' => $subAccountBudget,
                        'total_km' => 0,
                        'total_hours' => 0,
                        'budgeted_fuel' => 0,
                        'unbudgeted_fuel' => 0,
                        'total_calculated_fuel' => 0,
                        'actual_fuel' => 0,
                    ];
                }

                $directActual = (float) $order->actual_quantity;
                if ($order->sub_account_id) {
                    $accountSummaries[$accountName]['budgeted_fuel'] += $directActual;
                    $accountSummaries[$accountName]['sub_accounts'][$subAccountName]['budgeted_fuel'] += $directActual;
                } else {
                    $accountSummaries[$accountName]['unbudgeted_fuel'] += $directActual;
                    $accountSummaries[$accountName]['sub_accounts'][$subAccountName]['unbudgeted_fuel'] += $directActual;
                }
                $accountSummaries[$accountName]['total_calculated_fuel'] += $directActual;
                $accountSummaries[$accountName]['sub_accounts'][$subAccountName]['total_calculated_fuel'] += $directActual;
                $accountSummaries[$accountName]['actual_fuel'] += $directActual;
                $accountSummaries[$accountName]['sub_accounts'][$subAccountName]['actual_fuel'] += $directActual;

                $involvedFuelOrders[$order->id] = [
                    'id' => $order->id,
                    'date' => $order->created_at,
                    'is_direct' => true,
                    'asset_label' => 'Direct Order ('.$accountName.')',
                    'asset_id' => null,
                    'order_calc_qty' => $directActual,
                    'order_actual_qty' => $directActual,
                    'charged_calc_qty' => $directActual,
                    'charged_actual_qty' => $directActual,
                    'status' => $order->status,
                ];
            }
        }

        foreach ($involvedAssets as &$assetItem) {
            $assetItem['orders_count'] = count($assetItem['order_ids']);
            unset($assetItem['order_ids']);
        }
        unset($assetItem);

        usort($involvedAssets, fn ($a, $b) => strcmp($a['fleet_no'], $b['fleet_no']));

        krsort($involvedFuelOrders);
        $involvedFuelOrders = array_values($involvedFuelOrders);

        ksort($accountSummaries);

        $selectedAccount = null;
        if ($accountId) {
            $selectedAccount = ChargeableAccount::find($accountId);
        }

        $includeInactive = $request->boolean('include_inactive');
        if ($selectedAccount && $selectedAccount->status === 'Inactive') {
            $includeInactive = true;
        }

        $accountsQuery = ChargeableAccount::orderBy('name');
        if (! $includeInactive) {
            $accountsQuery->where('status', 'Active');
        }
        $accounts = $accountsQuery->get();

        $view = $isPrint ? 'reports.print.chargeable-account-summary' : 'reports.chargeable-account-summary';

        return view($view, compact('accountSummaries', 'dateFrom', 'dateTo', 'accounts', 'accountId', 'isPrint', 'includeInactive', 'involvedAssets', 'involvedFuelOrders'));
    }

    public function accountBudgetDashboard(Request $request)
    {
        // Dates are now optional for lifetime dashboard data
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $accountId = $request->input('account_id');

        $chartData = $this->getBudgetDashboardData($dateFrom, $dateTo, $accountId);
        $assetVarianceData = $this->getAssetVarianceData($dateFrom, $dateTo);

        if ($request->ajax()) {
            return response()->json([
                'budget_html' => view('partials.dashboard-grid', compact('chartData'))->render(),
                'asset_html' => view('partials.asset-grid', compact('assetVarianceData'))->render(),
                'chart_data' => $chartData,
            ]);
        }

        $accounts = ChargeableAccount::where('status', 'Active')->orderBy('name')->get();

        return view('dashboard', compact('chartData', 'assetVarianceData', 'dateFrom', 'dateTo', 'accounts', 'accountId'));
    }

    public function subAccountDashboard(ChargeableAccount $chargeableAccount)
    {
        $data = $this->getSubAccountDashboardData($chargeableAccount);

        $chartLabels = $data['chartLabels'];
        $remainingBalances = $data['remainingBalances'];
        $subAccountData = $data['subAccountData'];
        $totalActualQuantity = $data['totalActualQuantity'];
        $totalCalculatedQuantity = $data['totalCalculatedQuantity'];

        return view('dashboard-sub-accounts', compact('chargeableAccount', 'chartLabels', 'remainingBalances', 'subAccountData', 'totalActualQuantity', 'totalCalculatedQuantity'));
    }
}
