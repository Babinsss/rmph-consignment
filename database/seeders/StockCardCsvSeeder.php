<?php

namespace Database\Seeders;

use App\Enums\ItemCategory;
use App\Enums\MovementType;
use App\Enums\RecipientType;
use App\Models\Delivery;
use App\Models\Issuance;
use App\Models\IssuanceItem;
use App\Models\Item;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Ward;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StockCardCsvSeeder extends Seeder
{
    private const KNOWN_WARD_ALIASES = [
        'CSR' => 'CSR (Central Supply Room)',
        'OPTHA' => 'OPTHA DEPT',
        'OPTHA DEPT' => 'OPTHA DEPT',
        'DIALYSIS' => 'DIALYSIS',
        'GUGMA DIALYSIS' => 'GUGMA DIALYSIS',
        'LANOT DIALYSIS' => 'LANOT DIALYSIS',
        'ER' => 'ER',
        'OR' => 'OR',
        'ICU' => 'ICU',
        'NICU' => 'NICU',
        'DR' => 'DR',
        'PHARMACY' => 'PHARMACY MAIN',
    ];

    public function run(): void
    {
        if (StockMovement::query()->exists()) {
            return;
        }

        $csvPath = database_path('seeders/data/medical_supplies_stock_cards.csv');
        if (! is_file($csvPath)) {
            $this->command?->warn("Stock card CSV not found at {$csvPath}");

            return;
        }

        $adminId = User::query()->orderBy('id')->value('id');
        $cards = $this->parseCards($csvPath);

        DB::transaction(function () use ($cards, $adminId): void {
            $supplierCache = [];
            $wardCache = [];
            $itemCache = [];
            $cardCounter = 0;

            foreach ($cards as $card) {
                if ($card['description'] === '' || empty($card['rows'])) {
                    continue;
                }

                $cardCounter++;
                $itemKey = mb_strtoupper($card['description']);

                if (! isset($itemCache[$itemKey])) {
                    $item = Item::query()->firstOrCreate(
                        [
                            'description' => $card['description'],
                            'category' => ItemCategory::MedicalSupply->value,
                        ],
                        [
                            'stock_no' => $card['stock_no'] !== '' ? $card['stock_no'] : sprintf('MS-%04d', $cardCounter),
                            'unit' => $card['unit'] !== '' ? $card['unit'] : 'PIECE',
                            'location' => $card['location'] !== '' ? $card['location'] : 'Consignment Section',
                            'reorder_point' => $card['reorder_point'] > 0 ? $card['reorder_point'] : 20,
                            'is_active' => true,
                        ]
                    );
                    $itemCache[$itemKey] = $item;
                } else {
                    $item = $itemCache[$itemKey];
                }

                $runningBalance = 0;
                $lastUnitCost = 0.0;
                $lastDate = '2025-01-01';
                $cardSupplier = $this->detectCardSupplier($card['rows'], $supplierCache);
                $cardBatches = [];
                $noteOnlyRemarks = [];

                foreach ($card['rows'] as $rowIdx => $row) {
                    $date = $this->parseDate($row['date']) ?? $lastDate;
                    $lastDate = $date;
                    $party = $this->cleanText($row['party']);
                    $qtyIn = $row['qty_in'];
                    $qtyOut = $row['qty_out'];
                    $unitCost = $row['unit_cost'] > 0 ? $row['unit_cost'] : $lastUnitCost;
                    if ($unitCost > 0) {
                        $lastUnitCost = $unitCost;
                    }

                    // Capture remark-only lines (e.g. physical pull-out/return memos)
                    if ($qtyIn === 0 && $qtyOut === 0) {
                        $remarkText = trim(implode(' ', array_filter([$row['reference'], $party, $row['extra']])));
                        if ($remarkText !== '') {
                            $noteOnlyRemarks[] = $remarkText;
                        }

                        continue;
                    }

                    $ward = $this->resolveWardIfMatched($party, $wardCache);

                    if ($qtyIn > 0) {
                        // A ward in RECEIVED column represents a ward return back to consignment stock.
                        if ($ward !== null) {
                            $runningBalance += $qtyIn;
                            $batch = $this->ensureCardBatch(
                                $cardBatches,
                                $item,
                                $cardSupplier,
                                $unitCost,
                                $date,
                                $cardCounter,
                                $adminId,
                                $qtyIn,
                                'Return/transfer from '.$ward->name
                            );

                            StockMovement::create([
                                'item_id' => $item->id,
                                'stock_batch_id' => $batch->id,
                                'supplier_id' => $cardSupplier->id,
                                'movement_type' => MovementType::Adjustment->value,
                                'reference_type' => 'historical_card',
                                'reference_id' => null,
                                'reference_no' => $row['reference'] !== '' ? $row['reference'] : sprintf('HIST-ADJ-%04d-%d', $cardCounter, $rowIdx + 1),
                                'party_name' => $ward->name,
                                'movement_date' => $date,
                                'quantity_in' => $qtyIn,
                                'quantity_out' => 0,
                                'unit_cost' => $unitCost,
                                'total_cost' => round($qtyIn * $unitCost, 2),
                                'balance_after' => $row['bal_qty'] ?? $runningBalance,
                                'user_id' => $adminId,
                                'remarks' => trim('Imported from GF-18 Stock Card'.($row['extra'] !== '' ? ' | '.$row['extra'] : '')),
                            ]);
                        } else {
                            $supplier = $this->resolveSupplier($party !== '' ? $party : $cardSupplier->name, $supplierCache);
                            $cardSupplier = $supplier;
                            $runningBalance += $qtyIn;

                            $drNo = $row['reference'] !== '' ? $row['reference'] : sprintf('HIST-DR-%04d-%d', $cardCounter, $rowIdx + 1);
                            $delivery = Delivery::create([
                                'dr_number' => $drNo,
                                'supplier_id' => $supplier->id,
                                'delivery_date' => $date,
                                'received_by' => $adminId,
                                'notes' => 'Imported from historical GF-18 stock card',
                            ]);

                            $batchNo = sprintf('GF18-%04d-%02d', $cardCounter, count($cardBatches) + 1);
                            $batch = StockBatch::create([
                                'item_id' => $item->id,
                                'supplier_id' => $supplier->id,
                                'delivery_id' => $delivery->id,
                                'batch_number' => $batchNo,
                                'expiry_date' => null,
                                'unit_cost' => $unitCost,
                                'quantity_received' => $qtyIn,
                                'quantity_remaining' => $qtyIn,
                                'received_date' => $date,
                                'notes' => 'Imported from Excel GF-18 stock card',
                            ]);
                            $cardBatches[] = $batch;

                            StockMovement::create([
                                'item_id' => $item->id,
                                'stock_batch_id' => $batch->id,
                                'supplier_id' => $supplier->id,
                                'movement_type' => MovementType::Receive->value,
                                'reference_type' => Delivery::class,
                                'reference_id' => $delivery->id,
                                'reference_no' => $drNo,
                                'party_name' => $supplier->name,
                                'movement_date' => $date,
                                'quantity_in' => $qtyIn,
                                'quantity_out' => 0,
                                'unit_cost' => $unitCost,
                                'total_cost' => round($qtyIn * $unitCost, 2),
                                'balance_after' => $row['bal_qty'] ?? $runningBalance,
                                'user_id' => $adminId,
                                'remarks' => $row['extra'] !== '' ? $row['extra'] : 'Imported GF-18 delivery',
                            ]);
                        }
                    }

                    if ($qtyOut > 0) {
                        $runningBalance -= $qtyOut;
                        if ($ward === null) {
                            $ward = $party !== ''
                                ? $this->resolveWard($party, $wardCache)
                                : $this->resolveWard('CSR', $wardCache);
                        }

                        $batch = $this->ensureCardBatch(
                            $cardBatches,
                            $item,
                            $cardSupplier,
                            $unitCost,
                            $date,
                            $cardCounter,
                            $adminId,
                            0,
                            'Historical issuance reference batch'
                        );

                        $issuanceRef = $row['reference'] !== '' ? $row['reference'] : sprintf('HIST-ISS-%04d-%d', $cardCounter, $rowIdx + 1);
                        if (Issuance::query()->where('reference_no', $issuanceRef)->exists()) {
                            $issuanceRef .= '-'.$rowIdx;
                        }

                        $issuance = Issuance::create([
                            'reference_no' => $issuanceRef,
                            'issuance_date' => $date,
                            'recipient_type' => RecipientType::Ward->value,
                            'ward_id' => $ward->id,
                            'issued_by' => $adminId,
                            'notes' => 'Imported from historical GF-18 stock card',
                        ]);

                        IssuanceItem::create([
                            'issuance_id' => $issuance->id,
                            'item_id' => $item->id,
                            'stock_batch_id' => $batch->id,
                            'quantity' => $qtyOut,
                            'unit_cost' => $unitCost,
                            'total_cost' => round($qtyOut * $unitCost, 2),
                        ]);

                        $this->deductFromCardBatches($cardBatches, $qtyOut);

                        StockMovement::create([
                            'item_id' => $item->id,
                            'stock_batch_id' => $batch->id,
                            'supplier_id' => $cardSupplier->id,
                            'movement_type' => MovementType::Issue->value,
                            'reference_type' => Issuance::class,
                            'reference_id' => $issuance->id,
                            'reference_no' => $issuanceRef,
                            'party_name' => $ward->name,
                            'movement_date' => $date,
                            'quantity_in' => 0,
                            'quantity_out' => $qtyOut,
                            'unit_cost' => $unitCost,
                            'total_cost' => round($qtyOut * $unitCost, 2),
                            'balance_after' => $row['bal_qty'] ?? $runningBalance,
                            'user_id' => $adminId,
                            'remarks' => $row['extra'] !== '' ? $row['extra'] : 'Imported GF-18 issuance',
                        ]);
                    }
                }

                // Reconcile remaining batch quantities to match the card's final balance safely (>= 0).
                $lastRow = end($card['rows']);
                $finalBalance = $lastRow['bal_qty'] ?? $runningBalance;
                $targetRemaining = max(0, (int) $finalBalance);
                $this->reconcileBatches($cardBatches, $targetRemaining);

                if (! empty($noteOnlyRemarks)) {
                    $existingNotes = trim((string) $item->notes);
                    $joined = implode(' | ', array_unique($noteOnlyRemarks));
                    $item->update([
                        'notes' => $existingNotes !== '' ? $existingNotes."\n".$joined : $joined,
                    ]);
                }
            }
        });
    }

    private function parseCards(string $csvPath): array
    {
        $handle = fopen($csvPath, 'r');
        $cards = [];
        $current = null;

        while (($row = fgetcsv($handle)) !== false) {
            $c0 = trim((string) ($row[0] ?? ''));
            $c1 = trim((string) ($row[1] ?? ''));
            $c2 = trim((string) ($row[2] ?? ''));
            $c3 = trim((string) ($row[3] ?? ''));

            if ($c0 === 'GENERAL FORM NO. 18') {
                if ($current !== null) {
                    $cards[] = $current;
                }
                $current = [
                    'stock_no' => '',
                    'location' => '',
                    'reorder_point' => 0,
                    'description' => '',
                    'unit' => 'PIECE',
                    'rows' => [],
                ];

                continue;
            }

            if ($current === null) {
                continue;
            }

            if (str_starts_with($c0, 'S T O C K')) {
                $current['stock_no'] = trim((string) ($row[10] ?? ''));

                continue;
            }

            if ($c0 === 'AGENCY/ OFFICE:') {
                $current['location'] = trim((string) ($row[5] ?? ''));
                $current['reorder_point'] = (int) preg_replace('/\D+/', '', (string) ($row[11] ?? '0'));

                continue;
            }

            if ($c3 === 'DESCRIPTION:') {
                $current['description'] = $this->cleanText((string) ($row[4] ?? ''));
                $unit = $this->cleanText((string) ($row[10] ?? ''));
                if ($unit !== '') {
                    $current['unit'] = $unit;
                }

                continue;
            }

            if (
                in_array($c0, ['Revised January 1992', 'DATE'], true)
                || $c3 === 'QTY'
                || trim(implode('', $row)) === ''
            ) {
                continue;
            }

            $qtyIn = $this->parseInt($row[3] ?? '');
            $inUnitCost = $this->parseFloat($row[4] ?? '');
            $qtyOut = $this->parseInt($row[6] ?? '');
            $col7Text = trim((string) ($row[7] ?? ''));
            $outUnitCost = 0.0;
            if ($qtyOut === 0 && $col7Text !== '' && is_numeric(str_replace(',', '', $col7Text))) {
                $qtyOut = $this->parseInt($col7Text);
            } elseif ($col7Text !== '' && is_numeric(str_replace(',', '', $col7Text))) {
                $outUnitCost = $this->parseFloat($col7Text);
            }

            $balQty = trim((string) ($row[9] ?? '')) !== '' ? $this->parseInt($row[9], allowNegative: true) : null;
            $balUnitCost = $this->parseFloat($row[10] ?? '');

            $unitCost = $inUnitCost > 0 ? $inUnitCost : ($balUnitCost > 0 ? $balUnitCost : $outUnitCost);

            $extraParts = [];
            for ($i = 12; $i < count($row); $i++) {
                $val = trim((string) ($row[$i] ?? ''));
                if ($val !== '') {
                    $extraParts[] = $val;
                }
            }

            // Capture remarks typed into date/ref/party columns when quantities are absent
            if ($qtyIn === 0 && $qtyOut === 0 && $balQty === null) {
                $textNote = trim(implode(' ', array_filter([$c0, $c1, $c2, ...$extraParts])));
                if ($textNote !== '') {
                    $current['rows'][] = [
                        'date' => '',
                        'reference' => '',
                        'party' => $textNote,
                        'qty_in' => 0,
                        'unit_cost' => 0.0,
                        'qty_out' => 0,
                        'bal_qty' => null,
                        'extra' => '',
                    ];
                }

                continue;
            }

            $current['rows'][] = [
                'date' => $c0,
                'reference' => $c1,
                'party' => $c2,
                'qty_in' => $qtyIn,
                'unit_cost' => $unitCost,
                'qty_out' => $qtyOut,
                'bal_qty' => $balQty,
                'extra' => implode(' ', $extraParts),
            ];
        }

        if ($current !== null) {
            $cards[] = $current;
        }

        fclose($handle);

        return $cards;
    }

    private function detectCardSupplier(array $rows, array &$supplierCache): Supplier
    {
        foreach ($rows as $row) {
            if ($row['qty_in'] > 0 && $row['party'] !== '') {
                $upper = mb_strtoupper($this->cleanText($row['party']));
                if (! isset(self::KNOWN_WARD_ALIASES[$upper])) {
                    return $this->resolveSupplier($row['party'], $supplierCache);
                }
            }
        }

        return $this->resolveSupplier('CONSIGNMENT GENERAL SUPPLIER', $supplierCache);
    }

    private function resolveSupplier(string $rawName, array &$cache): Supplier
    {
        $name = mb_strtoupper($this->cleanText($rawName));
        if ($name === '') {
            $name = 'CONSIGNMENT GENERAL SUPPLIER';
        }

        if (isset($cache[$name])) {
            return $cache[$name];
        }

        $supplier = Supplier::query()->firstOrCreate(
            ['name' => $name],
            [
                'code' => Str::upper(Str::substr(preg_replace('/[^A-Za-z0-9]/', '', $name), 0, 12)) ?: 'SUP',
                'is_active' => true,
            ]
        );

        return $cache[$name] = $supplier;
    }

    private function resolveWardIfMatched(string $rawName, array &$cache): ?Ward
    {
        $upper = mb_strtoupper($this->cleanText($rawName));
        if ($upper === '' || ! isset(self::KNOWN_WARD_ALIASES[$upper])) {
            return null;
        }

        return $this->resolveWard($upper, $cache);
    }

    private function resolveWard(string $rawName, array &$cache): Ward
    {
        $upper = mb_strtoupper($this->cleanText($rawName));
        $name = self::KNOWN_WARD_ALIASES[$upper] ?? $upper;
        if ($name === '') {
            $name = 'CSR (Central Supply Room)';
        }

        if (isset($cache[$name])) {
            return $cache[$name];
        }

        $codes = [$upper];
        foreach (self::KNOWN_WARD_ALIASES as $aliasKey => $aliasName) {
            if (strcasecmp($aliasName, $name) === 0) {
                $codes[] = (string) $aliasKey;
            }
        }
        $codes = array_values(array_unique(array_filter($codes)));

        $ward = Ward::query()
            ->where('name', $name)
            ->when($codes !== [], fn ($query) => $query->orWhereIn('code', $codes))
            ->first();

        if (! $ward) {
            $ward = Ward::query()->create([
                'name' => $name,
                'code' => Str::upper(Str::substr(preg_replace('/[^A-Za-z0-9]/', '', $name), 0, 12)) ?: 'WARD',
                'type' => str_contains($name, 'PHARMACY') ? 'pharmacy' : (str_contains($name, 'DEPT') ? 'department' : 'ward'),
                'is_active' => true,
            ]);
        }

        return $cache[$name] = $ward;
    }

    private function ensureCardBatch(
        array &$cardBatches,
        Item $item,
        Supplier $supplier,
        float $unitCost,
        string $date,
        int $cardCounter,
        ?int $adminId,
        int $qtyReceived,
        string $note
    ): StockBatch {
        if (! empty($cardBatches)) {
            $latest = end($cardBatches);
            if ($qtyReceived > 0) {
                $latest->increment('quantity_received', $qtyReceived);
                $latest->increment('quantity_remaining', $qtyReceived);
            }

            return $latest;
        }

        $batch = StockBatch::create([
            'item_id' => $item->id,
            'supplier_id' => $supplier->id,
            'delivery_id' => null,
            'batch_number' => sprintf('GF18-%04d-00', $cardCounter),
            'expiry_date' => null,
            'unit_cost' => $unitCost,
            'quantity_received' => $qtyReceived,
            'quantity_remaining' => $qtyReceived,
            'received_date' => $date,
            'notes' => $note,
        ]);

        $cardBatches[] = $batch;

        return $batch;
    }

    private function deductFromCardBatches(array &$cardBatches, int $qty): void
    {
        $left = $qty;
        foreach ($cardBatches as $batch) {
            if ($left <= 0) {
                break;
            }
            if ($batch->quantity_remaining <= 0) {
                continue;
            }
            $take = min($left, (int) $batch->quantity_remaining);
            $batch->decrement('quantity_remaining', $take);
            $batch->refresh();
            $left -= $take;
        }
    }

    private function reconcileBatches(array $cardBatches, int $targetRemaining): void
    {
        if (empty($cardBatches)) {
            return;
        }

        $currentTotal = 0;
        foreach ($cardBatches as $batch) {
            $batch->refresh();
            $currentTotal += (int) $batch->quantity_remaining;
        }

        if ($currentTotal === $targetRemaining) {
            return;
        }

        // Zero all batches and assign remaining to newest batch(es) up to their received quantity.
        foreach ($cardBatches as $batch) {
            $batch->update(['quantity_remaining' => 0]);
        }

        $remainingToAssign = $targetRemaining;
        foreach (array_reverse($cardBatches) as $batch) {
            if ($remainingToAssign <= 0) {
                break;
            }
            $cap = max((int) $batch->quantity_received, $remainingToAssign);
            $assign = min($cap, $remainingToAssign);
            $batch->update(['quantity_remaining' => $assign]);
            $remainingToAssign -= $assign;
        }
    }

    private function parseDate(string $value): ?string
    {
        $clean = str_replace('\\', '/', trim($value));
        if ($clean === '') {
            return null;
        }

        foreach (['Y-m-d', 'n/j/Y', 'm/d/Y', 'n/j/y'] as $format) {
            try {
                $dt = Carbon::createFromFormat($format, $clean);
                if ($dt !== false && $dt->year >= 2000 && $dt->year <= 2035) {
                    return $dt->toDateString();
                }
            } catch (\Throwable) {
            }
        }

        return null;
    }

    private function parseInt(string $value, bool $allowNegative = false): int
    {
        $clean = str_replace([',', ' '], '', trim($value));
        if ($clean === '' || ! is_numeric($clean)) {
            return 0;
        }
        $int = (int) round((float) $clean);

        return $allowNegative ? $int : max(0, $int);
    }

    private function parseFloat(string $value): float
    {
        $clean = str_replace([',', ' '], '', trim($value));
        if ($clean === '' || ! is_numeric($clean)) {
            return 0.0;
        }

        return round(max(0.0, (float) $clean), 2);
    }

    private function cleanText(string $value): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $value));
    }
}
