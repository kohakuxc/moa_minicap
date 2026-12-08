@extends('admin.layout')

@section('title', 'Inventory & Stock Control')

@section('content')
<style>
    .inv-tabs {
        display: flex; gap: 6px; flex-wrap: wrap;
        padding: 6px; margin-bottom: 20px; background: #fff; border: 1px solid #E5DFD7; border-radius: 14px;
    }
    .inv-tab {
        flex: 1 1 auto; justify-content: center; white-space: nowrap;
        padding: 8px 10px; border-radius: 8px; border: 1px solid transparent; background: transparent;
        font-weight: 600; font-size: 12px; color: #52483F; cursor: pointer; display: inline-flex; align-items: center; gap: 5px;
        text-decoration: none; transition: background 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
    }
    .inv-tab:hover:not(.is-active) { background: #FAF7F2; color: var(--ink); }
    .inv-tab.is-active { background: var(--teal, #4169e1); color: #fff; box-shadow: 0 2px 6px rgba(65, 105, 225, 0.22); }
    .inv-panel-hidden { display: none; }
    .matrix-wrap {
        overflow-x: auto; border: 1px solid #DFD7CD; border-radius: 10px; background: #fff;
        max-width: 100%;
    }
    .matrix-table {
        border-collapse: collapse; width: max-content; min-width: 100%; font-size: 12px;
    }
    .matrix-table th, .matrix-table td {
        border: 1px solid #E2DBD2; padding: 5px 7px; text-align: center; white-space: nowrap;
    }
    .matrix-table thead th {
        background: #F3ECE4; color: #3D342C; font-weight: 700;
    }
    .matrix-table .col-sticky {
        position: sticky; left: 0; z-index: 2; background: #FAF7F3; text-align: left; font-weight: 700; min-width: 170px;
        border-right: 2px solid #D1C7BA;
    }
    .matrix-table thead .col-sticky { background: #E9DFD3; z-index: 3; }
    .matrix-table .col-opening {
        background: #F6F9F9; font-weight: 700; min-width: 72px; border-right: 2px solid #D1C7BA;
    }
    .mpl-neg { color: #C53030; font-weight: 700; }
    .mpl-pos { color: #0F766E; font-weight: 700; }
    .cell-final { font-weight: 600; color: #2D2620; background: #FCFBF9; }
    .inv-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 20px; }
    .inv-grid-2 > section { min-width: 0; overflow: hidden; }
    .inv-form-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 8px; }
    .inv-form-row-wide { display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: 8px; }
    .inv-badge {
        display: inline-block; padding: 2px 7px; border-radius: 999px; font-size: 11px; font-weight: 700;
    }
    .inv-badge-danger { background: rgba(224, 86, 76, 0.14); color: #B91C1C; }
    .inv-badge-warn { background: rgba(217, 119, 6, 0.15); color: #92400E; }
    .inv-badge-ok { background: rgba(100, 188, 180, 0.18); color: #164E63; }
    .inv-input { padding: 8px 10px; border: 1px solid #D5CBC0; border-radius: 8px; font-size: 13px; width: 100%; min-width: 0; box-sizing: border-box; }
    .inv-table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
    .inv-table th, .inv-table td { padding: 8px 7px; border-bottom: 1px solid #EDE6DE; text-align: left; vertical-align: middle; }
    .inv-field-label { display: flex; flex-direction: column; gap: 3px; font-size: 11px; font-weight: 600; color: var(--moa-slate); min-width: 0; }
    .inv-table th { font-size: 11px; text-transform: uppercase; letter-spacing: 0.4px; color: var(--moa-slate); background: #FAF7F3; }
    @media print {
        .admin-sidebar, .patient-mobile-header, .inv-tabs, .no-print { display: none !important; }
        .admin-content { padding: 0 !important; margin: 0 !important; }
        .matrix-wrap { overflow: visible !important; border: none !important; }
        .matrix-table { font-size: 9px !important; }
        .matrix-table th, .matrix-table td { padding: 2px 3px !important; }
        @page { size: landscape; margin: 8mm; }
    }
</style>

<div class="admin-page-head">
    <div>
        <h1>Inventory &amp; <em>stock control.</em></h1>
        <p>12-month annual stock matrix (Months 1–12), FEFO batch &amp; expiration tracking, immutable stock ledger, and supplier procurement.</p>
    </div>
    <div class="no-print" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
        <form method="GET" action="{{ route('admin.inventory.index') }}" style="display: flex; gap: 6px; align-items: center; margin: 0;">
            <input type="hidden" name="tab" id="month_form_tab" value="{{ $activeTab }}">
            <select name="year" class="inv-input" style="width: auto;" onchange="this.form.submit()" aria-label="Select inventory year">
                @for($y = (int) now()->year + 1; $y >= 2022; $y--)
                    <option value="{{ $y }}" @selected($year === $y)>Year {{ $y }}</option>
                @endfor
            </select>
        </form>
        <button type="button" class="button button-quiet" onclick="window.print()">
            <i class="bx bx-printer"></i> Print Annual Sheet
        </button>
        <a href="{{ route('admin.inventory.export-monthly', ['year' => $year]) }}" class="button button-teal">
            <i class="bx bx-download"></i> Export CSV
        </a>
    </div>
</div>

@if(session('success'))
    <p class="portal-feedback no-print" role="status" style="border-left: 4px solid var(--moa-teal); background: rgba(100, 188, 180, 0.12); color: #164e63;">
        <i class="bx bx-check-circle"></i> {{ session('success') }}
    </p>
@endif

@if($errors->any())
    <div class="admin-validation no-print" role="alert">
        <strong>Inventory check failed:</strong>
        <span>{{ $errors->first() }}</span>
    </div>
@endif

<!-- KPI Cards -->
<div class="kpi-grid-5 no-print" style="margin-bottom: 20px;">
    <div class="kpi-card-custom">
        <div class="kpi-header"><span>Active SKUs</span><i class="bx bx-package" style="color: var(--moa-teal);"></i></div>
        <div class="kpi-value">{{ $frames->count() + $items->count() }}</div>
        <div class="kpi-sub">{{ $frames->count() }} frames · {{ $items->count() }} clinical/retail</div>
    </div>
    <div class="kpi-card-custom">
        <div class="kpi-header"><span>Low Stock</span><i class="bx bx-error-alt" style="color: #E0564C;"></i></div>
        <div class="kpi-value" style="color: {{ $lowStockCount > 0 ? '#C53030' : 'inherit' }};">{{ $lowStockCount }}</div>
        <div class="kpi-sub">At or below reorder threshold</div>
    </div>
    <div class="kpi-card-custom">
        <div class="kpi-header"><span>Batch / Expiry Watch</span><i class="bx bx-time-five" style="color: #D97706;"></i></div>
        <div class="kpi-value" style="color: {{ ($expiredBatches->count() + $expiringSoonBatches->count()) > 0 ? '#B45309' : 'inherit' }};">
            {{ $expiredBatches->count() + $expiringSoonBatches->count() }}
        </div>
        <div class="kpi-sub">{{ $expiredBatches->count() }} expired · {{ $expiringSoonBatches->count() }} expiring ≤60d</div>
    </div>
    <div class="kpi-card-custom">
        <div class="kpi-header"><span>Open POs</span><i class="bx bx-receipt" style="color: var(--moa-bronze);"></i></div>
        <div class="kpi-value">{{ $purchaseOrders->whereIn('status', ['ordered', 'partially_received'])->count() }}</div>
        <div class="kpi-sub">Awaiting supplier delivery</div>
    </div>
    @if($canViewCosts && $valuation)
    <div class="kpi-card-custom">
        <div class="kpi-header"><span>Stock Valuation</span><i class="bx bx-lock-alt" style="color: #164E63;"></i></div>
        <div class="kpi-value" style="font-size: 20px;">₱{{ number_format($valuation['retail_total'], 0) }}</div>
        <div class="kpi-sub">Cost basis: ₱{{ number_format($valuation['cost_total'], 0) }} (Admin only)</div>
    </div>
    @endif
</div>

<!-- Module Navigation Tabs -->
<div class="inv-tabs no-print" role="tablist">
    <button type="button" class="inv-tab {{ $activeTab === 'matrix' ? 'is-active' : '' }}" data-inv-tab="matrix">
        <i class="bx bx-table"></i> Annual Stock Sheet ({{ $year }})
    </button>
    <button type="button" class="inv-tab {{ $activeTab === 'catalog' ? 'is-active' : '' }}" data-inv-tab="catalog">
        <i class="bx bx-box"></i> Catalog &amp; Adjustments
    </button>
    <button type="button" class="inv-tab {{ $activeTab === 'frames' ? 'is-active' : '' }}" data-inv-tab="frames">
        <i class="bx bx-glasses"></i> Optical Frames Stock ({{ $frames->count() }})
    </button>
    <button type="button" class="inv-tab {{ $activeTab === 'batches' ? 'is-active' : '' }}" data-inv-tab="batches">
        <i class="bx bx-calendar-exclamation"></i> Batches ({{ $batches->count() }})@if(($expiredBatches->count() + $expiringSoonBatches->count()) > 0)<span class="inv-badge inv-badge-warn" style="margin-left: 2px;">{{ $expiredBatches->count() + $expiringSoonBatches->count() }} alert</span>@endif
    </button>
    <button type="button" class="inv-tab {{ $activeTab === 'ledger' ? 'is-active' : '' }}" data-inv-tab="ledger">
        <i class="bx bx-history"></i> Stock Ledger
    </button>
    <button type="button" class="inv-tab {{ $activeTab === 'suppliers' ? 'is-active' : '' }}" data-inv-tab="suppliers">
        <i class="bx bx-store-alt"></i> Suppliers &amp; POs
    </button>
</div>

<!-- TAB 1: PAPER-STYLE 12-MONTH ANNUAL STOCK MATRIX -->
<div id="tab-matrix" class="{{ $activeTab === 'matrix' ? '' : 'inv-panel-hidden' }}">
    <section class="admin-panel" style="margin-top: 0;">
        <div class="admin-section-head">
            <div>
                <h2>Sheet 1 · Contact Lenses, Eye Drops, Solutions &amp; Accessories — {{ $year }}</h2>
                <p>Mirrors the clinic paper sheet: Beginning <strong>Current Stock</strong> followed by Months <code>1–12</code> (Jan–Dec) net movement (<code>m/pl</code>) and month-end balance (<code>F</code>).</p>
            </div>
        </div>
        <div class="matrix-wrap">
            <table class="matrix-table">
                <thead>
                    <tr>
                        <th class="col-sticky" rowspan="2">Item / Category</th>
                        <th class="col-opening" rowspan="2">Current<br>Stock</th>
                        @for($m = 1; $m <= $matrix['months_in_year']; $m++)
                            <th colspan="2" title="{{ \Carbon\Carbon::create($year, $m, 1)->format('F') }}">{{ $m }}</th>
                        @endfor
                    </tr>
                    <tr>
                        @for($m = 1; $m <= $matrix['months_in_year']; $m++)
                            <th>m/pl</th>
                            <th>F</th>
                        @endfor
                    </tr>
                </thead>
                <tbody>
                    @forelse($matrix['item_rows'] as $row)
                        <tr>
                            <td class="col-sticky">
                                {{ $row['label'] }}
                                @if($row['current_stock'] <= $row['reorder_threshold'])
                                    <span class="inv-badge inv-badge-danger" style="margin-left: 4px;">Low</span>
                                @endif
                            </td>
                            <td class="col-opening">{{ $row['opening_stock'] }}</td>
                            @for($m = 1; $m <= $matrix['months_in_year']; $m++)
                                @php($cell = $row['months'][$m])
                                <td class="{{ ($cell['mpl'] ?? 0) < 0 ? 'mpl-neg' : (($cell['mpl'] ?? 0) > 0 ? 'mpl-pos' : '') }}">
                                    {{ $cell['mpl'] === null ? '' : ($cell['mpl'] > 0 ? '+' . $cell['mpl'] : $cell['mpl']) }}
                                </td>
                                <td class="cell-final">{{ $cell['final'] ?? '' }}</td>
                            @endfor
                        </tr>
                    @empty
                        <tr><td colspan="{{ 2 + ($matrix['months_in_year'] * 2) }}" style="padding: 18px; color: var(--moa-slate);">No retail/clinical items registered yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="admin-panel" style="margin-top: 20px;">
        <div class="admin-section-head">
            <div>
                <h2>Sheet 2 · Price Range of Frames — {{ $year }}</h2>
                <p>Automatically aggregates individual Frame SKUs into standard clinic price tiers and categories across Months <code>1–12</code>.</p>
            </div>
        </div>
        <div class="matrix-wrap">
            <table class="matrix-table">
                <thead>
                    <tr>
                        <th class="col-sticky" rowspan="2">Price Range of Frames</th>
                        <th class="col-opening" rowspan="2">Current<br>Stock</th>
                        @for($m = 1; $m <= $matrix['months_in_year']; $m++)
                            <th colspan="2" title="{{ \Carbon\Carbon::create($year, $m, 1)->format('F') }}">{{ $m }}</th>
                        @endfor
                    </tr>
                    <tr>
                        @for($m = 1; $m <= $matrix['months_in_year']; $m++)
                            <th>m/pl</th>
                            <th>F</th>
                        @endfor
                    </tr>
                </thead>
                <tbody>
                    @foreach($matrix['frame_tier_rows'] as $row)
                        <tr>
                            <td class="col-sticky">
                                {{ $row['label'] }}
                                @if($row['sku_count'] > 0)
                                    <small style="color: var(--moa-slate); font-weight: 400;">({{ $row['sku_count'] }} SKU{{ $row['sku_count'] > 1 ? 's' : '' }})</small>
                                @endif
                            </td>
                            <td class="col-opening">{{ $row['opening_stock'] }}</td>
                            @for($m = 1; $m <= $matrix['months_in_year']; $m++)
                                @php($cell = $row['months'][$m])
                                <td class="{{ ($cell['mpl'] ?? 0) < 0 ? 'mpl-neg' : (($cell['mpl'] ?? 0) > 0 ? 'mpl-pos' : '') }}">
                                    {{ $cell['mpl'] === null ? '' : ($cell['mpl'] > 0 ? '+' . $cell['mpl'] : $cell['mpl']) }}
                                </td>
                                <td class="cell-final">{{ $cell['final'] ?? '' }}</td>
                            @endfor
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="admin-panel" style="margin-top: 20px;">
        <div class="admin-section-head">
            <div>
                <h2>Sheet 3 · Eyewear Glasses &amp; Frames — {{ $year }}</h2>
                <p>Monitors each clinic glasses/frame model individually across Months <code>1–12</code> (net movement <code>m/pl</code> and month-end balance <code>F</code>).</p>
            </div>
        </div>
        <div class="matrix-wrap">
            <table class="matrix-table">
                <thead>
                    <tr>
                        <th class="col-sticky" rowspan="2">Glasses / Frame Model</th>
                        <th class="col-opening" rowspan="2">Current<br>Stock</th>
                        @for($m = 1; $m <= $matrix['months_in_year']; $m++)
                            <th colspan="2" title="{{ \Carbon\Carbon::create($year, $m, 1)->format('F') }}">{{ $m }}</th>
                        @endfor
                    </tr>
                    <tr>
                        @for($m = 1; $m <= $matrix['months_in_year']; $m++)
                            <th>m/pl</th>
                            <th>F</th>
                        @endfor
                    </tr>
                </thead>
                <tbody>
                    @forelse($matrix['frame_rows'] as $row)
                        <tr>
                            <td class="col-sticky">
                                {{ $row['label'] }}
                                <br><small style="color: var(--moa-slate); font-weight: 400;">{{ $row['sku'] }} · ₱{{ number_format($row['retail_price'], 2) }} · Now: {{ $row['current_stock'] }}</small>
                                @if($row['current_stock'] <= $row['reorder_threshold'])
                                    <span class="inv-badge inv-badge-danger" style="margin-left: 4px;">Low</span>
                                @endif
                            </td>
                            <td class="col-opening">{{ $row['opening_stock'] }}</td>
                            @for($m = 1; $m <= $matrix['months_in_year']; $m++)
                                @php($cell = $row['months'][$m])
                                <td class="{{ ($cell['mpl'] ?? 0) < 0 ? 'mpl-neg' : (($cell['mpl'] ?? 0) > 0 ? 'mpl-pos' : '') }}">
                                    {{ $cell['mpl'] === null ? '' : ($cell['mpl'] > 0 ? '+' . $cell['mpl'] : $cell['mpl']) }}
                                </td>
                                <td class="cell-final">{{ $cell['final'] ?? '' }}</td>
                            @endfor
                        </tr>
                    @empty
                        <tr><td colspan="{{ 2 + ($matrix['months_in_year'] * 2) }}" style="padding: 18px; color: var(--moa-slate);">No active eyewear frames registered yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>

<!-- TAB 2: CATALOG, ADJUSTMENTS & CYCLE COUNT -->
<div id="tab-catalog" class="{{ $activeTab === 'catalog' ? '' : 'inv-panel-hidden' }}">
    <div class="inv-grid-2" style="margin-bottom: 20px;">
        <!-- Stock Movement Form -->
        <section class="admin-panel" style="margin-top: 0;">
            <div class="admin-section-head">
                <div>
                    <h2>Record Stock Movement (m/pl)</h2>
                    <p>All changes require a reason code and write to the immutable ledger. Write-offs &amp; adjustments &gt;5 units require Admin.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('admin.inventory.movements.store') }}" data-form-guard data-guard-kicker="Incomplete Stock Movement" data-confirm-title="Confirm stock movement" data-confirm-button="Record Movement" style="display: flex; flex-direction: column; gap: 10px;">
                @csrf
                <input type="hidden" name="_tab" value="catalog">
                <input type="hidden" name="_year" value="{{ $year }}">
                <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 8px;">
                    <select name="stockable_type" id="mv_type" class="inv-input" onchange="syncStockableOptions('mv_type', 'mv_item')">
                        <option value="item">Clinical / Retail Item</option>
                        <option value="frame">Eyewear Frame</option>
                    </select>
                    <select name="stockable_id" id="mv_item" class="inv-input" required></select>
                </div>
                <div class="inv-form-row">
                    <select name="movement_type" class="inv-input" required>
                        <option value="receive">Receive (+)</option>
                        <option value="adjustment">Adjustment (+/-)</option>
                        <option value="return">Return (+)</option>
                        @if($canApproveAdjustments)
                            <option value="damage">Damaged (-)</option>
                            <option value="expired_writeoff">Expired (-)</option>
                        @endif
                    </select>
                    <input type="number" name="quantity_delta" class="inv-input" placeholder="Qty (+/-)" required>
                    <select name="reason_code" class="inv-input" required>
                        @foreach(\App\Models\StockMovement::REASON_CODES as $code => $label)
                            <option value="{{ $code }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="inv-form-row-wide">
                    <label class="inv-field-label">
                        <span>Lot # (optional)</span>
                        <input type="text" name="lot_number" class="inv-input" placeholder="Lot #">
                    </label>
                    <label class="inv-field-label">
                        <span>Expiration Date</span>
                        <input type="date" name="expiration_date" class="inv-input" title="Expiration Date">
                    </label>
                    <label class="inv-field-label">
                        <span>Occurred At (blank = now)</span>
                        <input type="datetime-local" name="occurred_at" class="inv-input">
                    </label>
                </div>
                <textarea name="notes" rows="1" data-auto-grow class="inv-input auto-grow-textarea" placeholder="Notes / receipt reference"></textarea>
                <button type="submit" class="button button-teal">Post Stock Movement</button>
            </form>
        </section>

        <!-- Cycle Count Form -->
        <section class="admin-panel" style="margin-top: 0;">
            <div class="admin-section-head">
                <div>
                    <h2>Physical Cycle Count</h2>
                    <p>Enter the physical shelf count. Variances &le;5 positive units reconcile immediately; negative/large variances require Admin.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('admin.inventory.cycle-count') }}" data-form-guard data-guard-kicker="Incomplete Cycle Count" data-confirm-title="Confirm cycle count" data-confirm-button="Submit Cycle Count" style="display: flex; flex-direction: column; gap: 10px;">
                @csrf
                <input type="hidden" name="_tab" value="catalog">
                <input type="hidden" name="_year" value="{{ $year }}">
                <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 8px;">
                    <select name="stockable_type" id="cc_type" class="inv-input" onchange="syncStockableOptions('cc_type', 'cc_item')">
                        <option value="item">Clinical / Retail Item</option>
                        <option value="frame">Eyewear Frame</option>
                    </select>
                    <select name="stockable_id" id="cc_item" class="inv-input" required></select>
                </div>
                <div style="display: grid; grid-template-columns: minmax(120px, 1fr) 2fr; gap: 8px; align-items: end;">
                    <label class="inv-field-label">
                        <span>Shelf Count</span>
                        <input type="number" name="counted_quantity" min="0" class="inv-input" placeholder="Count" required>
                    </label>
                    <label class="inv-field-label">
                        <span>Notes (optional)</span>
                        <textarea name="notes" rows="1" data-auto-grow class="inv-input auto-grow-textarea" placeholder="Stocktake notes"></textarea>
                    </label>
                </div>
                <button type="submit" class="button button-dark">Reconcile Physical Count</button>
            </form>
        </section>
    </div>

    <!-- Search & Admin New SKU Forms -->
    <section class="admin-panel">
        <div class="admin-section-head" style="flex-wrap: wrap; gap: 12px;">
            <div>
                <h2>Catalog Inventory</h2>
                <p>Frames and clinical/retail stock items. Cost margins and catalog mutations are restricted to Admin.</p>
            </div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                <form method="GET" action="{{ route('admin.inventory.index') }}" style="display: flex; gap: 6px; margin: 0;">
                    <input type="hidden" name="tab" value="catalog">
                    <input type="hidden" name="year" value="{{ $year }}">
                    <input type="text" name="q" value="{{ $search }}" placeholder="Search SKU, brand, name..." class="inv-input" style="width: 210px;">
                    <button type="submit" class="button button-quiet">Filter</button>
                </form>
                @if($canManageCatalog)
                    <details style="position: relative;" data-inv-popover>
                        <summary class="button button-teal" style="cursor: pointer;"><i class="bx bx-plus"></i> New Retail / CL Item</summary>
                        <div style="position: absolute; right: 0; top: 100%; width: min(370px, calc(100vw - 32px)); background: #fff; border: 1px solid #DFD7CD; border-radius: 12px; padding: 16px; box-shadow: 0 10px 28px rgba(0,0,0,0.14); z-index: 30; margin-top: 6px; box-sizing: border-box;">
                            <form method="POST" action="{{ route('admin.inventory.items.store') }}" data-form-guard data-guard-kicker="Incomplete Inventory Item" data-confirm-title="Confirm new inventory item" data-confirm-button="Save Item" style="display: flex; flex-direction: column; gap: 8px;">
                                @csrf
                                <input type="hidden" name="_tab" value="catalog">
                                <input type="hidden" name="_year" value="{{ $year }}">
                                <strong>Register Contact Lens / Drop / Accessory</strong>
                                <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                    <input type="text" name="sku" placeholder="SKU (e.g. CL-NING-01)" class="inv-input" required>
                                    <input type="text" name="barcode" placeholder="Barcode (optional)" class="inv-input">
                                </div>
                                <input type="text" name="name" placeholder="Item Name (e.g. Systane Ultra)" class="inv-input" required>
                                <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                    <select name="category" class="inv-input">
                                        @foreach(\App\Models\InventoryItem::CATEGORIES as $k => $lbl)
                                            <option value="{{ $k }}">{{ $lbl }}</option>
                                        @endforeach
                                    </select>
                                    <select name="unit" class="inv-input">
                                        <option value="pcs">pcs</option>
                                        <option value="bottle">bottle</option>
                                        <option value="box">box</option>
                                        <option value="pack">pack</option>
                                        <option value="pair">pair</option>
                                    </select>
                                </div>
                                <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                    <input type="number" step="0.01" name="retail_price" placeholder="Retail ₱" class="inv-input" required>
                                    <input type="number" step="0.01" name="cost_price" placeholder="Cost ₱" class="inv-input">
                                </div>
                                <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                    <label class="inv-field-label">
                                        <span>Initial Stock</span>
                                        <input type="number" name="stock_quantity" value="0" min="0" class="inv-input" required>
                                    </label>
                                    <label class="inv-field-label">
                                        <span>Reorder Min</span>
                                        <input type="number" name="reorder_threshold" value="5" min="0" class="inv-input" required>
                                    </label>
                                </div>
                                <label style="font-size: 12px; display: flex; align-items: center; gap: 6px;">
                                    <input type="checkbox" name="tracks_batches" value="1" checked> Track Lot # &amp; Expiration Date (FEFO)
                                </label>
                                <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                    <label class="inv-field-label">
                                        <span>Initial Lot #</span>
                                        <input type="text" name="lot_number" placeholder="Lot #" class="inv-input">
                                    </label>
                                    <label class="inv-field-label">
                                        <span>Expiration Date</span>
                                        <input type="date" name="expiration_date" class="inv-input">
                                    </label>
                                </div>
                                <select name="supplier_id" class="inv-input">
                                    <option value="">-- Supplier (Optional) --</option>
                                    @foreach($suppliers as $sup)
                                        <option value="{{ $sup->id }}">{{ $sup->name }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="button button-teal">Save Retail Item</button>
                            </form>
                        </div>
                    </details>

                    <details style="position: relative;" data-inv-popover>
                        <summary class="button button-quiet" style="cursor: pointer;"><i class="bx bx-plus"></i> New Frame SKU</summary>
                        <div style="position: absolute; right: 0; top: 100%; width: min(370px, calc(100vw - 32px)); background: #fff; border: 1px solid #DFD7CD; border-radius: 12px; padding: 16px; box-shadow: 0 10px 28px rgba(0,0,0,0.14); z-index: 30; margin-top: 6px; box-sizing: border-box;">
                            <form method="POST" action="{{ route('admin.inventory.frames.store') }}" data-form-guard data-guard-kicker="Incomplete Frame SKU" data-confirm-title="Confirm new eyewear frame" data-confirm-button="Save Frame SKU" style="display: flex; flex-direction: column; gap: 8px;">
                                @csrf
                                <input type="hidden" name="_tab" value="catalog">
                                <input type="hidden" name="_year" value="{{ $year }}">
                                <strong>Register Frame SKU</strong>
                                <input type="text" name="sku" placeholder="SKU (e.g. MOA-FR-3000-01)" class="inv-input" required>
                                <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                    <input type="text" name="brand" placeholder="Brand" class="inv-input" required>
                                    <input type="text" name="model_name" placeholder="Model" class="inv-input" required>
                                </div>
                                <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                    <select name="category" class="inv-input">
                                        <option value="spectacle">Spectacle</option>
                                        <option value="sunglasses">Sunglasses</option>
                                        <option value="reading">Reading</option>
                                        <option value="kids">Kids</option>
                                    </select>
                                    <select name="price_tier_label" class="inv-input">
                                        <option value="">Auto Price Tier</option>
                                        @foreach(\App\Models\Frame::STANDARD_PRICE_TIERS as $tier)
                                            <option value="{{ $tier }}">{{ $tier }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px;">
                                    <label class="inv-field-label"><span>Shape</span><input type="text" name="shape" value="rectangular" class="inv-input" required></label>
                                    <label class="inv-field-label"><span>Material</span><input type="text" name="material" value="acetate" class="inv-input" required></label>
                                    <label class="inv-field-label"><span>Color</span><input type="text" name="color" value="black" class="inv-input" required></label>
                                </div>
                                <div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px;">
                                    <label class="inv-field-label"><span>Eye</span><input type="number" name="eye_size" value="52" class="inv-input" required></label>
                                    <label class="inv-field-label"><span>Bridge</span><input type="number" name="bridge_size" value="18" class="inv-input" required></label>
                                    <label class="inv-field-label"><span>Temple</span><input type="number" name="temple_length" value="140" class="inv-input" required></label>
                                </div>
                                <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                    <input type="number" step="0.01" name="retail_price" placeholder="Retail ₱" class="inv-input" required>
                                    <input type="number" step="0.01" name="cost_price" placeholder="Cost ₱" class="inv-input">
                                </div>
                                <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                    <label class="inv-field-label"><span>Initial Stock</span><input type="number" name="stock_quantity" value="5" min="0" class="inv-input" required></label>
                                    <label class="inv-field-label"><span>Reorder Min</span><input type="number" name="reorder_threshold" value="3" min="0" class="inv-input" required></label>
                                </div>
                                <input type="hidden" name="gender" value="unisex">
                                <button type="submit" class="button button-teal">Save Frame SKU</button>
                            </form>
                        </div>
                    </details>
                @endif
            </div>
        </div>

        <h3 style="margin: 12px 0 8px;">Clinical &amp; Retail Items (Contact Lenses, Drops, Solutions, Accessories)</h3>
        <div style="overflow-x: auto; margin-bottom: 22px;">
            <table class="inv-table">
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Item</th>
                        <th>Category</th>
                        <th>On Hand / Avail</th>
                        <th>Retail</th>
                        @if($canViewCosts)<th>Cost</th>@endif
                        <th>Batches</th>
                        @if($canManageCatalog)<th>Admin Controls</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $it)
                    <tr>
                        <td><code>{{ $it->sku }}</code></td>
                        <td><strong>{{ $it->name }}</strong><br><small style="color: var(--moa-slate);">Unit: {{ $it->unit }} · Min: {{ $it->reorder_threshold }}</small></td>
                        <td>{{ \App\Models\InventoryItem::CATEGORIES[$it->category] ?? ucfirst($it->category) }}</td>
                        <td>
                            <span class="inv-badge {{ $it->isLowStock() ? 'inv-badge-danger' : 'inv-badge-ok' }}">
                                {{ $it->stock_quantity }} ({{ $it->availableStock() }} avail)
                            </span>
                        </td>
                        <td>₱{{ number_format($it->retail_price, 2) }}</td>
                        @if($canViewCosts)
                            <td>{{ $it->cost_price !== null ? '₱' . number_format($it->cost_price, 2) : '—' }}</td>
                        @endif
                        <td>
                            @if($it->tracks_batches)
                                <small>{{ $it->activeBatches->count() }} active lot(s)</small>
                            @else
                                <small style="color: var(--moa-slate);">No batch</small>
                            @endif
                        </td>
                        @if($canManageCatalog)
                        <td>
                            <div style="display: flex; gap: 4px; align-items: center; flex-wrap: wrap;">
                                <form method="POST" action="{{ route('admin.inventory.items.pricing', $it) }}" style="display: flex; gap: 4px; margin: 0;">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="_tab" value="catalog">
                                    <input type="hidden" name="_year" value="{{ $year }}">
                                    <input type="number" step="0.01" name="retail_price" value="{{ $it->retail_price }}" class="inv-input" style="width: 74px; padding: 4px 5px; font-size: 12px;" title="Retail Price">
                                    <input type="number" name="reorder_threshold" value="{{ $it->reorder_threshold }}" class="inv-input" style="width: 48px; padding: 4px 5px; font-size: 12px;" title="Reorder Min">
                                    <button type="submit" class="button button-quiet" style="padding: 4px 7px; font-size: 11px;">Save</button>
                                </form>
                                <form method="POST" action="{{ route('admin.inventory.items.archive', $it) }}" onsubmit="return confirm('Archive {{ $it->name }}?')" style="margin: 0;">
                                    @csrf @method('DELETE')
                                    <input type="hidden" name="_tab" value="catalog">
                                    <input type="hidden" name="_year" value="{{ $year }}">
                                    <button type="submit" class="button button-quiet" style="padding: 4px 7px; font-size: 11px; color: #C53030;">Archive</button>
                                </form>
                            </div>
                        </td>
                        @endif
                    </tr>
                    @empty
                    <tr><td colspan="8">No retail items match your search.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <h3 style="margin: 12px 0 8px;">Eyewear Frame SKUs (Mapped to Price Tiers)</h3>
        <div style="overflow-x: auto;">
            <table class="inv-table">
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Frame</th>
                        <th>Matrix Tier</th>
                        <th>On Hand / Avail</th>
                        <th>Retail</th>
                        @if($canViewCosts)<th>Cost</th>@endif
                        @if($canManageCatalog)<th>Admin Controls</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($frames as $fr)
                    <tr>
                        <td><code>{{ $fr->sku }}</code></td>
                        <td>
                            <strong>{{ $fr->brand }} — {{ $fr->model_name }}</strong>
                            <br><small style="color: var(--moa-slate);">{{ $fr->eye_size }}-{{ $fr->bridge_size }}-{{ $fr->temple_length }} · {{ ucfirst($fr->color) }} · Min: {{ $fr->reorder_threshold }}</small>
                        </td>
                        <td><span class="staff-role-badge">{{ $fr->resolvedPriceTierLabel() }}</span></td>
                        <td>
                            <span class="inv-badge {{ $fr->isLowStock() ? 'inv-badge-danger' : 'inv-badge-ok' }}">
                                {{ $fr->stock_quantity }} ({{ $fr->availableStock() }} avail)
                            </span>
                        </td>
                        <td>₱{{ number_format($fr->retail_price, 2) }}</td>
                        @if($canViewCosts)
                            <td>{{ $fr->cost_price !== null ? '₱' . number_format($fr->cost_price, 2) : '—' }}</td>
                        @endif
                        @if($canManageCatalog)
                        <td>
                            <div style="display: flex; gap: 4px; align-items: center; flex-wrap: wrap;">
                                <form method="POST" action="{{ route('admin.inventory.frames.pricing', $fr) }}" style="display: flex; gap: 4px; margin: 0;">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="_tab" value="catalog">
                                    <input type="hidden" name="_year" value="{{ $year }}">
                                    <input type="number" step="0.01" name="retail_price" value="{{ $fr->retail_price }}" class="inv-input" style="width: 74px; padding: 4px 5px; font-size: 12px;" title="Retail Price">
                                    <input type="number" name="reorder_threshold" value="{{ $fr->reorder_threshold }}" class="inv-input" style="width: 48px; padding: 4px 5px; font-size: 12px;" title="Reorder Min">
                                    <button type="submit" class="button button-quiet" style="padding: 4px 7px; font-size: 11px;">Save</button>
                                </form>
                                <form method="POST" action="{{ route('admin.inventory.frames.archive', $fr) }}" onsubmit="return confirm('Archive frame {{ $fr->sku }}?')" style="margin: 0;">
                                    @csrf @method('DELETE')
                                    <input type="hidden" name="_tab" value="catalog">
                                    <input type="hidden" name="_year" value="{{ $year }}">
                                    <button type="submit" class="button button-quiet" style="padding: 4px 7px; font-size: 11px; color: #C53030;">Archive</button>
                                </form>
                            </div>
                        </td>
                        @endif
                    </tr>
                    @empty
                    <tr><td colspan="7">No frames match your search.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>

<!-- TAB 2B: OPTICAL FRAMES STOCK -->
<div id="tab-frames" class="{{ $activeTab === 'frames' ? '' : 'inv-panel-hidden' }}">
    <section class="admin-panel" style="margin-top: 0;">
        <div class="admin-section-head" style="flex-wrap: wrap; gap: 14px;">
            <div>
                <h2>Optical frames stock</h2>
                <p>Quick frame stock lookup, new SKU registration, and +5 unit restock controls.</p>
            </div>
            <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                <form method="GET" action="{{ route('admin.inventory.index') }}" style="display: flex; gap: 6px; margin: 0;">
                    <input type="hidden" name="tab" value="frames">
                    <input type="hidden" name="year" value="{{ $year }}">
                    <input type="text" name="q" value="{{ $search }}" placeholder="Search SKU, brand, model..." class="inv-input" style="width: 210px;">
                    <button type="submit" class="button button-quiet">Filter</button>
                    @if($search !== '')
                        <a href="{{ route('admin.inventory.index', ['tab' => 'frames', 'year' => $year]) }}" class="button button-quiet">Reset</a>
                    @endif
                </form>
                @if($canManageCatalog)
                <details style="position: relative;" data-inv-popover>
                    <summary class="button button-teal" style="cursor: pointer;"><i class="bx bx-plus"></i> New Frame SKU</summary>
                    <div style="position: absolute; right: 0; top: 100%; width: min(380px, calc(100vw - 32px)); background: #fff; border: 1px solid #DFD7CD; border-radius: 12px; padding: 18px; box-shadow: 0 10px 28px rgba(0,0,0,0.14); z-index: 30; margin-top: 6px; box-sizing: border-box;">
                        <form method="POST" action="{{ route('admin.inventory.frames.store') }}" data-form-guard data-guard-kicker="Incomplete Frame SKU" data-confirm-title="Confirm new eyewear frame" data-confirm-button="Save Frame SKU" style="display: flex; flex-direction: column; gap: 8px;">
                            @csrf
                            <input type="hidden" name="_tab" value="frames">
                            <input type="hidden" name="_year" value="{{ $year }}">
                            <div style="font-weight: 700; font-size: 13px; margin-bottom: 4px;">Register Eyewear Frame</div>
                            <input type="text" name="sku" placeholder="SKU (e.g. MOA-AT-009)" required class="inv-input" style="font-size: 12px;">
                            <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                <input type="text" name="brand" placeholder="Brand" required class="inv-input" style="font-size: 12px;">
                                <input type="text" name="model_name" placeholder="Model Name" required class="inv-input" style="font-size: 12px;">
                            </div>
                            <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                <select name="category" class="inv-input" style="font-size: 12px;">
                                    <option value="spectacle">Spectacle</option>
                                    <option value="sunglasses">Sunglasses</option>
                                    <option value="reading">Reading</option>
                                    <option value="kids">Kids</option>
                                </select>
                                <select name="shape" class="inv-input" style="font-size: 12px;">
                                    <option value="rectangular">Rectangular</option>
                                    <option value="round">Round</option>
                                    <option value="cat-eye">Cat-Eye</option>
                                    <option value="aviator">Aviator</option>
                                    <option value="geometric">Geometric</option>
                                </select>
                            </div>
                            <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                <input type="text" name="material" placeholder="Material (e.g. titanium)" value="acetate" required class="inv-input" style="font-size: 12px;">
                                <input type="text" name="color" placeholder="Color" value="Black" required class="inv-input" style="font-size: 12px;">
                            </div>
                            <div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px;">
                                <input type="number" name="eye_size" placeholder="Eye mm" value="52" required class="inv-input" style="font-size: 12px;">
                                <input type="number" name="bridge_size" placeholder="Bridge mm" value="18" required class="inv-input" style="font-size: 12px;">
                                <input type="number" name="temple_length" placeholder="Temple mm" value="140" required class="inv-input" style="font-size: 12px;">
                            </div>
                            <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                <input type="number" step="0.01" name="retail_price" placeholder="Retail (PHP)" required class="inv-input" style="font-size: 12px;">
                                <input type="number" step="0.01" name="cost_price" placeholder="Cost (PHP)" class="inv-input" style="font-size: 12px;">
                            </div>
                            <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px;">
                                <input type="number" name="stock_quantity" placeholder="Initial Stock" value="10" required class="inv-input" style="font-size: 12px;">
                                <input type="number" name="reorder_threshold" placeholder="Safe Threshold" value="4" required class="inv-input" style="font-size: 12px;">
                            </div>
                            <input type="text" name="supplier_name" placeholder="Supplier / Artisan Vendor" class="inv-input" style="font-size: 12px;">
                            <input type="hidden" name="gender" value="unisex">
                            <button type="submit" class="button button-teal" style="font-size: 12px; margin-top: 4px;">Save Frame SKU</button>
                        </form>
                    </div>
                </details>
                @endif
            </div>
        </div>

        <div class="admin-record-list">
            @forelse($frames as $fr)
            <div class="admin-record" style="display: flex; justify-content: space-between; align-items: center; padding: 12px 14px; gap: 12px; flex-wrap: wrap;">
                <div>
                    <div style="font-weight: 700; font-size: 14px;">{{ $fr->brand }} — {{ $fr->model_name }}</div>
                    <small style="color: var(--moa-slate);">
                        SKU: {{ $fr->sku }} · {{ $fr->eye_size }}-{{ $fr->bridge_size }}-{{ $fr->temple_length }} · {{ ucfirst($fr->material) }} · {{ ucfirst($fr->color) }}
                    </small>
                    <div style="font-weight: 600; color: var(--moa-bronze); font-size: 13px; margin-top: 2px;">
                        ₱{{ number_format($fr->retail_price, 2) }}
                    </div>
                </div>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <span class="record-status" style="{{ $fr->isLowStock() ? 'background: rgba(224, 86, 76, 0.15); color: #C53030; font-weight: 700;' : '' }}">
                        {{ $fr->stock_quantity }} in stock
                    </span>
                    <form method="POST" action="{{ route('admin.dispensing.frames.adjust', $fr) }}" style="display: flex; gap: 4px; margin: 0;">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="adjustment" value="5">
                        <button type="submit" class="button button-quiet" title="Restock +5 units" style="font-size: 11px; padding: 4px 8px;">
                            +5
                        </button>
                    </form>
                </div>
            </div>
            @empty
            <div class="admin-empty">No optical frames match your search.</div>
            @endforelse
        </div>
    </section>
</div>

<!-- TAB 3: LOT / BATCH & EXPIRATION TRACKING -->
<div id="tab-batches" class="{{ $activeTab === 'batches' ? '' : 'inv-panel-hidden' }}">
    <section class="admin-panel" style="margin-top: 0;">
        <div class="admin-section-head">
            <div>
                <h2>Lot / Batch &amp; Expiration Control (FEFO)</h2>
                <p>Contact lenses, eye drops, and solutions deduct automatically from the earliest expiring unexpired batch first.</p>
            </div>
        </div>
        <div style="overflow-x: auto;">
            <table class="inv-table">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Lot Number</th>
                        <th>Expiration Date</th>
                        <th>Status</th>
                        <th>Remaining</th>
                        @if($canApproveAdjustments)<th>Action</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($batches as $batch)
                    <tr>
                        <td><strong>{{ $batch->item?->name ?? 'Unknown' }}</strong><br><small>{{ $batch->item?->sku }}</small></td>
                        <td><code>{{ $batch->lot_number }}</code></td>
                        <td>{{ $batch->expiration_date ? $batch->expiration_date->format('M d, Y') : 'No Expiry' }}</td>
                        <td>
                            @if($batch->isExpired())
                                <span class="inv-badge inv-badge-danger">Expired</span>
                            @elseif($batch->isExpiringSoon(60))
                                <span class="inv-badge inv-badge-warn">Expiring Soon</span>
                            @else
                                <span class="inv-badge inv-badge-ok">Healthy</span>
                            @endif
                        </td>
                        <td><strong>{{ $batch->quantity_remaining }}</strong> / {{ $batch->quantity_received }}</td>
                        @if($canApproveAdjustments)
                        <td>
                            <form method="POST" action="{{ route('admin.inventory.movements.store') }}" style="margin: 0;" onsubmit="return confirm('Write off remaining {{ $batch->quantity_remaining }} units of lot {{ $batch->lot_number }}?')">
                                @csrf
                                <input type="hidden" name="_tab" value="batches">
                                <input type="hidden" name="_year" value="{{ $year }}">
                                <input type="hidden" name="stockable_type" value="item">
                                <input type="hidden" name="stockable_id" value="{{ $batch->inventory_item_id }}">
                                <input type="hidden" name="batch_id" value="{{ $batch->id }}">
                                <input type="hidden" name="movement_type" value="expired_writeoff">
                                <input type="hidden" name="quantity_delta" value="-{{ $batch->quantity_remaining }}">
                                <input type="hidden" name="reason_code" value="expired">
                                <input type="hidden" name="notes" value="Lot {{ $batch->lot_number }} write-off">
                                <button type="submit" class="button button-quiet" style="font-size: 11px; color: #B91C1C;">Write Off Lot</button>
                            </form>
                        </td>
                        @endif
                    </tr>
                    @empty
                    <tr><td colspan="6">No active inventory batches found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>

<!-- TAB 4: IMMUTABLE STOCK MOVEMENT LEDGER -->
<div id="tab-ledger" class="{{ $activeTab === 'ledger' ? '' : 'inv-panel-hidden' }}">
    <section class="admin-panel" style="margin-top: 0;">
        <div class="admin-section-head">
            <div>
                <h2>Immutable Stock Movement Ledger</h2>
                <p>Append-only audit trail of every receipt, POS dispensing deduction, refund restock, write-off, and cycle count.</p>
            </div>
        </div>
        <div style="overflow-x: auto;">
            <table class="inv-table">
                <thead>
                    <tr>
                        <th>Occurred</th>
                        <th>Item</th>
                        <th>Lot #</th>
                        <th>Type</th>
                        <th>m/pl</th>
                        <th>Balance</th>
                        <th>Reason / Notes</th>
                        <th>Staff</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentMovements as $mv)
                    <tr>
                        <td><small>{{ $mv->occurred_at->format('M d, Y H:i:s') }} {{ config('app.timezone') }}</small></td>
                        <td>
                            @if($mv->stockable instanceof \App\Models\Frame)
                                <strong>{{ $mv->stockable->brand }} {{ $mv->stockable->model_name }}</strong>
                            @elseif($mv->stockable)
                                <strong>{{ $mv->stockable->name }}</strong>
                            @else
                                <em>Archived SKU</em>
                            @endif
                        </td>
                        <td><code>{{ $mv->batch?->lot_number ?? '—' }}</code></td>
                        <td><span class="staff-role-badge">{{ \App\Models\StockMovement::TYPES[$mv->movement_type] ?? $mv->movement_type }}</span></td>
                        <td class="{{ $mv->quantity_delta < 0 ? 'mpl-neg' : 'mpl-pos' }}">
                            {{ $mv->quantity_delta > 0 ? '+' . $mv->quantity_delta : $mv->quantity_delta }}
                        </td>
                        <td><strong>{{ $mv->balance_after }}</strong></td>
                        <td>
                            <small>{{ \App\Models\StockMovement::REASON_CODES[$mv->reason_code] ?? $mv->reason_code }}</small>
                            @if($mv->notes)<br><small style="color: var(--moa-slate);">{{ $mv->notes }}</small>@endif
                        </td>
                        <td>
                            <small>{{ $mv->performer?->name ?? 'System' }}</small>
                            @if($mv->approver)<br><small style="color: #0F766E;">Approved: {{ $mv->approver->name }}</small>@endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8">No stock movements recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>

<!-- TAB 5: SUPPLIERS & PURCHASE ORDERS -->
<div id="tab-suppliers" class="{{ $activeTab === 'suppliers' ? '' : 'inv-panel-hidden' }}">
    <div class="inv-grid-2" style="margin-bottom: 20px;">
        @if($canManageCatalog)
        <section class="admin-panel" style="margin-top: 0;">
            <div class="admin-section-head">
                <div><h2>Register Supplier</h2><p>Admin-only supplier master directory.</p></div>
            </div>
            <form method="POST" action="{{ route('admin.inventory.suppliers.store') }}" data-form-guard data-guard-kicker="Incomplete Supplier Form" data-confirm-title="Confirm new supplier" data-confirm-button="Add Supplier" style="display: flex; flex-direction: column; gap: 8px;">
                @csrf
                <input type="hidden" name="_tab" value="suppliers">
                <input type="hidden" name="_year" value="{{ $year }}">
                <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 8px;">
                    <label class="inv-field-label"><span>Supplier Name *</span><input type="text" name="name" placeholder="Supplier Name" class="inv-input" required></label>
                    <label class="inv-field-label"><span>Supplier Code</span><input type="text" name="code" placeholder="e.g. SUP-ALC" class="inv-input"></label>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
                    <label class="inv-field-label"><span>Contact Person</span><input type="text" name="contact_person" placeholder="Contact Person" class="inv-input"></label>
                    <label class="inv-field-label"><span>Phone</span><input type="text" name="phone" placeholder="Phone" class="inv-input"></label>
                </div>
                <div style="display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 8px;">
                    <label class="inv-field-label"><span>Email</span><input type="email" name="email" placeholder="Email" class="inv-input"></label>
                    <label class="inv-field-label"><span>Terms</span><input type="text" name="payment_terms" placeholder="Net 30" class="inv-input"></label>
                    <label class="inv-field-label"><span>Lead Days</span><input type="number" name="lead_time_days" value="7" min="0" class="inv-input"></label>
                </div>
                <button type="submit" class="button button-teal">Add Supplier</button>
            </form>
        </section>
        @endif

        <section class="admin-panel" style="margin-top: 0;">
            <div class="admin-section-head">
                <div><h2>Create Purchase Order</h2><p>Order restocks from an active supplier.</p></div>
            </div>
            <form method="POST" action="{{ route('admin.inventory.purchase-orders.store') }}" data-form-guard data-guard-kicker="Incomplete Purchase Order" data-confirm-title="Confirm purchase order" data-confirm-button="Issue Purchase Order" style="display: flex; flex-direction: column; gap: 8px;">
                @csrf
                <input type="hidden" name="_tab" value="suppliers">
                <input type="hidden" name="_year" value="{{ $year }}">
                <label class="inv-field-label">
                    <span>Supplier *</span>
                    <select name="supplier_id" class="inv-input" required>
                        <option value="">-- Select Supplier --</option>
                        @foreach($suppliers as $sup)
                            <option value="{{ $sup->id }}">{{ $sup->name }} ({{ $sup->lead_time_days }}d lead)</option>
                        @endforeach
                    </select>
                </label>
                <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 8px;">
                    <label class="inv-field-label">
                        <span>Item Type</span>
                        <select name="stockable_type" id="po_type" class="inv-input" onchange="syncStockableOptions('po_type', 'po_item')">
                            <option value="item">Clinical / Retail Item</option>
                            <option value="frame">Eyewear Frame</option>
                        </select>
                    </label>
                    <label class="inv-field-label">
                        <span>Catalog Item *</span>
                        <select name="stockable_id" id="po_item" class="inv-input" required></select>
                    </label>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px;">
                    <label class="inv-field-label"><span>Qty Ordered *</span><input type="number" name="quantity_ordered" min="1" value="10" class="inv-input" required></label>
                    <label class="inv-field-label"><span>Unit Cost (₱) *</span><input type="number" step="0.01" name="unit_cost" min="0" value="0" class="inv-input" required></label>
                    <label class="inv-field-label"><span>Expected Date</span><input type="date" name="expected_at" class="inv-input"></label>
                </div>
                <textarea name="notes" rows="1" data-auto-grow placeholder="PO notes" class="inv-input auto-grow-textarea"></textarea>
                <button type="submit" class="button button-dark">Issue Purchase Order</button>
            </form>
        </section>
    </div>

    <section class="admin-panel">
        <div class="admin-section-head">
            <div><h2>Purchase Orders &amp; Delivery Receiving</h2><p>Receive partial or full deliveries with lot numbers &amp; expiration dates.</p></div>
        </div>
        <div class="admin-record-list">
            @forelse($purchaseOrders as $po)
            <div class="admin-record" style="display: block; padding: 14px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <div>
                        <strong>{{ $po->po_number }}</strong> — {{ $po->supplier?->name }}
                        <span class="staff-role-badge">{{ strtoupper(str_replace('_', ' ', $po->status)) }}</span>
                    </div>
                    <small style="color: var(--moa-slate);">
                        Issued {{ $po->created_at?->format('M d, Y') }} · Expected: {{ $po->expected_at?->format('M d, Y') ?? 'TBD' }}
                    </small>
                </div>
                @if(in_array($po->status, ['ordered', 'partially_received']))
                <form method="POST" action="{{ route('admin.inventory.purchase-orders.receive', $po) }}" style="display: flex; flex-direction: column; gap: 8px;">
                    @csrf
                    <input type="hidden" name="_tab" value="suppliers">
                    <input type="hidden" name="_year" value="{{ $year }}">
                    @foreach($po->items as $poItem)
                        @php($label = $poItem->stockable instanceof \App\Models\Frame ? "{$poItem->stockable->brand} {$poItem->stockable->model_name}" : ($poItem->stockable?->name ?? 'Item'))
                        @php($needsBatch = $poItem->stockable instanceof \App\Models\InventoryItem && $poItem->stockable->tracks_batches)
                        <div style="display: grid; grid-template-columns: 2fr 1fr 1fr 1fr; gap: 8px; align-items: end; background: #FAF7F3; padding: 8px; border-radius: 8px;">
                            <div>
                                <strong>{{ $label }}</strong>
                                <br><small>Ordered: {{ $poItem->quantity_ordered }} · Received: {{ $poItem->quantity_received }}</small>
                            </div>
                            <label class="inv-field-label"><span>Receive Qty</span><input type="number" name="items[{{ $poItem->id }}][receive_qty]" min="0" max="{{ $poItem->remainingToReceive() }}" value="{{ $poItem->remainingToReceive() }}" class="inv-input"></label>
                            <label class="inv-field-label"><span>{{ $needsBatch ? 'Lot # *' : 'Lot # (opt)' }}</span><input type="text" name="items[{{ $poItem->id }}][lot_number]" class="inv-input" placeholder="Lot #" {{ $needsBatch ? 'required' : '' }}></label>
                            <label class="inv-field-label"><span>Expiration Date</span><input type="date" name="items[{{ $poItem->id }}][expiration_date]" class="inv-input"></label>
                        </div>
                    @endforeach
                    <div style="text-align: right;">
                        <button type="submit" class="button button-teal" style="font-size: 12px;">Confirm Delivery &amp; Post Stock</button>
                    </div>
                </form>
                @else
                    @foreach($po->items as $poItem)
                        @php($label = $poItem->stockable instanceof \App\Models\Frame ? "{$poItem->stockable->brand} {$poItem->stockable->model_name}" : ($poItem->stockable?->name ?? 'Item'))
                        <small>{{ $label }} — {{ $poItem->quantity_received }}/{{ $poItem->quantity_ordered }} received</small>
                    @endforeach
                @endif
            </div>
            @empty
            <div class="admin-empty">No purchase orders created yet.</div>
            @endforelse
        </div>
    </section>
</div>

<script>
const invCatalogData = {
    item: @json($items->map(fn ($i) => ['id' => $i->id, 'label' => "{$i->name} ({$i->sku}) [{$i->stock_quantity} on hand]"])->values()),
    frame: @json($frames->map(fn ($f) => ['id' => $f->id, 'label' => "{$f->brand} {$f->model_name} ({$f->sku}) [{$f->stock_quantity} on hand]"])->values()),
};

function syncStockableOptions(typeId, selectId) {
    const typeEl = document.getElementById(typeId);
    const selectEl = document.getElementById(selectId);
    if (!typeEl || !selectEl) return;
    const rows = invCatalogData[typeEl.value] || [];
    selectEl.innerHTML = rows.map(r => `<option value="${r.id}">${r.label.replace(/</g, '&lt;')}</option>`).join('');
}

document.addEventListener('DOMContentLoaded', () => {
    syncStockableOptions('mv_type', 'mv_item');
    syncStockableOptions('cc_type', 'cc_item');
    syncStockableOptions('po_type', 'po_item');

    document.querySelectorAll('[data-inv-tab]').forEach(btn => {
        btn.addEventListener('click', () => {
            const target = btn.getAttribute('data-inv-tab');
            document.querySelectorAll('[data-inv-tab]').forEach(b => b.classList.remove('is-active'));
            btn.classList.add('is-active');
            ['matrix', 'catalog', 'frames', 'batches', 'ledger', 'suppliers'].forEach(name => {
                const el = document.getElementById('tab-' + name);
                if (el) el.classList.toggle('inv-panel-hidden', name !== target);
            });
            const tabField = document.getElementById('month_form_tab');
            if (tabField) tabField.value = target;
            const url = new URL(window.location.href);
            url.searchParams.set('tab', target);
            window.history.replaceState(null, '', url.toString());
        });
    });

    const popovers = Array.from(document.querySelectorAll('[data-inv-popover]'));
    popovers.forEach(details => {
        details.addEventListener('toggle', () => {
            if (details.open) {
                popovers.forEach(other => {
                    if (other !== details) other.open = false;
                });
            }
        });
    });
    document.addEventListener('click', (event) => {
        popovers.forEach(details => {
            if (details.open && !details.contains(event.target)) {
                details.open = false;
            }
        });
    });
});
</script>
@endsection
