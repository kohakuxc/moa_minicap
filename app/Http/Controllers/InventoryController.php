<?php

namespace App\Http\Controllers;

use App\Http\Requests\Inventory\AdjustInventoryStockRequest;
use App\Http\Requests\Inventory\ReceivePurchaseOrderRequest;
use App\Http\Requests\Inventory\StoreInventoryItemRequest;
use App\Http\Requests\Inventory\StorePurchaseOrderRequest;
use App\Http\Requests\Inventory\StoreSupplierRequest;
use App\Models\AuditLog;
use App\Models\Frame;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Policies\InventoryPolicy;
use App\Services\InventoryService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryController extends Controller
{
    public function __construct(
        protected InventoryService $inventoryService
    ) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Frame::class);

        $year = $this->resolveRequestedYear($request);

        $search = trim((string) $request->query('q', ''));
        $categoryFilter = trim((string) $request->query('category', ''));

        $framesQuery = Frame::with('supplier')
            ->where('is_active', true)
            ->orderByDesc('retail_price')
            ->orderBy('brand');

        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $framesQuery->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(sku) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(brand) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(model_name) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(barcode, '')) LIKE ?", [$pattern]);
            });
        }

        $frames = $framesQuery->get();

        $itemsQuery = InventoryItem::with(['supplier', 'activeBatches'])
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('name');

        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $itemsQuery->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(sku) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(brand, '')) LIKE ?", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(barcode, '')) LIKE ?", [$pattern]);
            });
        }

        if ($categoryFilter !== '') {
            $itemsQuery->where('category', $categoryFilter);
        }

        $items = $itemsQuery->get();

        $batches = InventoryBatch::with('item')
            ->where('quantity_remaining', '>', 0)
            ->orderByRaw('expiration_date IS NULL, expiration_date ASC')
            ->get();

        $expiredBatches = $batches->filter(fn (InventoryBatch $b): bool => $b->isExpired());
        $expiringSoonBatches = $batches->filter(fn (InventoryBatch $b): bool => $b->isExpiringSoon(60));

        $lowStockFrames = $frames->filter(fn (Frame $f): bool => $f->isLowStock());
        $lowStockItems = $items->filter(fn (InventoryItem $i): bool => $i->isLowStock());

        $suppliers = Supplier::where('is_active', true)->orderBy('name')->get();
        $purchaseOrders = PurchaseOrder::with(['supplier', 'items.stockable', 'creator'])
            ->latest('created_at')
            ->take(15)
            ->get();

        $recentMovements = StockMovement::with(['stockable', 'batch', 'performer', 'approver'])
            ->latest('occurred_at')
            ->latest('id')
            ->take(40)
            ->get();

        $matrix = $this->inventoryService->buildAnnualMatrix($year);

        $canViewCosts = $request->user()->can('viewCosts', Frame::class);
        $valuation = $canViewCosts ? [
            'retail_total' => $frames->sum(fn (Frame $f): float => (float) $f->retail_price * $f->stock_quantity)
                + $items->sum(fn (InventoryItem $i): float => (float) $i->retail_price * $i->stock_quantity),
            'cost_total' => $frames->sum(fn (Frame $f): float => (float) ($f->cost_price ?? 0) * $f->stock_quantity)
                + $items->sum(fn (InventoryItem $i): float => (float) ($i->cost_price ?? 0) * $i->stock_quantity),
        ] : null;

        $activeTab = (string) $request->query('tab', 'matrix');
        if (! in_array($activeTab, ['matrix', 'catalog', 'frames', 'batches', 'ledger', 'suppliers'], true)) {
            $activeTab = 'matrix';
        }

        return view('admin.inventory', [
            'year' => $year,
            'search' => $search,
            'categoryFilter' => $categoryFilter,
            'frames' => $frames,
            'items' => $items,
            'batches' => $batches,
            'expiredBatches' => $expiredBatches,
            'expiringSoonBatches' => $expiringSoonBatches,
            'lowStockCount' => $lowStockFrames->count() + $lowStockItems->count(),
            'suppliers' => $suppliers,
            'purchaseOrders' => $purchaseOrders,
            'recentMovements' => $recentMovements,
            'matrix' => $matrix,
            'canViewCosts' => $canViewCosts,
            'canManageCatalog' => $request->user()->can('manageCatalog', Frame::class),
            'canApproveAdjustments' => $request->user()->can('approveAdjustment', Frame::class),
            'valuation' => $valuation,
            'activeTab' => $activeTab,
        ]);
    }

    public function alerts(Request $request)
    {
        Gate::authorize('viewAny', Frame::class);

        $lowStockFrames = Frame::with('supplier')
            ->where('is_active', true)
            ->whereColumn('stock_quantity', '<=', 'reorder_threshold')
            ->orderBy('stock_quantity')
            ->get();

        $lowStockItems = InventoryItem::with('supplier')
            ->where('is_active', true)
            ->whereColumn('stock_quantity', '<=', 'reorder_threshold')
            ->orderBy('stock_quantity')
            ->get();

        $batches = InventoryBatch::with('item')
            ->where('quantity_remaining', '>', 0)
            ->whereNotNull('expiration_date')
            ->whereDate('expiration_date', '<=', now()->addDays(60)->toDateString())
            ->orderBy('expiration_date')
            ->get();

        $expiredBatches = $batches->filter(fn (InventoryBatch $b): bool => $b->isExpired());
        $expiringSoonBatches = $batches->filter(fn (InventoryBatch $b): bool => ! $b->isExpired() && $b->isExpiringSoon(60));

        return view('admin.inventory-alerts', [
            'lowStockFrames' => $lowStockFrames,
            'lowStockItems' => $lowStockItems,
            'expiredBatches' => $expiredBatches,
            'expiringSoonBatches' => $expiringSoonBatches,
        ]);
    }

    public function storeFrame(Request $request)
    {
        Gate::authorize('manageCatalog', Frame::class);

        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:60', 'unique:frames,sku'],
            'barcode' => ['nullable', 'string', 'max:80'],
            'brand' => ['required', 'string', 'max:100'],
            'model_name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', 'in:spectacle,sunglasses,reading,kids'],
            'shape' => ['required', 'string', 'max:50'],
            'material' => ['required', 'string', 'max:50'],
            'color' => ['required', 'string', 'max:50'],
            'gender' => ['required', 'string', 'in:unisex,mens,womens,kids'],
            'eye_size' => ['required', 'integer', 'min:30', 'max:75'],
            'bridge_size' => ['required', 'integer', 'min:10', 'max:35'],
            'temple_length' => ['required', 'integer', 'min:100', 'max:170'],
            'retail_price' => ['required', 'numeric', 'min:2000'],
            'price_tier_label' => ['nullable', 'string', 'max:60'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'reorder_threshold' => ['required', 'integer', 'min:0'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'supplier_name' => ['nullable', 'string', 'max:120'],
            'is_consignment' => ['nullable', 'boolean'],
        ]);

        $initialStock = (int) $validated['stock_quantity'];
        $validated['stock_quantity'] = 0;
        $validated['reserved_quantity'] = 0;
        $validated['is_consignment'] = (bool) ($validated['is_consignment'] ?? false);

        if (! empty($validated['supplier_id']) && empty($validated['supplier_name'])) {
            $validated['supplier_name'] = Supplier::find($validated['supplier_id'])?->name;
        }

        $frame = DB::transaction(function () use ($request, $validated, $initialStock): Frame {
            $frame = Frame::create($validated);
            AuditLog::record($request->user(), 'frame.created', $frame);

            if ($initialStock > 0) {
                $this->inventoryService->recordMovement($frame, $request->user(), [
                    'movement_type' => StockMovement::TYPE_OPENING,
                    'quantity_delta' => $initialStock,
                    'reason_code' => 'opening_balance',
                    'notes' => 'Initial frame SKU registration',
                    'approver' => $request->user(),
                ]);
            }

            return $frame->fresh();
        });

        return $this->redirectToTab($request, 'catalog', "Frame '{$frame->brand} {$frame->model_name}' (SKU: {$frame->sku}) registered.");
    }

    public function updateFramePricing(Request $request, Frame $frame)
    {
        Gate::authorize('manageCatalog', Frame::class);

        $validated = $request->validate([
            'retail_price' => ['required', 'numeric', 'min:2000'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'reorder_threshold' => ['required', 'integer', 'min:0'],
            'price_tier_label' => ['nullable', 'string', 'max:60'],
        ]);

        $frame->update($validated);
        AuditLog::record($request->user(), 'frame.pricing_updated', $frame);

        return $this->redirectToTab($request, 'catalog', "Updated pricing & threshold for {$frame->sku}.");
    }

    public function archiveFrame(Request $request, Frame $frame)
    {
        Gate::authorize('manageCatalog', Frame::class);

        $frame->update(['is_active' => false]);
        $frame->delete();
        AuditLog::record($request->user(), 'frame.archived', $frame);

        return $this->redirectToTab($request, 'catalog', "Frame SKU {$frame->sku} archived.");
    }

    public function storeItem(StoreInventoryItemRequest $request)
    {
        $validated = $request->validated();
        $initialStock = (int) $validated['stock_quantity'];
        $lotNumber = $validated['lot_number'] ?? null;
        $expirationDate = $validated['expiration_date'] ?? null;
        unset($validated['lot_number'], $validated['expiration_date']);

        $validated['stock_quantity'] = 0;
        $validated['reserved_quantity'] = 0;
        $validated['tracks_batches'] = (bool) ($validated['tracks_batches'] ?? false);

        if (! empty($validated['supplier_id']) && empty($validated['supplier_name'])) {
            $validated['supplier_name'] = Supplier::find($validated['supplier_id'])?->name;
        }

        $item = DB::transaction(function () use ($request, $validated, $initialStock, $lotNumber, $expirationDate): InventoryItem {
            $item = InventoryItem::create($validated);
            AuditLog::record($request->user(), 'inventory_item.created', $item);

            if ($initialStock > 0) {
                $this->inventoryService->recordMovement($item, $request->user(), [
                    'movement_type' => StockMovement::TYPE_OPENING,
                    'quantity_delta' => $initialStock,
                    'reason_code' => 'opening_balance',
                    'notes' => 'Initial catalog opening stock',
                    'lot_number' => $lotNumber,
                    'expiration_date' => $expirationDate,
                    'unit_cost' => $item->cost_price,
                    'approver' => $request->user(),
                ]);
            }

            return $item->fresh();
        });

        return $this->redirectToTab($request, 'catalog', "Inventory item '{$item->name}' (SKU: {$item->sku}) added.");
    }

    public function updateItemPricing(Request $request, InventoryItem $inventoryItem)
    {
        Gate::authorize('manageCatalog', InventoryItem::class);

        $validated = $request->validate([
            'retail_price' => ['required', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'reorder_threshold' => ['required', 'integer', 'min:0'],
        ]);

        $inventoryItem->update($validated);
        AuditLog::record($request->user(), 'inventory_item.pricing_updated', $inventoryItem);

        return $this->redirectToTab($request, 'catalog', "Updated pricing & threshold for {$inventoryItem->name}.");
    }

    public function archiveItem(Request $request, InventoryItem $inventoryItem)
    {
        Gate::authorize('manageCatalog', InventoryItem::class);

        $inventoryItem->update(['is_active' => false]);
        $inventoryItem->delete();
        AuditLog::record($request->user(), 'inventory_item.archived', $inventoryItem);

        return $this->redirectToTab($request, 'catalog', "Item '{$inventoryItem->name}' archived.");
    }

    public function storeMovement(AdjustInventoryStockRequest $request)
    {
        $validated = $request->validated();
        $stockable = $this->inventoryService->resolveStockable(
            $validated['stockable_type'],
            (int) $validated['stockable_id']
        );

        $delta = (int) $validated['quantity_delta'];
        $movementType = $validated['movement_type'];

        if (in_array($movementType, [StockMovement::TYPE_DAMAGE, StockMovement::TYPE_EXPIRED_WRITEOFF], true) && $delta > 0) {
            $delta = -$delta;
        }

        // Security RBAC check: negative adjustments, write-offs, or large edits require Admin
        $requiresAdmin = $delta < 0
            || in_array($movementType, [StockMovement::TYPE_DAMAGE, StockMovement::TYPE_EXPIRED_WRITEOFF], true)
            || abs($delta) > InventoryPolicy::RECEPTIONIST_ADJUSTMENT_LIMIT;

        if ($requiresAdmin && ! $request->user()->can('approveAdjustment', $stockable)) {
            return back()->withErrors([
                'quantity_delta' => 'Write-offs, negative adjustments, or adjustments over ' . InventoryPolicy::RECEPTIONIST_ADJUSTMENT_LIMIT . ' units require an Administrator.',
            ]);
        }

        $occurredAt = ! empty($validated['occurred_at']) ? Carbon::parse($validated['occurred_at']) : now();

        $this->inventoryService->recordMovement($stockable, $request->user(), [
            'movement_type' => $movementType,
            'quantity_delta' => $delta,
            'reason_code' => $validated['reason_code'],
            'notes' => $validated['notes'] ?? null,
            'batch_id' => $validated['batch_id'] ?? null,
            'lot_number' => $validated['lot_number'] ?? null,
            'expiration_date' => $validated['expiration_date'] ?? null,
            'approver' => $request->user()->isAdmin() ? $request->user() : null,
            'occurred_at' => $occurredAt,
            'allow_expired_batch' => $movementType === StockMovement::TYPE_EXPIRED_WRITEOFF,
        ]);

        $label = $stockable instanceof Frame ? "{$stockable->brand} {$stockable->model_name}" : $stockable->name;

        return $this->redirectToTab($request, 'catalog', sprintf('Recorded %+d movement for %s.', $delta, $label));
    }

    public function recordCycleCount(Request $request)
    {
        Gate::authorize('manage', Frame::class);

        $validated = $request->validate([
            'stockable_type' => ['required', 'string', 'in:frame,item'],
            'stockable_id' => ['required', 'integer', 'min:1'],
            'counted_quantity' => ['required', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $stockable = $this->inventoryService->resolveStockable(
            $validated['stockable_type'],
            (int) $validated['stockable_id']
        );

        $movement = $this->inventoryService->recordCycleCount(
            $stockable,
            (int) $validated['counted_quantity'],
            $request->user(),
            $validated['notes'] ?? null
        );

        $label = $stockable instanceof Frame ? "{$stockable->brand} {$stockable->model_name}" : $stockable->name;
        if (! $movement) {
            return $this->redirectToTab($request, 'catalog', "Cycle count matched system balance for {$label}.");
        }

        return $this->redirectToTab($request, 'catalog', "Cycle count reconciled for {$label} ({$movement->quantity_delta} variance; new balance: {$movement->balance_after}).");
    }

    public function storeSupplier(StoreSupplierRequest $request)
    {
        $supplier = Supplier::create($request->validated());
        AuditLog::record($request->user(), 'supplier.created', $supplier);

        return $this->redirectToTab($request, 'suppliers', "Supplier '{$supplier->name}' added.");
    }

    public function storePurchaseOrder(StorePurchaseOrderRequest $request)
    {
        $validated = $request->validated();
        $stockable = $this->inventoryService->resolveStockable(
            $validated['stockable_type'],
            (int) $validated['stockable_id']
        );

        $po = DB::transaction(function () use ($request, $validated, $stockable): PurchaseOrder {
            $po = PurchaseOrder::create([
                'po_number' => 'PO-' . date('Ymd') . '-' . strtoupper(Str::random(4)),
                'supplier_id' => $validated['supplier_id'],
                'status' => PurchaseOrder::STATUS_ORDERED,
                'expected_at' => $validated['expected_at'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            PurchaseOrderItem::create([
                'purchase_order_id' => $po->id,
                'stockable_type' => $stockable::class,
                'stockable_id' => $stockable->getKey(),
                'quantity_ordered' => (int) $validated['quantity_ordered'],
                'quantity_received' => 0,
                'unit_cost' => $validated['unit_cost'],
            ]);

            AuditLog::record($request->user(), 'purchase_order.created:' . $po->po_number, $po);

            return $po;
        });

        return $this->redirectToTab($request, 'suppliers', "Purchase order {$po->po_number} created.");
    }

    public function receivePurchaseOrder(ReceivePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder)
    {
        $po = $this->inventoryService->receivePurchaseOrder(
            $purchaseOrder,
            $request->validated()['items'],
            $request->user()
        );

        return $this->redirectToTab($request, 'suppliers', "Purchase order {$po->po_number} updated ({$po->status}).");
    }

    public function exportMonthlyCsv(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', Frame::class);

        $year = $this->resolveRequestedYear($request);
        $matrix = $this->inventoryService->buildAnnualMatrix($year);
        $monthsInYear = $matrix['months_in_year'];

        $filename = "moa-inventory-{$year}.csv";

        return response()->streamDownload(function () use ($matrix, $monthsInYear, $year): void {
            $out = fopen('php://output', 'w');

            $header = ['Sheet', 'Item / Price Tier', "Current Stock (Start of {$year})"];
            for ($m = 1; $m <= $monthsInYear; $m++) {
                $header[] = "Month {$m} m/pl";
                $header[] = "Month {$m} F";
            }
            fputcsv($out, $header);

            foreach ($matrix['frame_tier_rows'] as $row) {
                $line = [
                    'Frames by Price Tier',
                    $this->inventoryService->sanitizeCsvCell($row['label']),
                    $row['opening_stock'],
                ];
                for ($m = 1; $m <= $monthsInYear; $m++) {
                    $cell = $row['months'][$m];
                    $line[] = $cell['mpl'] === null ? '' : $this->inventoryService->sanitizeCsvCell($cell['mpl'] > 0 ? '+' . $cell['mpl'] : (string) $cell['mpl']);
                    $line[] = $cell['final'] ?? '';
                }
                fputcsv($out, $line);
            }

            foreach ($matrix['item_rows'] as $row) {
                $line = [
                    'Clinical & Retail Stock',
                    $this->inventoryService->sanitizeCsvCell($row['label']),
                    $row['opening_stock'],
                ];
                for ($m = 1; $m <= $monthsInYear; $m++) {
                    $cell = $row['months'][$m];
                    $line[] = $cell['mpl'] === null ? '' : $this->inventoryService->sanitizeCsvCell($cell['mpl'] > 0 ? '+' . $cell['mpl'] : (string) $cell['mpl']);
                    $line[] = $cell['final'] ?? '';
                }
                fputcsv($out, $line);
            }

            foreach ($matrix['frame_rows'] ?? [] as $row) {
                $line = [
                    'Eyewear Glasses & Frames',
                    $this->inventoryService->sanitizeCsvCell($row['label'] . ' [' . $row['sku'] . ']'),
                    $row['opening_stock'],
                ];
                for ($m = 1; $m <= $monthsInYear; $m++) {
                    $cell = $row['months'][$m];
                    $line[] = $cell['mpl'] === null ? '' : $this->inventoryService->sanitizeCsvCell($cell['mpl'] > 0 ? '+' . $cell['mpl'] : (string) $cell['mpl']);
                    $line[] = $cell['final'] ?? '';
                }
                fputcsv($out, $line);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    protected function resolveRequestedYear(Request $request): int
    {
        $yearParam = $request->query('year');
        if (is_numeric($yearParam)) {
            return max(2020, min(2099, (int) $yearParam));
        }

        $monthParam = (string) $request->query('month', '');
        if (preg_match('/^(\d{4})-\d{2}$/', $monthParam, $matches)) {
            return max(2020, min(2099, (int) $matches[1]));
        }

        return (int) now()->year;
    }

    protected function redirectToTab(Request $request, string $defaultTab, string $message)
    {
        $allowedTabs = ['matrix', 'catalog', 'frames', 'batches', 'ledger', 'suppliers'];
        $tab = (string) $request->input('_tab', $defaultTab);
        if (! in_array($tab, $allowedTabs, true)) {
            $tab = $defaultTab;
        }

        $params = ['tab' => $tab];
        $year = $request->input('_year');
        if (is_numeric($year)) {
            $params['year'] = max(2020, min(2099, (int) $year));
        }

        return redirect()->route('admin.inventory.index', $params)->with('success', $message);
    }
}
