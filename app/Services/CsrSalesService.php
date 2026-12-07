<?php

namespace App\Services;

use App\Models\CsrCashEntry;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CsrSalesService
{
    public const CSR_LOCATIONS = ['CSSR', 'CSR'];

    public const CSR_CHARGE_CODES = ['DRUMF', 'DRUMN', 'DRUM3'];

    public const CHARGE_CODE_LABELS = [
        'DRUMF' => 'DRUMF - Medical Supplies (Consignment)',
        'DRUMN' => 'DRUMN - Medical Supplies',
        'DRUM3' => 'DRUM3 - Dialysis Supplies (Consignment)',
    ];

    /**
     * Fetch read-only CSR charged issuances and returns from iHOMIS, merged with local cash entries.
     *
     * @return array{
     *     rows: Collection<int, object>,
     *     suppliers: array<string, string>,
     *     totals: array{
     *         charge_slips: int,
     *         charged_qty: int,
     *         cash_qty: int,
     *         total_qty_dispensed: int,
     *         charged_sales: float,
     *         cash_sales: float,
     *         total_sales: float,
     *         return_slips: int,
     *         return_qty: float,
     *         return_amount: float
     *     },
     *     error: ?string
     * }
     */
    public function periodSummary(string $period = 'day', array $filters = []): array
    {
        [$start, $end] = $this->resolvePeriodBounds($period, $filters);
        $startStr = $start->format('Y-m-d H:i:s');
        $endStr = $end->format('Y-m-d H:i:s');

        $chrgcode = ! empty($filters['chrgcode']) && in_array($filters['chrgcode'], self::CSR_CHARGE_CODES, true)
            ? (string) $filters['chrgcode']
            : null;
        $supplier = trim((string) ($filters['supplier'] ?? ''));
        $search = trim((string) ($filters['search'] ?? ''));

        $cashEntries = $this->fetchLocalCashEntries($period, $start, $end, $chrgcode, $supplier, $search);

        try {
            $conn = $this->ihomisConnection();

            $baseIssued = $conn->table('hrqdissue as i')
                ->leftJoin('hclass2 as c2', 'i.cl2comb', '=', 'c2.cl2comb')
                ->leftJoin('hclass1 as c1', 'c2.cl1comb', '=', 'c1.cl1comb')
                ->whereIn('i.locacode', self::CSR_LOCATIONS)
                ->where('i.status', 'A')
                ->where('i.issuedte', '>=', $startStr)
                ->where('i.issuedte', '<', $endStr)
                ->when(
                    $chrgcode !== null,
                    fn ($q) => $q->where('i.chrgcode', $chrgcode),
                    fn ($q) => $q->whereIn('i.chrgcode', self::CSR_CHARGE_CODES)
                );

            $supplierOptions = (clone $baseIssued)
                ->selectRaw("DISTINCT COALESCE(NULLIF(TRIM(c1.cl1desc), ''), 'CSR') as supplier_name")
                ->orderBy('supplier_name')
                ->pluck('supplier_name')
                ->mapWithKeys(fn (string $name): array => [$name => $name])
                ->all();

            $filteredIssued = $this->applyItemAndSupplierFilters(clone $baseIssued, $supplier, $search);

            $issuedRows = (clone $filteredIssued)
                ->groupBy('i.cl2comb', 'i.chrgcode', DB::raw('COALESCE(i.pchrgup, 0)'), 'c2.cl2desc', 'c1.cl1desc')
                ->select([
                    'i.cl2comb',
                    'i.chrgcode',
                    DB::raw('COALESCE(i.pchrgup, 0) as unit_price'),
                    DB::raw("COALESCE(NULLIF(TRIM(c2.cl2desc), ''), i.cl2comb) as item_description"),
                    DB::raw("COALESCE(NULLIF(TRIM(c1.cl1desc), ''), 'CSR') as supplier_name"),
                    DB::raw("COUNT(DISTINCT NULLIF(TRIM(i.pcchrgcod), '')) as charge_slips"),
                    DB::raw('SUM(COALESCE(i.qty, 0)) as charged_qty'),
                    DB::raw('SUM(COALESCE(i.pcchrgamt, 0)) as charged_sales'),
                ])
                ->get();

            $distinctSlips = (int) ((clone $filteredIssued)
                ->selectRaw("COUNT(DISTINCT NULLIF(TRIM(i.pcchrgcod), '')) as slip_count")
                ->value('slip_count') ?? 0);

            $returnsQuery = $conn->table('hrqdreturn as r')
                ->leftJoin('hclass2 as c2', 'r.cl2comb', '=', 'c2.cl2comb')
                ->leftJoin('hclass1 as c1', 'c2.cl1comb', '=', 'c1.cl1comb')
                ->whereIn('r.locacode', self::CSR_LOCATIONS)
                ->where('r.status', 'A')
                ->where('r.returndate', '>=', $startStr)
                ->where('r.returndate', '<', $endStr)
                ->when(
                    $chrgcode !== null,
                    fn ($q) => $q->where('r.chrgcode', $chrgcode),
                    fn ($q) => $q->whereIn('r.chrgcode', self::CSR_CHARGE_CODES)
                );

            $returnsSummary = $this->applyItemAndSupplierFilters($returnsQuery, $supplier, $search, 'r.cl2comb')
                ->selectRaw("COUNT(DISTINCT NULLIF(TRIM(r.pcchrgcod), '')) as return_slips, SUM(COALESCE(r.qty, 0)) as return_qty, SUM(COALESCE(r.pcchrgamt, 0)) as return_amount")
                ->first();

            $error = null;
        } catch (\Throwable $e) {
            $issuedRows = collect();
            $supplierOptions = [];
            $distinctSlips = 0;
            $returnsSummary = null;
            $error = 'Unable to connect to iHOMIS read-only database: '.$e->getMessage();
        }

        foreach ($cashEntries as $entry) {
            if (! empty($entry->supplier_name) && ! isset($supplierOptions[$entry->supplier_name])) {
                $supplierOptions[$entry->supplier_name] = $entry->supplier_name;
            }
        }
        ksort($supplierOptions);

        $merged = $this->mergeIssuedAndCash($issuedRows, $cashEntries);

        $chargedQty = (int) $merged->sum('charged_qty');
        $cashQty = (int) $merged->sum('cash_qty');
        $chargedSales = round((float) $merged->sum('charged_sales'), 2);
        $cashSales = round((float) $merged->sum('cash_sales'), 2);

        return [
            'rows' => $merged,
            'suppliers' => $supplierOptions,
            'totals' => [
                'charge_slips' => $distinctSlips,
                'charged_qty' => $chargedQty,
                'cash_qty' => $cashQty,
                'total_qty_dispensed' => $chargedQty + $cashQty,
                'charged_sales' => $chargedSales,
                'cash_sales' => $cashSales,
                'total_sales' => round($chargedSales + $cashSales, 2),
                'return_slips' => (int) ($returnsSummary->return_slips ?? 0),
                'return_qty' => (float) ($returnsSummary->return_qty ?? 0),
                'return_amount' => round((float) ($returnsSummary->return_amount ?? 0), 2),
            ],
            'error' => $error,
        ];
    }

    /**
     * Save or remove a manual daily or monthly CASH (QTY) entry in the local database.
     */
    public function saveCashQty(array $data, User $user): void
    {
        $periodType = ($data['period_type'] ?? 'day') === 'month' ? 'month' : 'day';
        $parsedDate = Carbon::parse((string) $data['entry_date']);
        $entryDate = $periodType === 'month'
            ? $parsedDate->copy()->startOfMonth()->toDateString()
            : $parsedDate->toDateString();
        $cl2comb = trim((string) $data['cl2comb']);
        $unitPrice = round(max(0, (float) $data['unit_price']), 2);
        $formattedPrice = number_format($unitPrice, 2, '.', '');
        $cashQty = max(0, (int) $data['cash_qty']);

        $existing = CsrCashEntry::query()
            ->where('period_type', $periodType)
            ->whereDate('entry_date', $entryDate)
            ->where('cl2comb', $cl2comb)
            ->where('unit_price', $formattedPrice)
            ->first();

        if ($cashQty === 0) {
            if ($periodType === 'day') {
                $existing?->delete();

                return;
            }

            $monthEnd = $parsedDate->copy()->startOfMonth()->addMonth()->toDateString();
            $hasDailyEntries = CsrCashEntry::query()
                ->where('period_type', 'day')
                ->whereDate('entry_date', '>=', $entryDate)
                ->whereDate('entry_date', '<', $monthEnd)
                ->where('cl2comb', $cl2comb)
                ->where('unit_price', $formattedPrice)
                ->exists();

            if (! $hasDailyEntries) {
                $existing?->delete();

                return;
            }
        }

        $attributes = [
            'period_type' => $periodType,
            'entry_date' => $entryDate,
            'cl2comb' => $cl2comb,
            'unit_price' => $formattedPrice,
            'item_description' => trim((string) ($data['item_description'] ?? $cl2comb)),
            'supplier_name' => ($data['supplier_name'] ?? null) !== '' ? trim((string) $data['supplier_name']) : null,
            'chrgcode' => ($data['chrgcode'] ?? null) !== '' ? trim((string) $data['chrgcode']) : null,
            'cash_qty' => $cashQty,
            'updated_by' => $user->id,
        ];

        if ($existing) {
            $existing->update($attributes);
        } else {
            CsrCashEntry::query()->create($attributes);
        }
    }

    /**
     * Quick Today / Month / Year totals for the CSR Overview stats widget.
     *
     * @return array<string, array{charge_slips: int, total_qty_dispensed: int, total_sales: float, charged_sales: float, cash_sales: float}>
     */
    public function overviewStats(): array
    {
        $conn = $this->ihomisConnection();
        $now = now();

        $periods = [
            'day' => [$now->copy()->startOfDay(), $now->copy()->startOfDay()->addDay()],
            'month' => [$now->copy()->startOfMonth(), $now->copy()->startOfMonth()->addMonth()],
            'year' => [$now->copy()->startOfYear(), $now->copy()->startOfYear()->addYear()],
        ];

        $stats = [];
        foreach ($periods as $key => [$start, $end]) {
            $iss = $conn->table('hrqdissue')
                ->whereIn('locacode', self::CSR_LOCATIONS)
                ->where('status', 'A')
                ->where('issuedte', '>=', $start->format('Y-m-d H:i:s'))
                ->where('issuedte', '<', $end->format('Y-m-d H:i:s'))
                ->whereIn('chrgcode', self::CSR_CHARGE_CODES)
                ->selectRaw("COUNT(DISTINCT NULLIF(TRIM(pcchrgcod), '')) as slips, SUM(COALESCE(qty, 0)) as qty, SUM(COALESCE(pcchrgamt, 0)) as amt")
                ->first();

            $cashEntries = $this->fetchLocalCashEntries($key, $start, $end, null, '', '');

            $chargedQty = (int) ($iss->qty ?? 0);
            $cashQty = (int) $cashEntries->sum('cash_qty');
            $chargedSales = round((float) ($iss->amt ?? 0), 2);
            $cashSales = round((float) $cashEntries->sum(fn (object $entry): float => (float) $entry->unit_price * (int) $entry->cash_qty), 2);

            $stats[$key] = [
                'charge_slips' => (int) ($iss->slips ?? 0),
                'total_qty_dispensed' => $chargedQty + $cashQty,
                'charged_sales' => $chargedSales,
                'cash_sales' => $cashSales,
                'total_sales' => round($chargedSales + $cashSales, 2),
            ];
        }

        return $stats;
    }

    /**
     * Search active CSR supply catalog items in iHOMIS (`ptcode = '018'`, read-only).
     *
     * @return array<string, string>
     */
    public function searchCatalogItems(string $search = ''): array
    {
        try {
            $conn = $this->ihomisConnection();
            $like = '%'.strtolower(trim($search)).'%';

            return $conn->table('hclass2 as c2')
                ->join('hclass1 as c1', 'c2.cl1comb', '=', 'c1.cl1comb')
                ->where('c1.ptcode', '018')
                ->where('c2.cl2stat', 'A')
                ->when(trim($search) !== '', function ($q) use ($like): void {
                    $q->where(function ($sub) use ($like): void {
                        $sub->whereRaw('LOWER(c2.cl2desc) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(c2.cl2comb) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(c1.cl1desc) LIKE ?', [$like]);
                    });
                })
                ->orderBy('c2.cl2desc')
                ->limit(30)
                ->get([
                    'c2.cl2comb',
                    'c2.cl2desc',
                    'c1.cl1desc',
                    'c2.cl2retprc',
                ])
                ->mapWithKeys(function (object $row): array {
                    $code = trim((string) $row->cl2comb);
                    $desc = trim((string) $row->cl2desc);
                    $supplier = trim((string) ($row->cl1desc ?? 'CSR'));
                    $price = number_format((float) ($row->cl2retprc ?? 0), 2);

                    return [$code => "{$desc} ({$supplier}) - PHP {$price}"];
                })
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public function findCatalogItem(string $cl2comb): ?object
    {
        try {
            $conn = $this->ihomisConnection();

            return $conn->table('hclass2 as c2')
                ->leftJoin('hclass1 as c1', 'c2.cl1comb', '=', 'c1.cl1comb')
                ->where('c2.cl2comb', trim($cl2comb))
                ->select([
                    'c2.cl2comb',
                    DB::raw("COALESCE(NULLIF(TRIM(c2.cl2desc), ''), c2.cl2comb) as item_description"),
                    DB::raw("COALESCE(NULLIF(TRIM(c1.cl1desc), ''), 'CSR') as supplier_name"),
                    DB::raw('COALESCE(c2.cl2retprc, 0) as unit_price'),
                ])
                ->first();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function resolvePeriodBounds(string $period, array $filters = []): array
    {
        if ($period === 'day') {
            $baseDate = Carbon::parse((string) ($filters['date'] ?? now()->toDateString()))->startOfDay();
            $start = $baseDate->copy();
            $end = $baseDate->copy()->addDay();

            $timeFrom = trim((string) ($filters['time_from'] ?? ''));
            $timeTo = trim((string) ($filters['time_to'] ?? ''));

            if ($timeFrom !== '') {
                $start = $baseDate->copy()->setTimeFromTimeString($timeFrom);
            }

            if ($timeTo !== '') {
                $toTime = $baseDate->copy()->setTimeFromTimeString($timeTo);
                $end = strlen($timeTo) <= 5 ? $toTime->addMinute() : $toTime->addSecond();
            }

            if ($end->lessThan($start)) {
                $end = $start->copy();
            }

            return [$start, $end];
        }

        if ($period === 'month') {
            $year = (int) ($filters['year'] ?? now()->year);
            $month = (int) ($filters['month'] ?? now()->month);
            $start = Carbon::createFromDate($year, $month, 1)->startOfDay();

            return [$start, $start->copy()->addMonth()];
        }

        $year = (int) ($filters['year'] ?? now()->year);
        $start = Carbon::createFromDate($year, 1, 1)->startOfDay();

        return [$start, $start->copy()->addYear()];
    }

    private function ihomisConnection(): ConnectionInterface
    {
        $connection = DB::connection('ihomis');

        if (in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            $connection->statement('SET SESSION TRANSACTION READ ONLY');
        }

        return $connection;
    }

    private function applyItemAndSupplierFilters(object $query, string $supplier, string $search, string $codeColumn = 'i.cl2comb'): object
    {
        if ($supplier !== '') {
            $query->whereRaw("COALESCE(NULLIF(TRIM(c1.cl1desc), ''), 'CSR') = ?", [$supplier]);
        }

        if ($search !== '') {
            $like = '%'.strtolower($search).'%';
            $query->where(function ($sub) use ($like, $codeColumn): void {
                $sub->whereRaw("LOWER({$codeColumn}) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(c2.cl2desc, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(c1.cl1desc, '')) LIKE ?", [$like]);
            });
        }

        return $query;
    }

    private function fetchLocalCashEntries(string $period, Carbon $start, Carbon $end, ?string $chrgcode, string $supplier, string $search): Collection
    {
        $baseQuery = CsrCashEntry::query()
            ->when($chrgcode !== null, fn ($q) => $q->where('chrgcode', $chrgcode))
            ->when($supplier !== '', fn ($q) => $q->where('supplier_name', $supplier))
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%'.strtolower($search).'%';
                $q->where(function ($sub) use ($like): void {
                    $sub->whereRaw('LOWER(cl2comb) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(item_description) LIKE ?', [$like])
                        ->orWhereRaw("LOWER(COALESCE(supplier_name, '')) LIKE ?", [$like]);
                });
            });

        if ($period === 'day') {
            return $baseQuery
                ->where('period_type', 'day')
                ->whereDate('entry_date', $start->toDateString())
                ->get([
                    'cl2comb',
                    'unit_price',
                    'item_description',
                    'supplier_name',
                    'chrgcode',
                    'cash_qty',
                ]);
        }

        $entries = $baseQuery
            ->whereDate('entry_date', '>=', $start->toDateString())
            ->whereDate('entry_date', '<', $end->toDateString())
            ->get();

        // Within each month and (item, price), a direct monthly entry supersedes daily rows so totals never double-count.
        $monthlyBuckets = [];
        foreach ($entries as $entry) {
            $ym = $entry->entry_date->format('Y-m');
            $itemKey = $this->itemPriceKey((string) $entry->cl2comb, (float) $entry->unit_price);
            $bucketKey = $ym.'|'.$itemKey;

            if (! isset($monthlyBuckets[$bucketKey])) {
                $monthlyBuckets[$bucketKey] = [
                    'item_key' => $itemKey,
                    'cl2comb' => $entry->cl2comb,
                    'unit_price' => $entry->unit_price,
                    'item_description' => $entry->item_description,
                    'supplier_name' => $entry->supplier_name,
                    'chrgcode' => $entry->chrgcode,
                    'day_sum' => 0,
                    'month_override' => null,
                ];
            }

            if ($entry->period_type === 'month') {
                $monthlyBuckets[$bucketKey]['month_override'] = (int) $entry->cash_qty;
                $monthlyBuckets[$bucketKey]['item_description'] = $entry->item_description;
                $monthlyBuckets[$bucketKey]['supplier_name'] = $entry->supplier_name;
                $monthlyBuckets[$bucketKey]['chrgcode'] = $entry->chrgcode;
            } else {
                $monthlyBuckets[$bucketKey]['day_sum'] += (int) $entry->cash_qty;
            }
        }

        $aggregated = [];
        foreach ($monthlyBuckets as $bucket) {
            $qty = $bucket['month_override'] !== null
                ? $bucket['month_override']
                : $bucket['day_sum'];

            if ($qty <= 0) {
                continue;
            }

            $itemKey = $bucket['item_key'];
            if (! isset($aggregated[$itemKey])) {
                $aggregated[$itemKey] = (object) [
                    'cl2comb' => $bucket['cl2comb'],
                    'unit_price' => $bucket['unit_price'],
                    'item_description' => $bucket['item_description'],
                    'supplier_name' => $bucket['supplier_name'],
                    'chrgcode' => $bucket['chrgcode'],
                    'cash_qty' => $qty,
                ];
            } else {
                $aggregated[$itemKey]->cash_qty += $qty;
            }
        }

        return collect(array_values($aggregated));
    }

    private function mergeIssuedAndCash(Collection $issuedRows, Collection $cashEntries): Collection
    {
        $items = [];

        foreach ($issuedRows as $row) {
            $price = round((float) $row->unit_price, 2);
            $key = $this->itemPriceKey((string) $row->cl2comb, $price);

            if (! isset($items[$key])) {
                $items[$key] = [
                    'row_key' => $key,
                    'cl2comb' => trim((string) $row->cl2comb),
                    'chrgcode' => trim((string) $row->chrgcode),
                    'item_description' => trim((string) $row->item_description),
                    'supplier_name' => trim((string) $row->supplier_name),
                    'unit_price' => $price,
                    'charge_slips' => (int) $row->charge_slips,
                    'charged_qty' => (int) $row->charged_qty,
                    'cash_qty' => 0,
                    'charged_sales' => round((float) $row->charged_sales, 2),
                ];
            } else {
                $items[$key]['charge_slips'] += (int) $row->charge_slips;
                $items[$key]['charged_qty'] += (int) $row->charged_qty;
                $items[$key]['charged_sales'] = round($items[$key]['charged_sales'] + (float) $row->charged_sales, 2);
            }
        }

        foreach ($cashEntries as $entry) {
            $price = round((float) $entry->unit_price, 2);
            $key = $this->itemPriceKey((string) $entry->cl2comb, $price);
            $cashQty = (int) $entry->cash_qty;

            if (! isset($items[$key])) {
                $items[$key] = [
                    'row_key' => $key,
                    'cl2comb' => trim((string) $entry->cl2comb),
                    'chrgcode' => trim((string) ($entry->chrgcode ?? '')),
                    'item_description' => trim((string) $entry->item_description),
                    'supplier_name' => trim((string) ($entry->supplier_name ?? 'CSR')),
                    'unit_price' => $price,
                    'charge_slips' => 0,
                    'charged_qty' => 0,
                    'cash_qty' => $cashQty,
                    'charged_sales' => 0.0,
                ];
            } else {
                $items[$key]['cash_qty'] += $cashQty;
            }
        }

        return collect($items)
            ->map(function (array $item): object {
                $cashSales = round($item['unit_price'] * $item['cash_qty'], 2);
                $item['total_qty_dispensed'] = $item['charged_qty'] + $item['cash_qty'];
                $item['cash_sales'] = $cashSales;
                $item['total_sales'] = round($item['charged_sales'] + $cashSales, 2);

                return (object) $item;
            })
            ->sort(fn (object $a, object $b): int => strnatcasecmp($a->item_description, $b->item_description)
                ?: ($a->unit_price <=> $b->unit_price))
            ->values();
    }

    private function itemPriceKey(string $cl2comb, float $price): string
    {
        return trim($cl2comb).'|'.number_format($price, 2, '.', '');
    }
}
