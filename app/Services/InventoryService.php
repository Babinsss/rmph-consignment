<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Enums\RecipientType;
use App\Models\Delivery;
use App\Models\Issuance;
use App\Models\IssuanceItem;
use App\Models\Item;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\SupplierReturnItem;
use App\Models\Ward;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function recordDelivery(array $header, array $lines, ?int $userId = null): Delivery
    {
        return DB::transaction(function () use ($header, $lines, $userId) {
            $supplier = Supplier::findOrFail($header['supplier_id']);

            $delivery = Delivery::create([
                'dr_number' => $header['dr_number'] ?: $this->generateReference('DR', Delivery::class, 'dr_number'),
                'supplier_id' => $supplier->id,
                'delivery_date' => $header['delivery_date'],
                'received_by' => $userId,
                'notes' => $header['notes'] ?? null,
            ]);

            foreach ($lines as $line) {
                $qty = (int) $line['quantity'];
                if ($qty <= 0) {
                    throw ValidationException::withMessages([
                        'lines' => 'Delivery quantity must be greater than zero.',
                    ]);
                }

                $item = Item::lockForUpdate()->findOrFail($line['item_id']);
                $currentBalance = (int) StockBatch::where('item_id', $item->id)
                    ->lockForUpdate()
                    ->sum('quantity_remaining');

                $unitCost = round((float) $line['unit_cost'], 2);

                $batch = StockBatch::create([
                    'item_id' => $item->id,
                    'supplier_id' => $supplier->id,
                    'delivery_id' => $delivery->id,
                    'batch_number' => $line['batch_number'],
                    'expiry_date' => $line['expiry_date'] ?? null,
                    'unit_cost' => $unitCost,
                    'quantity_received' => $qty,
                    'quantity_remaining' => $qty,
                    'received_date' => $header['delivery_date'],
                    'notes' => $line['notes'] ?? null,
                ]);

                $newBalance = $currentBalance + $qty;

                StockMovement::create([
                    'item_id' => $item->id,
                    'stock_batch_id' => $batch->id,
                    'supplier_id' => $supplier->id,
                    'movement_type' => MovementType::Receive,
                    'reference_type' => Delivery::class,
                    'reference_id' => $delivery->id,
                    'reference_no' => $delivery->dr_number,
                    'party_name' => $supplier->name,
                    'movement_date' => $header['delivery_date'],
                    'quantity_in' => $qty,
                    'quantity_out' => 0,
                    'unit_cost' => $unitCost,
                    'total_cost' => round($qty * $unitCost, 2),
                    'balance_after' => $newBalance,
                    'user_id' => $userId,
                    'remarks' => $line['notes'] ?? $delivery->notes,
                ]);
            }

            return $delivery->fresh(['supplier', 'stockBatches']);
        });
    }

    public function recordIssuance(array $header, array $lines, ?int $userId = null): Issuance
    {
        return DB::transaction(function () use ($header, $lines, $userId) {
            $recipientType = $header['recipient_type'] instanceof RecipientType
                ? $header['recipient_type']
                : RecipientType::from($header['recipient_type']);

            $ward = ! empty($header['ward_id']) ? Ward::find($header['ward_id']) : null;
            $partyName = $recipientType === RecipientType::Patient
                ? trim('Patient: ' . ($header['patient_name'] ?? 'Unknown') . (! empty($header['patient_hospital_no']) ? " ({$header['patient_hospital_no']})" : ''))
                : ($ward?->name ?? 'Ward');

            $issuance = Issuance::create([
                'reference_no' => $header['reference_no'] ?: $this->generateReference('ISS', Issuance::class, 'reference_no'),
                'issuance_date' => $header['issuance_date'],
                'recipient_type' => $recipientType,
                'ward_id' => $ward?->id,
                'patient_name' => $header['patient_name'] ?? null,
                'patient_hospital_no' => $header['patient_hospital_no'] ?? null,
                'issued_by' => $userId,
                'notes' => $header['notes'] ?? null,
            ]);

            foreach ($lines as $line) {
                $qtyNeeded = (int) $line['quantity'];
                if ($qtyNeeded <= 0) {
                    throw ValidationException::withMessages([
                        'lines' => 'Issuance quantity must be greater than zero.',
                    ]);
                }

                $item = Item::lockForUpdate()->findOrFail($line['item_id']);
                $runningBalance = (int) StockBatch::where('item_id', $item->id)
                    ->lockForUpdate()
                    ->sum('quantity_remaining');

                if (! empty($line['stock_batch_id'])) {
                    $batch = StockBatch::where('item_id', $item->id)
                        ->lockForUpdate()
                        ->findOrFail($line['stock_batch_id']);

                    if ($batch->quantity_remaining < $qtyNeeded) {
                        throw ValidationException::withMessages([
                            'lines' => "Insufficient stock in batch {$batch->batch_number} for {$item->description}. Available: {$batch->quantity_remaining}.",
                        ]);
                    }

                    $batchesToDeduct = [['batch' => $batch, 'qty' => $qtyNeeded]];
                } else {
                    $availableBatches = StockBatch::where('item_id', $item->id)
                        ->available()
                        ->fefo()
                        ->lockForUpdate()
                        ->get();

                    $totalAvailable = $availableBatches->sum('quantity_remaining');
                    if ($totalAvailable < $qtyNeeded) {
                        throw ValidationException::withMessages([
                            'lines' => "Insufficient stock for {$item->description}. Requested: {$qtyNeeded}, Available: {$totalAvailable}.",
                        ]);
                    }

                    $batchesToDeduct = [];
                    $remaining = $qtyNeeded;
                    foreach ($availableBatches as $batch) {
                        if ($remaining <= 0) {
                            break;
                        }
                        $take = min($batch->quantity_remaining, $remaining);
                        $batchesToDeduct[] = ['batch' => $batch, 'qty' => $take];
                        $remaining -= $take;
                    }
                }

                foreach ($batchesToDeduct as $allocation) {
                    /** @var StockBatch $batch */
                    $batch = $allocation['batch'];
                    $deductQty = $allocation['qty'];
                    $unitCost = (float) $batch->unit_cost;
                    $totalCost = round($deductQty * $unitCost, 2);

                    $batch->decrement('quantity_remaining', $deductQty);
                    $runningBalance -= $deductQty;

                    IssuanceItem::create([
                        'issuance_id' => $issuance->id,
                        'item_id' => $item->id,
                        'stock_batch_id' => $batch->id,
                        'quantity' => $deductQty,
                        'unit_cost' => $unitCost,
                        'total_cost' => $totalCost,
                    ]);

                    StockMovement::create([
                        'item_id' => $item->id,
                        'stock_batch_id' => $batch->id,
                        'supplier_id' => $batch->supplier_id,
                        'movement_type' => MovementType::Issue,
                        'reference_type' => Issuance::class,
                        'reference_id' => $issuance->id,
                        'reference_no' => $issuance->reference_no,
                        'party_name' => $partyName,
                        'movement_date' => $header['issuance_date'],
                        'quantity_in' => 0,
                        'quantity_out' => $deductQty,
                        'unit_cost' => $unitCost,
                        'total_cost' => $totalCost,
                        'balance_after' => $runningBalance,
                        'user_id' => $userId,
                        'remarks' => $header['notes'] ?? null,
                    ]);
                }
            }

            return $issuance->fresh(['ward', 'items.item', 'items.stockBatch']);
        });
    }

    public function recordSupplierReturn(array $header, array $lines, ?int $userId = null): SupplierReturn
    {
        return DB::transaction(function () use ($header, $lines, $userId) {
            $supplier = Supplier::findOrFail($header['supplier_id']);

            $return = SupplierReturn::create([
                'reference_no' => $header['reference_no'] ?: $this->generateReference('RET', SupplierReturn::class, 'reference_no'),
                'supplier_id' => $supplier->id,
                'return_date' => $header['return_date'],
                'reason' => $header['reason'],
                'returned_by' => $userId,
                'notes' => $header['notes'] ?? null,
            ]);

            foreach ($lines as $line) {
                $qty = (int) $line['quantity'];
                if ($qty <= 0) {
                    throw ValidationException::withMessages([
                        'lines' => 'Return quantity must be greater than zero.',
                    ]);
                }

                $batch = StockBatch::lockForUpdate()->findOrFail($line['stock_batch_id']);
                if ($batch->supplier_id !== $supplier->id) {
                    throw ValidationException::withMessages([
                        'lines' => "Batch {$batch->batch_number} does not belong to {$supplier->name}.",
                    ]);
                }

                $item = Item::lockForUpdate()->findOrFail($batch->item_id);
                $currentBalance = (int) StockBatch::where('item_id', $item->id)
                    ->lockForUpdate()
                    ->sum('quantity_remaining');

                if ($batch->quantity_remaining < $qty) {
                    throw ValidationException::withMessages([
                        'lines' => "Return quantity ({$qty}) exceeds remaining stock ({$batch->quantity_remaining}) in batch {$batch->batch_number}.",
                    ]);
                }

                $unitCost = (float) $batch->unit_cost;
                $totalCost = round($qty * $unitCost, 2);

                $batch->decrement('quantity_remaining', $qty);
                $newBalance = $currentBalance - $qty;

                SupplierReturnItem::create([
                    'supplier_return_id' => $return->id,
                    'item_id' => $item->id,
                    'stock_batch_id' => $batch->id,
                    'quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'total_cost' => $totalCost,
                ]);

                $reasonLabel = $return->reason->getLabel();
                $remarks = trim($reasonLabel . ($return->notes ? " - {$return->notes}" : ''));

                StockMovement::create([
                    'item_id' => $item->id,
                    'stock_batch_id' => $batch->id,
                    'supplier_id' => $supplier->id,
                    'movement_type' => MovementType::ReturnToSupplier,
                    'reference_type' => SupplierReturn::class,
                    'reference_id' => $return->id,
                    'reference_no' => $return->reference_no,
                    'party_name' => $supplier->name,
                    'movement_date' => $header['return_date'],
                    'quantity_in' => 0,
                    'quantity_out' => $qty,
                    'unit_cost' => $unitCost,
                    'total_cost' => $totalCost,
                    'balance_after' => $newBalance,
                    'user_id' => $userId,
                    'remarks' => $remarks,
                ]);
            }

            return $return->fresh(['supplier', 'items.item', 'items.stockBatch']);
        });
    }

    public function recordAdjustment(int $batchId, int $newQuantity, string $reason, ?int $userId = null, ?string $date = null): StockMovement
    {
        return DB::transaction(function () use ($batchId, $newQuantity, $reason, $userId, $date) {
            if ($newQuantity < 0) {
                throw ValidationException::withMessages([
                    'new_quantity' => 'Adjusted quantity cannot be negative.',
                ]);
            }

            $batch = StockBatch::lockForUpdate()->findOrFail($batchId);
            $item = Item::lockForUpdate()->findOrFail($batch->item_id);

            $delta = $newQuantity - $batch->quantity_remaining;
            if ($delta === 0) {
                throw ValidationException::withMessages([
                    'new_quantity' => 'New quantity is the same as the current batch quantity.',
                ]);
            }

            $currentTotal = (int) StockBatch::where('item_id', $item->id)
                ->lockForUpdate()
                ->sum('quantity_remaining');

            $batch->update(['quantity_remaining' => $newQuantity]);
            $newTotal = $currentTotal + $delta;
            $absDelta = abs($delta);
            $unitCost = (float) $batch->unit_cost;

            return StockMovement::create([
                'item_id' => $item->id,
                'stock_batch_id' => $batch->id,
                'supplier_id' => $batch->supplier_id,
                'movement_type' => MovementType::Adjustment,
                'reference_type' => StockBatch::class,
                'reference_id' => $batch->id,
                'reference_no' => 'ADJ-' . now()->format('Ymd-His'),
                'party_name' => 'Physical Count / Adjustment',
                'movement_date' => $date ?? now()->toDateString(),
                'quantity_in' => $delta > 0 ? $absDelta : 0,
                'quantity_out' => $delta < 0 ? $absDelta : 0,
                'unit_cost' => $unitCost,
                'total_cost' => round($absDelta * $unitCost, 2),
                'balance_after' => $newTotal,
                'user_id' => $userId,
                'remarks' => $reason,
            ]);
        });
    }

    private function generateReference(string $prefix, string $modelClass, string $column): string
    {
        $datePart = now()->format('Ymd');
        $base = "{$prefix}-{$datePart}-";
        $count = $modelClass::where($column, 'like', "{$base}%")->count() + 1;

        return $base . str_pad((string) $count, 4, '0', STR_PAD_LEFT);
    }
}
