@php
    $title = __('Chargeable Account Summary Report');
@endphp

<x-print-layout :title="$title">
    <style>
        .print-container { padding: 0.25rem !important; }
        .table th, .table td { 
            padding: 2px 4px !important; 
            font-size: 8.5px !important;
            line-height: 1.1 !important;
        }
        .mb-4 { margin-bottom: 0.5rem !important; }
        .badge { font-size: 8px !important; padding: 2px 4px !important; }
        .page-break-inside-avoid { page-break-inside: avoid; }
    </style>

    <div class="card border-0">
        <!-- Report Content -->
        <div class="card-body p-0 text-dark">
            <div class="mb-2">
                @if($accountId)
                    <span class="badge border me-2">Account: {{ $accounts->firstWhere('id', $accountId)?->name }}</span>
                @endif
                @if($dateFrom || $dateTo)
                    <span class="badge border">Period: {{ $dateFrom ? \Carbon\Carbon::parse($dateFrom)->format('M d, Y') : 'Start' }} to {{ $dateTo ? \Carbon\Carbon::parse($dateTo)->format('M d, Y') : 'End' }}</span>
                @endif
            </div>
            
            <div class="table-responsive">
                <table class="table table-bordered mb-0 border-secondary">
                    <thead class="table-light">
                        <tr class="text-uppercase small fw-bold">
                            <th>Account Name</th>
                            <th class="text-end">KM</th>
                            <th class="text-end">HR</th>
                            <th class="text-end">Budgeted</th>
                            <th class="text-end">Unbudgeted</th>
                            <th class="text-end">Total Calc</th>
                            <th class="text-end">Total Actu</th>
                            <th class="text-end">Budget</th>
                            <th class="text-end">Rem.</th>
                        </tr>
                    </thead>
                    <tbody class="border-secondary">
                        @php
                            $grandTotalKm = 0; $grandTotalHours = 0; $grandTotalBudgeted = 0;
                            $grandTotalUnbudgeted = 0; $grandTotalTotalCalc = 0; $grandTotalTotalActu = 0;
                            $grandTotalTotalBudget = 0; $grandTotalRemaining = 0;
                        @endphp
                        @forelse($accountSummaries as $account)
                            @php
                                $grandTotalKm += $account['total_km'];
                                $grandTotalHours += $account['total_hours'];
                                $grandTotalBudgeted += $account['budgeted_fuel'];
                                $grandTotalUnbudgeted += $account['unbudgeted_fuel'];
                                $grandTotalTotalCalc += $account['total_calculated_fuel'];
                                $grandTotalTotalActu += $account['actual_fuel'];
                                $grandTotalTotalBudget += $account['total_budget'];
                            @endphp
                            <tr class="table-active fw-bold">
                                <td>
                                    {{ $account['name'] }}
                                    @if(isset($account['classification']) && $account['classification'] === 'Scoped')
                                        <div style="font-size: 7px; color: #666; font-weight: normal;">
                                            Scope: {{ $account['start_date'] ? \Carbon\Carbon::parse($account['start_date'])->format('M d, Y') : 'N/A' }} - {{ $account['end_date'] ? \Carbon\Carbon::parse($account['end_date'])->format('M d, Y') : 'N/A' }}
                                        </div>
                                    @else
                                        <div style="font-size: 7px; color: #666; font-weight: normal;">
                                            Period: {{ $dateFrom ? \Carbon\Carbon::parse($dateFrom)->format('M d, Y') : 'Start' }} - {{ $dateTo ? \Carbon\Carbon::parse($dateTo)->format('M d, Y') : 'End' }}
                                        </div>
                                    @endif
                                </td>
                                <td class="text-end">—</td>
                                <td class="text-end">—</td>
                                <td class="text-end">—</td>
                                <td class="text-end">—</td>
                                <td class="text-end">—</td>
                                <td class="text-end">—</td>
                                <td class="text-end">—</td>
                                <td class="text-end">
                                    @php 
                                        $remaining = ($account['total_budget'] - $account['actual_fuel']); 
                                        if ($account['total_budget'] > 0) {
                                            $grandTotalRemaining += $remaining; 
                                        }
                                    @endphp
                                    —
                                </td>
                            </tr>

                            @if(isset($account['sub_accounts']) && count($account['sub_accounts']) > 0)
                                @foreach($account['sub_accounts'] as $subAccount)
                                    <tr style="font-size: 8px !important;">
                                        <td class="ps-3">└ {{ $subAccount['name'] }}</td>
                                        <td class="text-end">{{ number_format($subAccount['total_km'], 2) }}</td>
                                        <td class="text-end">{{ number_format($subAccount['total_hours'], 2) }}</td>
                                        <td class="text-end">{{ number_format($subAccount['budgeted_fuel'], 2) }}</td>
                                        <td class="text-end">{{ number_format($subAccount['unbudgeted_fuel'], 2) }}</td>
                                        <td class="text-end">{{ number_format($subAccount['total_calculated_fuel'], 2) }}</td>
                                        <td class="text-end">{{ number_format($subAccount['actual_fuel'], 2) }}</td>
                                        <td class="text-end">{{ number_format($subAccount['total_budget'], 2) }}</td>
                                        <td class="text-end">
                                            @php $subRemaining = ($subAccount['total_budget'] - $subAccount['actual_fuel']); @endphp
                                            {{ $subAccount['total_budget'] > 0 ? number_format($subRemaining, 2) : '0.00' }}
                                        </td>
                                    </tr>
                                @endforeach
                            @endif
                        @empty
                            <tr><td colspan="9" class="text-center">No data found.</td></tr>
                        @endforelse
                        
                        @if(count($accountSummaries) > 0)
                            <tr class="table-primary fw-bold">
                                <td class="text-end">GRAND TOTAL:</td>
                                <td class="text-end">{{ number_format($grandTotalKm, 2) }}</td>
                                <td class="text-end">{{ number_format($grandTotalHours, 2) }}</td>
                                <td class="text-end">{{ number_format($grandTotalBudgeted, 2) }}</td>
                                <td class="text-end">{{ number_format($grandTotalUnbudgeted, 2) }}</td>
                                <td class="text-end">{{ number_format($grandTotalTotalCalc, 2) }}</td>
                                <td class="text-end">{{ number_format($grandTotalTotalActu, 2) }}</td>
                                <td class="text-end">{{ number_format($grandTotalTotalBudget, 2) }}</td>
                                <td class="text-end">{{ number_format($grandTotalRemaining, 2) }}</td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>

            @if(count($involvedAssets) > 0)
                <div class="mt-4 page-break-inside-avoid">
                    <div class="fw-bold text-uppercase mb-1 border-bottom pb-1" style="font-size: 9px;">Assets Involved ({{ count($involvedAssets) }})</div>
                    <div class="table-responsive">
                        <table class="table table-bordered mb-0 border-secondary">
                            <thead class="table-light">
                                <tr class="text-uppercase small fw-bold">
                                    <th>Fleet / Plate No.</th>
                                    <th>Asset Type</th>
                                    <th class="text-end">KM</th>
                                    <th class="text-end">HR</th>
                                    <th class="text-end">Total Calc</th>
                                    <th class="text-end">Total Actu</th>
                                    <th class="text-center">Orders</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php
                                    $pAssetGrandKm = 0;
                                    $pAssetGrandHours = 0;
                                    $pAssetGrandCalc = 0;
                                    $pAssetGrandActual = 0;
                                @endphp
                                @foreach($involvedAssets as $asset)
                                    @php
                                        $pAssetGrandKm += $asset['total_km'];
                                        $pAssetGrandHours += $asset['total_hours'];
                                        $pAssetGrandCalc += $asset['total_calc_qty'];
                                        $pAssetGrandActual += $asset['total_actual_qty'];
                                    @endphp
                                    <tr style="font-size: 8px !important;">
                                        <td>{{ $asset['fleet_no'] }}{{ $asset['plate_no'] ? ' ('.$asset['plate_no'].')' : '' }}</td>
                                        <td>{{ $asset['asset_type'] }}</td>
                                        <td class="text-end">{{ number_format($asset['total_km'], 2) }}</td>
                                        <td class="text-end">{{ number_format($asset['total_hours'], 2) }}</td>
                                        <td class="text-end">{{ number_format($asset['total_calc_qty'], 2) }}</td>
                                        <td class="text-end">{{ number_format($asset['total_actual_qty'], 2) }}</td>
                                        <td class="text-center">{{ $asset['orders_count'] }}</td>
                                    </tr>
                                @endforeach
                                <tr class="table-light fw-bold" style="font-size: 8px !important;">
                                    <td colspan="2" class="text-end">TOTAL:</td>
                                    <td class="text-end">{{ number_format($pAssetGrandKm, 2) }}</td>
                                    <td class="text-end">{{ number_format($pAssetGrandHours, 2) }}</td>
                                    <td class="text-end">{{ number_format($pAssetGrandCalc, 2) }}</td>
                                    <td class="text-end">{{ number_format($pAssetGrandActual, 2) }}</td>
                                    <td class="text-center">—</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if(count($involvedFuelOrders) > 0)
                <div class="mt-4 page-break-inside-avoid">
                    <div class="fw-bold text-uppercase mb-1 border-bottom pb-1" style="font-size: 9px;">Fuel Orders Involved ({{ count($involvedFuelOrders) }})</div>
                    <div class="table-responsive">
                        <table class="table table-bordered mb-0 border-secondary">
                            <thead class="table-light">
                                <tr class="text-uppercase small fw-bold">
                                    <th>Order #</th>
                                    <th>Date</th>
                                    <th>Asset</th>
                                    <th class="text-end">Order Calc</th>
                                    <th class="text-end">Order Actu</th>
                                    <th class="text-end">Charged Actu</th>
                                    <th class="text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php
                                    $pOrderGrandCalc = 0;
                                    $pOrderGrandActual = 0;
                                    $pOrderGrandChargedActual = 0;
                                @endphp
                                @foreach($involvedFuelOrders as $order)
                                    @php
                                        $pOrderGrandCalc += $order['order_calc_qty'];
                                        $pOrderGrandActual += $order['order_actual_qty'];
                                        $pOrderGrandChargedActual += $order['charged_actual_qty'];
                                    @endphp
                                    <tr style="font-size: 8px !important;">
                                        <td>#{{ str_pad($order['id'], 5, '0', STR_PAD_LEFT) }}</td>
                                        <td>{{ \Carbon\Carbon::parse($order['date'])->format('M d, Y') }}</td>
                                        <td>{{ $order['asset_label'] }}</td>
                                        <td class="text-end">{{ number_format($order['order_calc_qty'], 2) }}</td>
                                        <td class="text-end">{{ number_format($order['order_actual_qty'], 2) }}</td>
                                        <td class="text-end">{{ number_format($order['charged_actual_qty'], 2) }}</td>
                                        <td class="text-center">{{ $order['status'] }}</td>
                                    </tr>
                                @endforeach
                                <tr class="table-light fw-bold" style="font-size: 8px !important;">
                                    <td colspan="3" class="text-end">TOTAL:</td>
                                    <td class="text-end">{{ number_format($pOrderGrandCalc, 2) }}</td>
                                    <td class="text-end">{{ number_format($pOrderGrandActual, 2) }}</td>
                                    <td class="text-end">{{ number_format($pOrderGrandChargedActual, 2) }}</td>
                                    <td class="text-center">—</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-print-layout>