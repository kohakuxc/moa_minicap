@extends('admin.layout')

@section('title', 'Inventory Alerts')

@section('content')
<div class="admin-page-head">
    <div>
        <h1>Inventory <em>alerts &amp; expiry watch.</em></h1>
        <p>Frames and clinical/retail stock at or below reorder threshold, plus expired and expiring-soon FEFO batches.</p>
    </div>
    <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
        <a href="{{ route('admin.inventory.index', ['tab' => 'suppliers']) }}" class="button button-quiet">
            <i class="bx bx-store-alt"></i> Open Suppliers &amp; POs
        </a>
        <a href="{{ route('admin.inventory.index', ['tab' => 'catalog']) }}" class="button button-teal">
            <i class="bx bx-package"></i> Manage Stock
        </a>
    </div>
</div>

<!-- Alert KPIs -->
<div class="kpi-grid-5" style="margin-bottom: 22px;">
    <div class="kpi-card-custom kpi-inventory">
        <div class="kpi-header"><span>Low Stock Frames</span><i class="bx bx-glasses" style="color: #E0564C;"></i></div>
        <div class="kpi-value" style="color: {{ $lowStockFrames->isNotEmpty() ? '#C53030' : 'inherit' }};">{{ $lowStockFrames->count() }}</div>
        <div class="kpi-sub">Frames at or below threshold</div>
    </div>
    <div class="kpi-card-custom kpi-inventory">
        <div class="kpi-header"><span>Low Stock Items</span><i class="bx bx-droplet" style="color: #E0564C;"></i></div>
        <div class="kpi-value" style="color: {{ $lowStockItems->isNotEmpty() ? '#C53030' : 'inherit' }};">{{ $lowStockItems->count() }}</div>
        <div class="kpi-sub">Contact lenses, drops &amp; solutions</div>
    </div>
    <div class="kpi-card-custom kpi-noshow">
        <div class="kpi-header"><span>Expired Batches</span><i class="bx bx-error-circle" style="color: #B91C1C;"></i></div>
        <div class="kpi-value" style="color: {{ $expiredBatches->isNotEmpty() ? '#B91C1C' : 'inherit' }};">{{ $expiredBatches->count() }}</div>
        <div class="kpi-sub">Requires immediate quarantine/write-off</div>
    </div>
    <div class="kpi-card-custom kpi-lab">
        <div class="kpi-header"><span>Expiring ≤ 60 Days</span><i class="bx bx-time-five" style="color: #D97706;"></i></div>
        <div class="kpi-value" style="color: {{ $expiringSoonBatches->isNotEmpty() ? '#B45309' : 'inherit' }};">{{ $expiringSoonBatches->count() }}</div>
        <div class="kpi-sub">Prioritize FEFO dispensing</div>
    </div>
</div>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 22px;">
    <!-- Low Stock Frames -->
    <section class="admin-panel" style="margin-top: 0; border-left: 4px solid #E0564C;">
        <div class="admin-section-head">
            <div>
                <h2>Low-Stock Eyewear Frames</h2>
                <p>Frames at or below reorder threshold.</p>
            </div>
        </div>
        <div class="admin-record-list">
            @forelse($lowStockFrames as $frame)
            <div class="admin-record" style="display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                <div>
                    <strong>{{ $frame->brand }} — {{ $frame->model_name }}</strong>
                    <div style="font-size: 12px; color: var(--moa-slate);">
                        SKU: {{ $frame->sku }} · {{ ucfirst($frame->material) }} · Supplier: {{ $frame->supplier?->name ?: ($frame->supplier_name ?: 'Internal') }}
                    </div>
                </div>
                <div style="text-align: right;">
                    <span class="record-status" style="background: rgba(224, 86, 76, 0.14); color: #B91C1C; font-weight: 700;">
                        {{ $frame->stock_quantity }} left (Min: {{ $frame->reorder_threshold }})
                    </span>
                    <div style="font-size: 11px; color: var(--moa-slate); margin-top: 3px;">Retail: ₱{{ number_format($frame->retail_price, 2) }}</div>
                </div>
            </div>
            @empty
            <div class="admin-empty">All active frames are above their reorder threshold.</div>
            @endforelse
        </div>
    </section>

    <!-- Low Stock Clinical & Retail Items -->
    <section class="admin-panel" style="margin-top: 0; border-left: 4px solid #E0564C;">
        <div class="admin-section-head">
            <div>
                <h2>Low-Stock Clinical &amp; Retail Items</h2>
                <p>Contact lenses, eye drops, solutions, and accessories.</p>
            </div>
        </div>
        <div class="admin-record-list">
            @forelse($lowStockItems as $item)
            <div class="admin-record" style="display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                <div>
                    <strong>{{ $item->name }}</strong>
                    <div style="font-size: 12px; color: var(--moa-slate);">
                        SKU: {{ $item->sku }} · {{ \App\Models\InventoryItem::CATEGORIES[$item->category] ?? ucfirst($item->category) }}
                    </div>
                </div>
                <div style="text-align: right;">
                    <span class="record-status" style="background: rgba(224, 86, 76, 0.14); color: #B91C1C; font-weight: 700;">
                        {{ $item->stock_quantity }} {{ $item->unit }} left (Min: {{ $item->reorder_threshold }})
                    </span>
                    <div style="font-size: 11px; color: var(--moa-slate); margin-top: 3px;">Retail: ₱{{ number_format($item->retail_price, 2) }}</div>
                </div>
            </div>
            @empty
            <div class="admin-empty">All clinical &amp; retail items are adequately stocked.</div>
            @endforelse
        </div>
    </section>
</div>

<!-- Batch Expiration Watch -->
<section class="admin-panel" style="margin-top: 22px; border-left: 4px solid #D97706;">
    <div class="admin-section-head">
        <div>
            <h2>Expired &amp; Expiring-Soon Batches (≤ 60 Days)</h2>
            <p>Batches with remaining stock that are past expiration or nearing expiry.</p>
        </div>
        <a href="{{ route('admin.inventory.index', ['tab' => 'batches']) }}" class="button button-quiet">
            Open Batches Tab <i class="bx bx-right-arrow-alt"></i>
        </a>
    </div>
    <div class="admin-record-list">
        @forelse($expiredBatches->concat($expiringSoonBatches) as $batch)
        <div class="admin-record" style="display: flex; justify-content: space-between; align-items: center; gap: 10px;">
            <div>
                <strong>{{ $batch->item?->name ?? 'Item' }} — Lot {{ $batch->lot_number }}</strong>
                <div style="font-size: 12px; color: var(--moa-slate);">
                    Remaining: {{ $batch->quantity_remaining }} {{ $batch->item?->unit ?? 'units' }}
                </div>
            </div>
            <div style="text-align: right;">
                @if($batch->isExpired())
                    <span class="record-status" style="background: rgba(224, 86, 76, 0.16); color: #B91C1C; font-weight: 700;">
                        Expired {{ $batch->expiration_date?->format('M d, Y') }}
                    </span>
                @else
                    <span class="record-status" style="background: rgba(217, 119, 6, 0.15); color: #92400E; font-weight: 700;">
                        Expires {{ $batch->expiration_date?->format('M d, Y') }} ({{ now()->diffInDays($batch->expiration_date, false) }}d left)
                    </span>
                @endif
            </div>
        </div>
        @empty
        <div class="admin-empty">No expired or expiring-soon batches found.</div>
        @endforelse
    </div>
</section>
@endsection
