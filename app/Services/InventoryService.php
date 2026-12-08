<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Frame;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Policies\InventoryPolicy;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    /**
     * Resolve a stockable model class and instance from type alias ('frame'|'item') and ID.
     */
    public function resolveStockable(string $type, int $id): Frame|InventoryItem
    {
        return match ($type) {
            'frame', Frame::class => Frame::findOrFail($id),
            'item', 'inventory_item', InventoryItem::class => InventoryItem::findOrFail($id),
            default => throw ValidationException::withMessages([
                'stockable_type' => 'Unsupported inventory item type.',
            ]),
        };
    }

    /**
     * Atomically record a stock movement with pessimistic row locking and FEFO batch handling.
     *
     * @param array{
     *     movement_type: string,
     *     quantity_delta: int,
     *     reason_code?: string|null,
     *     notes?: string|null,
     *     batch_id?: int|null,
     *     lot_number?: string|null,
     *     expiration_date?: string|null,
     *     unit_cost?: float|string|null,
     *     reference?: Model|null,
     *     approver?: User|null,
     *     occurred_at?: CarbonInterface|null,
     *     allow_expired_batch?: bool
     * } $options
     * @return list<StockMovement>
     */
    public function recordMovement(Frame|InventoryItem $stockable, User $actor, array $options): array
    {
        $delta = (int) $options['quantity_delta'];
        if ($delta === 0) {
            throw ValidationException::withMessages([
                'quantity_delta' => 'Quantity change cannot be zero.',
            ]);
        }

        $movementType = (string) $options['movement_type'];
        $occurredAt = $options['occurred_at'] ?? now();
        $reference = $options['reference'] ?? null;
        $approver = $options['approver'] ?? null;

        return DB::transaction(function () use ($stockable, $actor, $options, $delta, $movementType, $occurredAt, $reference, $approver): array {
            /** @var Frame|InventoryItem $locked */
            $locked = $stockable::class::whereKey($stockable->getKey())->lockForUpdate()->firstOrFail();

            $newBalance = (int) $locked->stock_quantity + $delta;
            if ($newBalance < 0) {
                $label = $locked instanceof Frame ? "{$locked->brand} {$locked->model_name}" : $locked->name;
                throw ValidationException::withMessages([
                    'quantity_delta' => "Insufficient stock for {$label}. Available on hand: {$locked->stock_quantity}.",
                ]);
            }

            if ($delta < 0 && $movementType === StockMovement::TYPE_SALE) {
                $available = $locked->availableStock();
                if (abs($delta) > $available) {
                    $label = $locked instanceof Frame ? "{$locked->brand} {$locked->model_name}" : $locked->name;
                    throw ValidationException::withMessages([
                        'quantity_delta' => "Insufficient unreserved stock for {$label}. Available: {$available} (Reserved: {$locked->reserved_quantity}).",
                    ]);
                }
            }

            $movements = [];

            if ($locked instanceof InventoryItem && $locked->tracks_batches) {
                $movements = $this->applyBatchMovement($locked, $actor, $delta, $movementType, $options, $occurredAt, $reference, $approver);
            } else {
                $locked->update(['stock_quantity' => $newBalance]);
                $movements[] = StockMovement::create([
                    'stockable_type' => $locked::class,
                    'stockable_id' => $locked->getKey(),
                    'batch_id' => null,
                    'movement_type' => $movementType,
                    'quantity_delta' => $delta,
                    'balance_after' => $newBalance,
                    'reason_code' => $options['reason_code'] ?? null,
                    'notes' => $options['notes'] ?? null,
                    'reference_type' => $reference ? $reference::class : null,
                    'reference_id' => $reference?->getKey(),
                    'performed_by' => $actor->id,
                    'approved_by' => $approver?->id,
                    'occurred_at' => $occurredAt,
                    'created_at' => now(),
                ]);
            }

            AuditLog::record(
                $actor,
                sprintf('inventory.%s:%+d', $movementType, $delta),
                $locked
            );

            return $movements;
        });
    }

    /**
     * Handle batch creation/increment or FEFO deduction for batch-tracked items.
     *
     * @return list<StockMovement>
     */
    protected function applyBatchMovement(
        InventoryItem $item,
        User $actor,
        int $delta,
        string $movementType,
        array $options,
        CarbonInterface $occurredAt,
        ?Model $reference,
        ?User $approver
    ): array {
        $movements = [];
        $runningStock = (int) $item->stock_quantity;

        if ($delta > 0) {
            $batch = null;
            $lotNumber = trim((string) ($options['lot_number'] ?? ''));

            if (! empty($options['batch_id'])) {
                $batch = InventoryBatch::where('inventory_item_id', $item->id)
                    ->whereKey((int) $options['batch_id'])
                    ->lockForUpdate()
                    ->firstOrFail();
                $batch->increment('quantity_received', $delta);
                $batch->increment('quantity_remaining', $delta);
            } elseif ($lotNumber !== '') {
                $batch = InventoryBatch::where('inventory_item_id', $item->id)
                    ->where('lot_number', $lotNumber)
                    ->lockForUpdate()
                    ->first();

                if ($batch) {
                    $batch->increment('quantity_received', $delta);
                    $batch->increment('quantity_remaining', $delta);
                    if (! empty($options['expiration_date']) && $batch->expiration_date === null) {
                        $batch->update(['expiration_date' => $options['expiration_date']]);
                    }
                } else {
                    $batch = InventoryBatch::create([
                        'inventory_item_id' => $item->id,
                        'lot_number' => $lotNumber,
                        'expiration_date' => $options['expiration_date'] ?? null,
                        'quantity_received' => $delta,
                        'quantity_remaining' => $delta,
                        'cost_price' => $options['unit_cost'] ?? $item->cost_price,
                        'received_at' => $occurredAt,
                        'notes' => $options['notes'] ?? null,
                    ]);
                }
            }

            $runningStock += $delta;
            $item->update(['stock_quantity' => $runningStock]);

            $movements[] = StockMovement::create([
                'stockable_type' => $item::class,
                'stockable_id' => $item->id,
                'batch_id' => $batch?->id,
                'movement_type' => $movementType,
                'quantity_delta' => $delta,
                'balance_after' => $runningStock,
                'reason_code' => $options['reason_code'] ?? null,
                'notes' => $options['notes'] ?? null,
                'reference_type' => $reference ? $reference::class : null,
                'reference_id' => $reference?->getKey(),
                'performed_by' => $actor->id,
                'approved_by' => $approver?->id,
                'occurred_at' => $occurredAt,
                'created_at' => now(),
            ]);

            return $movements;
        }

        // Negative delta: deduct from specific batch or FEFO across non-expired batches
        $remainingToDeduct = abs($delta);

        if (! empty($options['batch_id'])) {
            $batch = InventoryBatch::where('inventory_item_id', $item->id)
                ->whereKey((int) $options['batch_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($batch->quantity_remaining < $remainingToDeduct) {
                throw ValidationException::withMessages([
                    'batch_id' => "Batch {$batch->lot_number} only has {$batch->quantity_remaining} units remaining.",
                ]);
            }

            $batch->decrement('quantity_remaining', $remainingToDeduct);
            $runningStock -= $remainingToDeduct;
            $item->update(['stock_quantity' => $runningStock]);

            $movements[] = StockMovement::create([
                'stockable_type' => $item::class,
                'stockable_id' => $item->id,
                'batch_id' => $batch->id,
                'movement_type' => $movementType,
                'quantity_delta' => -$remainingToDeduct,
                'balance_after' => $runningStock,
                'reason_code' => $options['reason_code'] ?? null,
                'notes' => $options['notes'] ?? null,
                'reference_type' => $reference ? $reference::class : null,
                'reference_id' => $reference?->getKey(),
                'performed_by' => $actor->id,
                'approved_by' => $approver?->id,
                'occurred_at' => $occurredAt,
                'created_at' => now(),
            ]);

            return $movements;
        }

        // FEFO lookup
        $allowExpired = (bool) ($options['allow_expired_batch'] ?? $movementType !== StockMovement::TYPE_SALE);
        $batchQuery = InventoryBatch::where('inventory_item_id', $item->id)
            ->where('quantity_remaining', '>', 0);

        if (! $allowExpired) {
            $batchQuery->where(function ($q): void {
                $q->whereNull('expiration_date')
                    ->orWhereDate('expiration_date', '>=', now()->toDateString());
            });
        }

        $batches = $batchQuery
            ->orderByRaw('expiration_date IS NULL, expiration_date ASC')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $batchAvailable = (int) $batches->sum('quantity_remaining');
        if ($batches->isNotEmpty() && $batchAvailable < $remainingToDeduct && ! $allowExpired) {
            throw ValidationException::withMessages([
                'quantity_delta' => "Insufficient non-expired batch stock for {$item->name}. Available unexpired batch units: {$batchAvailable}.",
            ]);
        }

        foreach ($batches as $batch) {
            if ($remainingToDeduct <= 0) {
                break;
            }

            $take = min($remainingToDeduct, (int) $batch->quantity_remaining);
            $batch->decrement('quantity_remaining', $take);
            $remainingToDeduct -= $take;
            $runningStock -= $take;

            $movements[] = StockMovement::create([
                'stockable_type' => $item::class,
                'stockable_id' => $item->id,
                'batch_id' => $batch->id,
                'movement_type' => $movementType,
                'quantity_delta' => -$take,
                'balance_after' => $runningStock,
                'reason_code' => $options['reason_code'] ?? null,
                'notes' => $options['notes'] ?? null,
                'reference_type' => $reference ? $reference::class : null,
                'reference_id' => $reference?->getKey(),
                'performed_by' => $actor->id,
                'approved_by' => $approver?->id,
                'occurred_at' => $occurredAt,
                'created_at' => now(),
            ]);
        }

        // Fallback if opening stock existed before batches were registered
        if ($remainingToDeduct > 0) {
            $runningStock -= $remainingToDeduct;
            $movements[] = StockMovement::create([
                'stockable_type' => $item::class,
                'stockable_id' => $item->id,
                'batch_id' => null,
                'movement_type' => $movementType,
                'quantity_delta' => -$remainingToDeduct,
                'balance_after' => $runningStock,
                'reason_code' => $options['reason_code'] ?? null,
                'notes' => $options['notes'] ?? null,
                'reference_type' => $reference ? $reference::class : null,
                'reference_id' => $reference?->getKey(),
                'performed_by' => $actor->id,
                'approved_by' => $approver?->id,
                'occurred_at' => $occurredAt,
                'created_at' => now(),
            ]);
        }

        $item->update(['stock_quantity' => $runningStock]);

        return $movements;
    }

    /**
     * Receive items against a Purchase Order atomically.
     *
     * @param array<int, array{receive_qty: int, lot_number?: string|null, expiration_date?: string|null}> $lineReceipts
     */
    public function receivePurchaseOrder(PurchaseOrder $purchaseOrder, array $lineReceipts, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($purchaseOrder, $lineReceipts, $actor): PurchaseOrder {
            /** @var PurchaseOrder $po */
            $po = PurchaseOrder::with('items')->whereKey($purchaseOrder->id)->lockForUpdate()->firstOrFail();

            if (in_array($po->status, [PurchaseOrder::STATUS_RECEIVED, PurchaseOrder::STATUS_CANCELLED], true)) {
                throw ValidationException::withMessages([
                    'purchase_order' => "Purchase order {$po->po_number} is already {$po->status}.",
                ]);
            }

            $receivedAny = false;

            foreach ($po->items as $poItem) {
                $input = $lineReceipts[$poItem->id] ?? null;
                if (! $input) {
                    continue;
                }

                $qty = (int) ($input['receive_qty'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }

                $remaining = $poItem->remainingToReceive();
                if ($qty > $remaining) {
                    throw ValidationException::withMessages([
                        "items.{$poItem->id}.receive_qty" => "Cannot receive {$qty} units; only {$remaining} remaining on {$po->po_number}.",
                    ]);
                }

                $stockable = $this->resolveStockable($poItem->stockable_type, (int) $poItem->stockable_id);
                $lotNumber = $input['lot_number'] ?? $poItem->lot_number;
                $expirationDate = $input['expiration_date'] ?? $poItem->expiration_date?->toDateString();

                if ($stockable instanceof InventoryItem && $stockable->tracks_batches && empty(trim((string) $lotNumber))) {
                    throw ValidationException::withMessages([
                        "items.{$poItem->id}.lot_number" => "Lot number is required when receiving batch-tracked item {$stockable->name}.",
                    ]);
                }

                $this->recordMovement($stockable, $actor, [
                    'movement_type' => StockMovement::TYPE_RECEIVE,
                    'quantity_delta' => $qty,
                    'reason_code' => 'po_receive',
                    'notes' => "Received via {$po->po_number}",
                    'lot_number' => $lotNumber,
                    'expiration_date' => $expirationDate,
                    'unit_cost' => (float) $poItem->unit_cost,
                    'reference' => $po,
                ]);

                $poItem->update([
                    'quantity_received' => $poItem->quantity_received + $qty,
                    'lot_number' => $lotNumber ?: $poItem->lot_number,
                    'expiration_date' => $expirationDate ?: $poItem->expiration_date,
                ]);

                $receivedAny = true;
            }

            if (! $receivedAny) {
                throw ValidationException::withMessages([
                    'items' => 'Enter at least one received quantity greater than zero.',
                ]);
            }

            $po->refresh();
            $allReceived = $po->items->every(fn (PurchaseOrderItem $item): bool => $item->remainingToReceive() === 0);

            $po->update([
                'status' => $allReceived ? PurchaseOrder::STATUS_RECEIVED : PurchaseOrder::STATUS_PARTIALLY_RECEIVED,
                'received_at' => $allReceived ? now() : $po->received_at,
                'received_by' => $actor->id,
            ]);

            AuditLog::record($actor, 'purchase_order.received:' . $po->po_number, $po);

            return $po;
        });
    }

    /**
     * Reconcile a physical stocktake count against system balance.
     */
    public function recordCycleCount(Frame|InventoryItem $stockable, int $countedQty, User $actor, ?string $notes = null): ?StockMovement
    {
        if ($countedQty < 0) {
            throw ValidationException::withMessages([
                'counted_quantity' => 'Counted quantity cannot be negative.',
            ]);
        }

        $delta = $countedQty - (int) $stockable->stock_quantity;
        if ($delta === 0) {
            AuditLog::record($actor, 'inventory.cycle_count_matched', $stockable);
            return null;
        }

        $requiresAdmin = $delta < 0 || abs($delta) > InventoryPolicy::RECEPTIONIST_ADJUSTMENT_LIMIT;
        if ($requiresAdmin && ! $actor->can('approveAdjustment', $stockable)) {
            throw ValidationException::withMessages([
                'counted_quantity' => 'Negative variances or variances exceeding ' . InventoryPolicy::RECEPTIONIST_ADJUSTMENT_LIMIT . ' units require Administrator approval.',
            ]);
        }

        $movements = $this->recordMovement($stockable, $actor, [
            'movement_type' => StockMovement::TYPE_COUNT_VARIANCE,
            'quantity_delta' => $delta,
            'reason_code' => 'cycle_count',
            'notes' => $notes ?: "Physical cycle count reconciled to {$countedQty}",
            'approver' => $actor->isAdmin() ? $actor : null,
        ]);

        return $movements[0] ?? null;
    }

    /**
     * Build the paper-style Annual 12-Month Stock Matrix (Current Stock + Months 1..12 m/pl and F).
     *
     * @return array{
     *     year: int,
     *     months_in_year: int,
     *     visible_through_month: int,
     *     frame_tier_rows: list<array<string, mixed>>,
     *     item_rows: list<array<string, mixed>>
     * }
     */
    public function buildAnnualMatrix(int $year): array
    {
        $yearStart = Carbon::create($year, 1, 1)->startOfDay();
        $yearEnd = Carbon::create($year, 12, 31)->endOfDay();
        $monthsInYear = 12;

        $today = now();
        $visibleThroughMonth = $year === (int) $today->year
            ? (int) $today->month
            : ($year > (int) $today->year ? 0 : 12);

        // Fetch all movements from Jan 1 of $year onward so we can accurately roll back from current stock
        $allFromYearStart = StockMovement::query()
            ->where('occurred_at', '>=', $yearStart)
            ->whereNotIn('movement_type', [
                StockMovement::TYPE_RESERVATION_HOLD,
                StockMovement::TYPE_RESERVATION_RELEASE,
            ])
            ->get(['stockable_type', 'stockable_id', 'quantity_delta', 'occurred_at']);

        $afterYearStartSums = [];
        $monthlyDeltas = [];

        foreach ($allFromYearStart as $mv) {
            $key = $mv->stockable_type . ':' . $mv->stockable_id;
            $afterYearStartSums[$key] = ($afterYearStartSums[$key] ?? 0) + (int) $mv->quantity_delta;

            if ($mv->occurred_at->betweenIncluded($yearStart, $yearEnd)) {
                $monthNum = (int) $mv->occurred_at->month; // 1..12
                $monthlyDeltas[$key][$monthNum] = ($monthlyDeltas[$key][$monthNum] ?? 0) + (int) $mv->quantity_delta;
            }
        }

        // 1. Sheet 2: Frames grouped by Price Tier & Categories
        $frames = Frame::where('is_active', true)->orderByDesc('retail_price')->get();
        $tierBuckets = [];
        foreach (Frame::STANDARD_PRICE_TIERS as $tierLabel) {
            $tierBuckets[$tierLabel] = [
                'label' => $tierLabel,
                'sku_count' => 0,
                'opening_stock' => 0,
                'current_stock' => 0,
                'monthly_deltas' => [],
            ];
        }

        foreach ($frames as $frame) {
            $tierLabel = $frame->resolvedPriceTierLabel();
            if (! isset($tierBuckets[$tierLabel])) {
                $tierBuckets[$tierLabel] = [
                    'label' => $tierLabel,
                    'sku_count' => 0,
                    'opening_stock' => 0,
                    'current_stock' => 0,
                    'monthly_deltas' => [],
                ];
            }

            $key = Frame::class . ':' . $frame->id;
            $opening = max(0, (int) $frame->stock_quantity - ($afterYearStartSums[$key] ?? 0));

            $tierBuckets[$tierLabel]['sku_count']++;
            $tierBuckets[$tierLabel]['current_stock'] += (int) $frame->stock_quantity;
            $tierBuckets[$tierLabel]['opening_stock'] += $opening;

            foreach ($monthlyDeltas[$key] ?? [] as $m => $sum) {
                $tierBuckets[$tierLabel]['monthly_deltas'][$m] = ($tierBuckets[$tierLabel]['monthly_deltas'][$m] ?? 0) + $sum;
            }
        }

        $frameTierRows = array_map(
            fn (array $bucket): array => $this->finalizeMatrixRow($bucket, $monthsInYear, $visibleThroughMonth),
            array_values($tierBuckets)
        );

        // 1b. Sheet 3: Individual Eyewear Glasses & Frames (SKU-level monthly tracking)
        $frameRows = [];
        foreach ($frames as $frame) {
            $key = Frame::class . ':' . $frame->id;
            $opening = max(0, (int) $frame->stock_quantity - ($afterYearStartSums[$key] ?? 0));
            $specs = "{$frame->eye_size}-{$frame->bridge_size}-{$frame->temple_length}";
            $colorText = filled($frame->color) ? ' · ' . ucfirst($frame->color) : '';

            $frameRows[] = $this->finalizeMatrixRow([
                'id' => $frame->id,
                'sku' => $frame->sku,
                'label' => trim("{$frame->brand} {$frame->model_name} ({$specs}){$colorText}"),
                'tier' => $frame->resolvedPriceTierLabel(),
                'retail_price' => (float) $frame->retail_price,
                'opening_stock' => $opening,
                'current_stock' => (int) $frame->stock_quantity,
                'reorder_threshold' => (int) $frame->reorder_threshold,
                'monthly_deltas' => $monthlyDeltas[$key] ?? [],
            ], $monthsInYear, $visibleThroughMonth);
        }

        // 2. Sheet 1: Contact Lenses, Eye Drops, Solutions & Accessories
        $items = InventoryItem::where('is_active', true)
            ->orderByRaw("CASE category WHEN 'contact_lens' THEN 1 WHEN 'eye_drops' THEN 2 WHEN 'solution' THEN 3 WHEN 'accessory' THEN 4 WHEN 'goggles' THEN 5 ELSE 6 END")
            ->orderBy('id')
            ->get();

        $itemRows = [];
        foreach ($items as $item) {
            $key = InventoryItem::class . ':' . $item->id;
            $opening = max(0, (int) $item->stock_quantity - ($afterYearStartSums[$key] ?? 0));

            $itemRows[] = $this->finalizeMatrixRow([
                'id' => $item->id,
                'sku' => $item->sku,
                'label' => $item->name,
                'category' => $item->category,
                'unit' => $item->unit,
                'opening_stock' => $opening,
                'current_stock' => (int) $item->stock_quantity,
                'reorder_threshold' => (int) $item->reorder_threshold,
                'monthly_deltas' => $monthlyDeltas[$key] ?? [],
            ], $monthsInYear, $visibleThroughMonth);
        }

        return [
            'year' => $year,
            'months_in_year' => $monthsInYear,
            'visible_through_month' => $visibleThroughMonth,
            'frame_tier_rows' => $frameTierRows,
            'frame_rows' => $frameRows,
            'item_rows' => $itemRows,
        ];
    }

    /**
     * Compute running end-of-month (`F`) balances for Months 1..12.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    protected function finalizeMatrixRow(array $row, int $monthsInYear, int $visibleThroughMonth): array
    {
        $running = (int) $row['opening_stock'];
        $months = [];

        for ($m = 1; $m <= $monthsInYear; $m++) {
            $delta = (int) ($row['monthly_deltas'][$m] ?? 0);
            $running += $delta;

            $months[$m] = [
                'mpl' => $delta !== 0 ? $delta : null,
                'final' => $m <= $visibleThroughMonth ? $running : null,
            ];
        }

        $row['months'] = $months;
        unset($row['monthly_deltas']);

        return $row;
    }

    /**
     * Prevent CSV formula injection when exporting spreadsheets.
     */
    public function sanitizeCsvCell(string|int|float|null $value): string
    {
        if ($value === null) {
            return '';
        }

        $str = (string) $value;
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1) {
            return "'" . $str;
        }

        return $str;
    }
}
