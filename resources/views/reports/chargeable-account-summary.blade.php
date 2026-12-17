@php
    $title = __('Chargeable Account Summary Report');
@endphp

<x-app-layout :title="$title">
    <x-slot name="header">
        <div class="d-flex flex-column flex-md-row justify-content-md-between align-items-md-center gap-3">
            <h2 class="h4 font-weight-bold text-light mb-0">
                {{ $title }}
            </h2>
            <div class="d-flex align-items-center gap-2 d-print-none">
                <a href="{{ request()->fullUrlWithQuery(['print' => 1]) }}" target="_blank" class="btn btn-light rounded-pill px-4 shadow-sm fw-bold text-uppercase small">
                    <svg class="me-2" width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                    Print Report
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-5">
        <div class="container-fluid px-md-5">
            <div class="card bg-dark border-secondary shadow-lg rounded-4 overflow-hidden">
                
                <!-- Report Filter Form -->
                <div class="card-header bg-secondary bg-opacity-10 py-3 px-4 border-bottom border-secondary border-opacity-25 d-print-none">
                    <form action="{{ route('reports.chargeable-accounts') }}" method="GET" class="row g-3 align-items-end">
                        <div class="col-12 col-sm-6 col-lg-3">
                            <label for="account_search" class="form-label text-secondary text-uppercase fw-bold tracking-widest mb-2" style="font-size: 0.75rem;">Chargeable Account</label>
                            <input type="text" id="account_search" class="form-control bg-dark border-secondary border-opacity-50 text-light py-2 rounded-3" placeholder="Search account..." list="account_suggestions" autocomplete="off" value="{{ $accountId && $accounts->firstWhere('id', $accountId) ? ($accounts->firstWhere('id', $accountId)->name . ($accounts->firstWhere('id', $accountId)->status === 'Inactive' ? ' ⛔️' : '')) : '' }}" required>
                            <input type="hidden" name="account_id" id="account_id" value="{{ $accountId }}">
                            <datalist id="account_suggestions">
                                @foreach($accounts as $acc)
                                    <option value="{{ $acc->name . ($acc->status === 'Inactive' ? ' ⛔️' : '') }}" data-id="{{ $acc->id }}" data-classification="{{ $acc->classification }}">
                                        @if($acc->classification === 'Scoped')
                                            Scoped Account ({{ $acc->start_date ? $acc->start_date->format('M d, Y') : 'N/A' }} - {{ $acc->end_date ? $acc->end_date->format('M d, Y') : 'N/A' }})
                                        @endif
                                    </option>
                                @endforeach
                            </datalist>
                        </div>
                        <div class="col-12 col-sm-6 col-lg-3" id="date_from_col">
                            <label for="date_from" class="form-label text-secondary text-uppercase fw-bold tracking-widest mb-2" style="font-size: 0.75rem;">Date From</label>
                            <input type="date" name="date_from" id="date_from" value="{{ $dateFrom }}" class="form-control bg-dark border-secondary border-opacity-50 text-light py-2 rounded-3" required>
                        </div>
                        <div class="col-12 col-sm-6 col-lg-3" id="date_to_col">
                            <label for="date_to" class="form-label text-secondary text-uppercase fw-bold tracking-widest mb-2" style="font-size: 0.75rem;">Date To</label>
                            <input type="date" name="date_to" id="date_to" value="{{ $dateTo }}" class="form-control bg-dark border-secondary border-opacity-50 text-light py-2 rounded-3" required>
                        </div>
                        <div class="col-12 col-sm-6 col-lg-3 d-flex flex-column justify-content-end gap-2">
                            <div class="form-check ms-1 mb-1">
                                <input class="form-check-input bg-dark border-secondary border-opacity-50" type="checkbox" name="include_inactive" id="include_inactive" value="1" {{ ($includeInactive ?? false) ? 'checked' : '' }} onchange="this.form.submit()">
                                <label class="form-check-label text-secondary text-uppercase fw-bold tracking-widest mt-1" for="include_inactive" style="font-size: 0.75rem;">
                                    Include Inactive
                                </label>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 rounded-pill py-2 fw-bold text-uppercase tracking-widest" style="font-size: 0.75rem;">
                                Generate
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Report Content -->
                <div class="card-body p-0 text-light">
                    <div class="table-responsive">
                        <table class="table table-dark table-hover mb-0 border-secondary" style="min-width: 1800px;">
                            <thead class="table-secondary">
                                <tr class="text-uppercase small fw-bold tracking-widest text-nowrap">
                                    <th class="px-4 py-3 border-secondary">Account Name</th>
                                    <th class="px-4 py-3 border-secondary text-end">Total KM</th>
                                    <th class="px-4 py-3 border-secondary text-end">Total HR</th>
                                    <th class="px-4 py-3 border-secondary text-end">Budgeted Fuel</th>
                                    <th class="px-4 py-3 border-secondary text-end">Unbudgeted Fuel</th>
                                    <th class="px-4 py-3 border-secondary text-end">Total Calc. Fuel</th>
                                    <th class="px-4 py-3 border-secondary text-end">Total Actu.</th>
                                    <th class="px-4 py-3 border-secondary text-end">Total Budget</th>
                                    <th class="px-4 py-3 border-secondary text-end">Remaining</th>
                                </tr>
                            </thead>
                            <tbody class="border-secondary">
                                @php
                                    $grandTotalKm = 0;
                                    $grandTotalHours = 0;
                                    $grandTotalBudgeted = 0;
                                    $grandTotalUnbudgeted = 0;
                                    $grandTotalTotalCalc = 0;
                                    $grandTotalTotalActu = 0;
                                    $grandTotalTotalBudget = 0;
                                    $grandTotalRemaining = 0;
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
                                    <tr class="table-active">
                                        <td class="px-4 py-3 fw-bold text-white border-secondary">
                                            {{ $account['name'] }}
                                            @if(isset($account['classification']) && $account['classification'] === 'Scoped')
                                                <div class="small text-secondary fw-normal">
                                                    Scope: {{ $account['start_date'] ? \Carbon\Carbon::parse($account['start_date'])->format('M d, Y') : 'N/A' }} - {{ $account['end_date'] ? \Carbon\Carbon::parse($account['end_date'])->format('M d, Y') : 'N/A' }}
                                                </div>
                                            @else
                                                <div class="small text-secondary fw-normal">
                                                    Period: {{ $dateFrom ? \Carbon\Carbon::parse($dateFrom)->format('M d, Y') : 'Start' }} - {{ $dateTo ? \Carbon\Carbon::parse($dateTo)->format('M d, Y') : 'End' }}
                                                </div>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-end border-secondary">—</td>
                                        <td class="px-4 py-3 text-end border-secondary">—</td>
                                        <td class="px-4 py-3 text-end border-secondary">—</td>
                                        <td class="px-4 py-3 text-end border-secondary">—</td>
                                        <td class="px-4 py-3 text-end border-secondary">—</td>
                                        <td class="px-4 py-3 text-end border-secondary">—</td>
                                        <td class="px-4 py-3 text-end border-secondary">—</td>
                                        <td class="px-4 py-3 text-end border-secondary">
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
                                            <tr>
                                                <td class="px-4 py-2 small text-secondary border-secondary" style="padding-left: 2.5rem !important;">
                                                    └ {{ $subAccount['name'] }}
                                                </td>
                                                <td class="px-4 py-2 text-end font-monospace small border-secondary">
                                                    {{ number_format($subAccount['total_km'], 2) }}
                                                </td>
                                                <td class="px-4 py-2 text-end font-monospace small border-secondary">
                                                    {{ number_format($subAccount['total_hours'], 2) }}
                                                </td>
                                                <td class="px-4 py-2 text-end font-monospace small fw-bold text-success border-secondary">
                                                    {{ number_format($subAccount['budgeted_fuel'], 2) }} L
                                                </td>
                                                <td class="px-4 py-2 text-end font-monospace small fw-bold text-warning border-secondary">
                                                    {{ number_format($subAccount['unbudgeted_fuel'], 2) }} L
                                                </td>
                                                <td class="px-4 py-2 text-end font-monospace small fw-bold border-secondary">
                                                    {{ number_format($subAccount['total_calculated_fuel'], 2) }} L
                                                </td>
                                                <td class="px-4 py-2 text-end font-monospace small fw-bold text-info border-secondary">
                                                    {{ number_format($subAccount['actual_fuel'], 2) }} L
                                                </td>
                                                <td class="px-4 py-2 text-end font-monospace small text-white border-secondary">
                                                    {{ number_format($subAccount['total_budget'], 2) }} L
                                                </td>
                                                <td class="px-4 py-2 text-end font-monospace small text-white border-secondary">
                                                    @php 
                                                        $subRemaining = ($subAccount['total_budget'] - $subAccount['actual_fuel']);
                                                    @endphp
                                                    @if($subAccount['total_budget'] > 0)
                                                        {{ number_format($subRemaining, 2) }} L
                                                    @else
                                                        0.00 L
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    @endif
                                @empty
                                    <tr>
                                        <td colspan="9" class="px-4 py-5 text-center border-secondary">
                                            <div class="py-5">
                                                <div class="bg-secondary bg-opacity-10 d-inline-flex p-3 rounded-4 mb-3">
                                                    <svg width="32" height="32" class="text-secondary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                                </div>
                                                <p class="fw-bold mb-1">No report data to display.</p>
                                                <p class="small text-secondary mb-0">Please select parameters to generate the report.</p>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                                
                                @if(count($accountSummaries) > 0)
                                    <tr class="border-top border-secondary">
                                        <td class="px-4 py-4 text-end h6 fw-bold text-uppercase tracking-widest mb-0 border-secondary">
                                            Grand Total:
                                        </td>
                                        <td class="px-4 py-4 text-end font-monospace fw-bold border-secondary">
                                            {{ number_format($grandTotalKm, 2) }}
                                        </td>
                                        <td class="px-4 py-4 text-end font-monospace fw-bold border-secondary">
                                            {{ number_format($grandTotalHours, 2) }}
                                        </td>
                                        <td class="px-4 py-4 text-end font-monospace fw-bold text-success border-secondary">
                                            {{ number_format($grandTotalBudgeted, 2) }} L
                                        </td>
                                        <td class="px-4 py-4 text-end font-monospace fw-bold text-warning border-secondary">
                                            {{ number_format($grandTotalUnbudgeted, 2) }} L
                                        </td>
                                        <td class="px-4 py-4 text-end font-monospace fw-bold border-secondary">
                                            {{ number_format($grandTotalTotalCalc, 2) }} L
                                        </td>
                                        <td class="px-4 py-4 text-end font-monospace fw-bold text-info border-secondary">
                                            {{ number_format($grandTotalTotalActu, 2) }} L
                                        </td>
                                        <td class="px-4 py-4 text-end font-monospace fw-bold text-white border-secondary">
                                             {{ number_format($grandTotalTotalBudget, 2) }} L
                                        </td>
                                        <td class="px-4 py-4 text-end font-monospace fw-bold text-white border-secondary mb-0">
                                            {{ number_format($grandTotalRemaining, 2) }} L
                                        </td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Assets Involved Section -->
            <div class="card bg-dark border-secondary shadow-lg rounded-4 overflow-hidden mt-4">
                <div class="card-header bg-secondary bg-opacity-10 py-3 px-4 border-bottom border-secondary border-opacity-25 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold text-white small text-uppercase tracking-wider">
                        <svg class="me-2 text-info" width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
                        </svg>
                        Assets Involved ({{ count($involvedAssets) }})
                    </h5>
                </div>
                <div class="card-body p-0 text-light">
                    <div class="table-responsive">
                        <table class="table table-dark table-hover mb-0 border-secondary">
                            <thead class="table-secondary">
                                <tr class="text-uppercase small fw-bold tracking-widest text-nowrap">
                                    <th class="px-4 py-3 border-secondary">Fleet / Plate No.</th>
                                    <th class="px-4 py-3 border-secondary">Asset Type</th>
                                    <th class="px-4 py-3 border-secondary text-end">Total KM</th>
                                    <th class="px-4 py-3 border-secondary text-end">Total HR</th>
                                    <th class="px-4 py-3 border-secondary text-end">Total Calc. Fuel</th>
                                    <th class="px-4 py-3 border-secondary text-end">Total Actu. Fuel</th>
                                    <th class="px-4 py-3 border-secondary text-center">Orders Count</th>
                                </tr>
                            </thead>
                            <tbody class="border-secondary">
                                @php
                                    $assetGrandKm = 0;
                                    $assetGrandHours = 0;
                                    $assetGrandCalc = 0;
                                    $assetGrandActual = 0;
                                @endphp
                                @forelse($involvedAssets as $asset)
                                    @php
                                        $assetGrandKm += $asset['total_km'];
                                        $assetGrandHours += $asset['total_hours'];
                                        $assetGrandCalc += $asset['total_calc_qty'];
                                        $assetGrandActual += $asset['total_actual_qty'];
                                    @endphp
                                    <tr>
                                        <td class="px-4 py-3 border-secondary fw-bold">
                                            <a href="{{ route('assets.show', $asset['id']) }}" class="text-info text-decoration-none hover-underline">
                                                {{ $asset['fleet_no'] }}
                                            </a>
                                            @if($asset['plate_no'])
                                                <span class="text-secondary small fw-normal ms-1">({{ $asset['plate_no'] }})</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 border-secondary small text-secondary">
                                            {{ $asset['asset_type'] }}
                                        </td>
                                        <td class="px-4 py-3 border-secondary text-end font-monospace small">
                                            {{ number_format($asset['total_km'], 2) }}
                                        </td>
                                        <td class="px-4 py-3 border-secondary text-end font-monospace small">
                                            {{ number_format($asset['total_hours'], 2) }}
                                        </td>
                                        <td class="px-4 py-3 border-secondary text-end font-monospace small">
                                            {{ number_format($asset['total_calc_qty'], 2) }} L
                                        </td>
                                        <td class="px-4 py-3 border-secondary text-end font-monospace small fw-bold text-info">
                                            {{ number_format($asset['total_actual_qty'], 2) }} L
                                        </td>
                                        <td class="px-4 py-3 border-secondary text-center font-monospace small">
                                            <span class="badge bg-secondary bg-opacity-25 text-light px-2 py-1">{{ $asset['orders_count'] }}</span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="px-4 py-4 text-center text-secondary small border-secondary">
                                            No assets involved found for this period.
                                        </td>
                                    </tr>
                                @endforelse

                                @if(count($involvedAssets) > 0)
                                    <tr class="border-top border-secondary table-active fw-bold">
                                        <td colspan="2" class="px-4 py-3 text-end text-uppercase tracking-wider small">
                                            Total:
                                        </td>
                                        <td class="px-4 py-3 text-end font-monospace small">
                                            {{ number_format($assetGrandKm, 2) }}
                                        </td>
                                        <td class="px-4 py-3 text-end font-monospace small">
                                            {{ number_format($assetGrandHours, 2) }}
                                        </td>
                                        <td class="px-4 py-3 text-end font-monospace small">
                                            {{ number_format($assetGrandCalc, 2) }} L
                                        </td>
                                        <td class="px-4 py-3 text-end font-monospace small text-info">
                                            {{ number_format($assetGrandActual, 2) }} L
                                        </td>
                                        <td class="px-4 py-3 text-center font-monospace small">—</td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Fuel Orders Involved Section -->
            <div class="card bg-dark border-secondary shadow-lg rounded-4 overflow-hidden mt-4">
                <div class="card-header bg-secondary bg-opacity-10 py-3 px-4 border-bottom border-secondary border-opacity-25 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold text-white small text-uppercase tracking-wider">
                        <svg class="me-2 text-warning" width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                        Fuel Orders Involved ({{ count($involvedFuelOrders) }})
                    </h5>
                </div>
                <div class="card-body p-0 text-light">
                    <div class="table-responsive">
                        <table class="table table-dark table-hover mb-0 border-secondary">
                            <thead class="table-secondary">
                                <tr class="text-uppercase small fw-bold tracking-widest text-nowrap">
                                    <th class="px-4 py-3 border-secondary">Order #</th>
                                    <th class="px-4 py-3 border-secondary">Date</th>
                                    <th class="px-4 py-3 border-secondary">Asset</th>
                                    <th class="px-4 py-3 border-secondary text-end">Order Total Calc.</th>
                                    <th class="px-4 py-3 border-secondary text-end">Order Total Actu.</th>
                                    <th class="px-4 py-3 border-secondary text-end">Charged Actu. to Acct</th>
                                    <th class="px-4 py-3 border-secondary text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody class="border-secondary">
                                @php
                                    $orderGrandCalc = 0;
                                    $orderGrandActual = 0;
                                    $orderGrandChargedActual = 0;
                                @endphp
                                @forelse($involvedFuelOrders as $order)
                                    @php
                                        $orderGrandCalc += $order['order_calc_qty'];
                                        $orderGrandActual += $order['order_actual_qty'];
                                        $orderGrandChargedActual += $order['charged_actual_qty'];
                                    @endphp
                                    <tr>
                                        <td class="px-4 py-3 border-secondary font-monospace fw-bold">
                                            <a href="{{ route('fuel-orders.show', $order['id']) }}" class="text-info text-decoration-none hover-underline" target="_blank">
                                                #{{ str_pad($order['id'], 5, '0', STR_PAD_LEFT) }}
                                            </a>
                                        </td>
                                        <td class="px-4 py-3 border-secondary small text-secondary">
                                            {{ \Carbon\Carbon::parse($order['date'])->format('M d, Y H:i') }}
                                        </td>
                                        <td class="px-4 py-3 border-secondary small">
                                            @if($order['is_direct'])
                                                <span class="badge bg-secondary bg-opacity-25 text-warning border border-warning border-opacity-25 px-2 py-1">Direct Order</span>
                                            @else
                                                @if($order['asset_id'])
                                                    <a href="{{ route('assets.show', $order['asset_id']) }}" class="text-light text-decoration-none hover-underline fw-bold">
                                                        {{ $order['asset_label'] }}
                                                    </a>
                                                @else
                                                    <span class="fw-bold text-white">{{ $order['asset_label'] }}</span>
                                                @endif
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 border-secondary text-end font-monospace small">
                                            {{ number_format($order['order_calc_qty'], 2) }} L
                                        </td>
                                        <td class="px-4 py-3 border-secondary text-end font-monospace small">
                                            {{ number_format($order['order_actual_qty'], 2) }} L
                                        </td>
                                        <td class="px-4 py-3 border-secondary text-end font-monospace small fw-bold text-info">
                                            {{ number_format($order['charged_actual_qty'], 2) }} L
                                        </td>
                                        <td class="px-4 py-3 border-secondary text-center">
                                            <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-20 px-2 py-1" style="font-size: 0.75rem;">
                                                {{ $order['status'] }}
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="px-4 py-4 text-center text-secondary small border-secondary">
                                            No fuel orders involved found for this period.
                                        </td>
                                    </tr>
                                @endforelse

                                @if(count($involvedFuelOrders) > 0)
                                    <tr class="border-top border-secondary table-active fw-bold">
                                        <td colspan="3" class="px-4 py-3 text-end text-uppercase tracking-wider small">
                                            Total:
                                        </td>
                                        <td class="px-4 py-3 text-end font-monospace small">
                                            {{ number_format($orderGrandCalc, 2) }} L
                                        </td>
                                        <td class="px-4 py-3 text-end font-monospace small">
                                            {{ number_format($orderGrandActual, 2) }} L
                                        </td>
                                        <td class="px-4 py-3 text-end font-monospace small text-info">
                                            {{ number_format($orderGrandChargedActual, 2) }} L
                                        </td>
                                        <td class="px-4 py-3 text-center font-monospace small">—</td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('account_search');
            const hiddenInput = document.getElementById('account_id');
            const datalist = document.getElementById('account_suggestions');
            const dateFromCol = document.getElementById('date_from_col');
            const dateToCol = document.getElementById('date_to_col');
            const dateFromInput = document.getElementById('date_from');
            const dateToInput = document.getElementById('date_to');
            const form = searchInput.closest('form');

            function toggleDateFilters(classification) {
                if (!classification) {
                    const val = searchInput.value;
                    const options = datalist.options;
                    for (let i = 0; i < options.length; i++) {
                        if (options[i].value === val) {
                            classification = options[i].getAttribute('data-classification');
                            break;
                        }
                    }
                }

                if (classification === 'Scoped') {
                    dateFromCol.classList.add('d-none');
                    dateToCol.classList.add('d-none');
                    dateFromInput.required = false;
                    dateToInput.required = false;
                } else {
                    dateFromCol.classList.remove('d-none');
                    dateToCol.classList.remove('d-none');
                    dateFromInput.required = true;
                    dateToInput.required = true;
                }
            }

            searchInput.addEventListener('input', function() {
                const val = searchInput.value;
                const options = datalist.options;
                let foundId = '';
                let foundClassification = 'Running';

                for (let i = 0; i < options.length; i++) {
                    if (options[i].value === val) {
                        foundId = options[i].getAttribute('data-id');
                        foundClassification = options[i].getAttribute('data-classification') || 'Running';
                        break;
                    }
                }

                hiddenInput.value = foundId;
                toggleDateFilters(foundClassification);
            });

            // Prevent submitting invalid account name
            if (form) {
                form.addEventListener('submit', function(e) {
                    if (!hiddenInput.value) {
                        e.preventDefault();
                        alert('Please select a valid Chargeable Account from the suggestions list.');
                        searchInput.focus();
                    }
                });
            }

            // Run on load
            toggleDateFilters();
        });
    </script>
</x-app-layout>