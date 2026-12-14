<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CsrStockCardService
{
    public const CSSR_STOCKLOC = 'CSSR';

    public const HADJUST_LOCATION = 'CSR';

    public const HADJUST_ITEMTYPE = 'SM';

    /**
     * List suppliers that have Central Supply (CSSR) deliveries in iHOMIS.
     *
     * @return array<string, string>
     */
    public function supplierOptions(?string $chrgcode = null): array
    {
        $chrgcode = $this->normalizeChargeCode($chrgcode);

        try {
            $conn = $this->ihomisConnection();

            return $conn->table('hstkdelivery as d')
                ->leftJoin('hsupplier as s', DB::raw('TRIM(d.wardcode)'), '=', DB::raw('TRIM(s.suppcode)'))
                ->where('d.stockloc', self::CSSR_STOCKLOC)
                ->where('d.delstat', 'A')
                ->whereNotNull('d.wardcode')
                ->whereRaw("TRIM(d.wardcode) <> ''")
                ->when($chrgcode !== null, fn ($q) => $q->where('d.itemcode', $chrgcode))
                ->select([
                    DB::raw('TRIM(d.wardcode) as suppcode'),
                    DB::raw("COALESCE(NULLIF(TRIM(s.suppname), ''), TRIM(d.wardcode)) as suppname"),
                ])
                ->distinct()
                ->orderBy('suppname')
                ->get()
                ->mapWithKeys(fn (object $row): array => [
                    (string) $row->suppcode => (string) $row->suppname,
                ])
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Search Central Supply (CSSR) items in iHOMIS, optionally filtered by supplier and charge type.
     *
     * @return array<string, string>
     */
    public function itemOptions(?string $supplierCode = null, ?string $chrgcode = null, string $search = ''): array
    {
        $supplierCode = trim((string) $supplierCode);
        $chrgcode = $this->normalizeChargeCode($chrgcode);
        $search = trim($search);

        try {
            $conn = $this->ihomisConnection();

            $query = $conn->table('hstkdelivery as d')
                ->join('hclass2 as c2', 'd.cl2comb', '=', 'c2.cl2comb')
                ->leftJoin('hsupplier as s', DB::raw('TRIM(d.wardcode)'), '=', DB::raw('TRIM(s.suppcode)'))
                ->where('d.stockloc', self::CSSR_STOCKLOC)
                ->where('d.delstat', 'A')
                ->when($supplierCode !== '', fn ($q) => $q->whereRaw('TRIM(d.wardcode) = ?', [$supplierCode]))
                ->when($chrgcode !== null, fn ($q) => $q->where('d.itemcode', $chrgcode))
                ->when($search !== '', function ($q) use ($search): void {
                    $like = '%'.strtolower($search).'%';
                    $q->where(function ($sub) use ($like): void {
                        $sub->whereRaw('LOWER(d.cl2comb) LIKE ?', [$like])
                            ->orWhereRaw("LOWER(COALESCE(c2.cl2desc, '')) LIKE ?", [$like])
                            ->orWhereRaw("LOWER(COALESCE(s.suppname, '')) LIKE ?", [$like]);
                    });
                })
                ->groupBy('d.cl2comb', 'c2.cl2desc')
                ->orderBy('c2.cl2desc')
                ->limit(300)
                ->select([
                    'd.cl2comb',
                    DB::raw("COALESCE(NULLIF(TRIM(c2.cl2desc), ''), d.cl2comb) as item_description"),
                    DB::raw('MAX(d.itemcode) as chrgcode'),
                    DB::raw("MAX(COALESCE(NULLIF(TRIM(s.suppname), ''), TRIM(d.wardcode))) as supplier_name"),
                ]);

            return $query->get()
                ->mapWithKeys(fn (object $row): array => [
                    (string) $row->cl2comb => $this->formatItemOptionLabel($row),
                ])
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public function findItemOptionLabel(string $cl2comb): ?string
    {
        try {
            $conn = $this->ihomisConnection();

            $row = $conn->table('hclass2 as c2')
                ->leftJoin('hstkdelivery as d', function ($join): void {
                    $join->on('c2.cl2comb', '=', 'd.cl2comb')
                        ->where('d.stockloc', '=', self::CSSR_STOCKLOC)
                        ->where('d.delstat', '=', 'A');
                })
                ->leftJoin('hsupplier as s', DB::raw('TRIM(d.wardcode)'), '=', DB::raw('TRIM(s.suppcode)'))
                ->leftJoin('hclass1 as c1', 'c2.cl1comb', '=', 'c1.cl1comb')
                ->where('c2.cl2comb', $cl2comb)
                ->groupBy('c2.cl2comb', 'c2.cl2desc', 'c1.cl1desc')
                ->select([
                    'c2.cl2comb',
                    DB::raw("COALESCE(NULLIF(TRIM(c2.cl2desc), ''), c2.cl2comb) as item_description"),
                    DB::raw('MAX(d.itemcode) as chrgcode'),
                    DB::raw("COALESCE(MAX(NULLIF(TRIM(s.suppname), '')), NULLIF(TRIM(c1.cl1desc), ''), 'CSR') as supplier_name"),
                ])
                ->first();

            return $row ? $this->formatItemOptionLabel($row) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Summarize Central Supply (CSSR) stock card totals across all items for a supplier.
     *
     * @return array{
     *     supplier: ?array{suppcode: string, suppname: string},
     *     rows: Collection<int, object>,
     *     totals: array{
     *         items: int,
     *         opening_balance: float,
     *         received_qty: float,
     *         charged_qty: float,
     *         return_qty: float,
     *         cash_adj_out_qty: float,
     *         total_out_qty: float,
     *         ending_balance: float,
     *         current_stock: float
     *     },
     *     error: ?string
     * }
     */
    public function supplierSummary(string $supplierCode, array $filters = []): array
    {
        $supplierCode = trim($supplierCode);
        $chrgcode = $this->normalizeChargeCode($filters['chrgcode'] ?? null);
        [$start, $end] = $this->resolveDateBounds($filters);
        $startStr = $start->format('Y-m-d H:i:s');
        $endStr = $end->format('Y-m-d H:i:s');

        $emptyTotals = [
            'items' => 0,
            'opening_balance' => 0.0,
            'received_qty' => 0.0,
            'charged_qty' => 0.0,
            'return_qty' => 0.0,
            'cash_adj_out_qty' => 0.0,
            'total_out_qty' => 0.0,
            'ending_balance' => 0.0,
            'current_stock' => 0.0,
        ];

        try {
            $conn = $this->ihomisConnection();

            $supplierRow = $conn->table('hsupplier')
                ->whereRaw('TRIM(suppcode) = ?', [$supplierCode])
                ->first(['suppcode', 'suppname']);

            $supplierName = trim((string) ($supplierRow->suppname ?? ''));
            if ($supplierName === '') {
                $supplierName = $supplierCode;
            }

            $catalogRows = $conn->table('hstkdelivery as d')
                ->join('hclass2 as c2', 'd.cl2comb', '=', 'c2.cl2comb')
                ->where('d.stockloc', self::CSSR_STOCKLOC)
                ->where('d.delstat', 'A')
                ->whereRaw('TRIM(d.wardcode) = ?', [$supplierCode])
                ->when($chrgcode !== null, fn ($q) => $q->where('d.itemcode', $chrgcode))
                ->groupBy('d.cl2comb', 'c2.cl2desc')
                ->orderBy('c2.cl2desc')
                ->select([
                    'd.cl2comb',
                    DB::raw("COALESCE(NULLIF(TRIM(c2.cl2desc), ''), d.cl2comb) as item_description"),
                    DB::raw('MAX(d.itemcode) as chrgcode'),
                ])
                ->get();

            if ($catalogRows->isEmpty()) {
                return [
                    'supplier' => ['suppcode' => $supplierCode, 'suppname' => $supplierName],
                    'rows' => collect(),
                    'totals' => $emptyTotals,
                    'error' => null,
                ];
            }

            $itemCodes = $catalogRows->pluck('cl2comb')->all();

            $currentBalances = $conn->table('hclass2h')
                ->where('stockloc', self::CSSR_STOCKLOC)
                ->whereIn('cl2comb', $itemCodes)
                ->get(['cl2comb', 'stockbal', 'cl2retprc'])
                ->groupBy('cl2comb')
                ->map(fn (Collection $group): array => [
                    'stockbal' => (float) $group->sum(fn (object $r): float => (float) ($r->stockbal ?? 0)),
                    'unit_price' => (float) ($group->max('cl2retprc') ?? 0),
                ]);

            $deliveries = $this->aggregateDeliveriesByItem($conn, $itemCodes, $startStr, $endStr);
            $issues = $this->aggregateIssuesByItem($conn, $startStr, $endStr);
            $returns = $this->aggregateReturnsByItem($conn, $startStr, $endStr);
            $adjustments = $this->aggregateAdjustmentsByItem($conn, $itemCodes, $startStr, $endStr);

            $rows = $catalogRows->map(function (object $item) use (
                $currentBalances,
                $deliveries,
                $issues,
                $returns,
                $adjustments,
                $supplierName
            ): object {
                $code = (string) $item->cl2comb;
                $currentStock = $currentBalances->get($code)['stockbal'] ?? 0.0;
                $unitPrice = $currentBalances->get($code)['unit_price'] ?? 0.0;

                $delPeriod = $deliveries['period'][$code] ?? 0.0;
                $delAfterStart = $deliveries['since_start'][$code] ?? 0.0;

                $issPeriod = $issues['period'][$code] ?? 0.0;
                $issAfterStart = $issues['since_start'][$code] ?? 0.0;

                $retPeriod = $returns['period'][$code] ?? 0.0;
                $retAfterStart = $returns['since_start'][$code] ?? 0.0;

                $adjPlusPeriod = $adjustments['plus_period'][$code] ?? 0.0;
                $adjPlusAfterStart = $adjustments['plus_since_start'][$code] ?? 0.0;
                $adjMinusPeriod = $adjustments['minus_period'][$code] ?? 0.0;
                $adjMinusAfterStart = $adjustments['minus_since_start'][$code] ?? 0.0;

                $netSinceStart = ($delAfterStart + $adjPlusAfterStart + $retAfterStart)
                    - ($issAfterStart + $adjMinusAfterStart);

                $openingBalance = $currentStock - $netSinceStart;
                $receivedQty = $delPeriod + $adjPlusPeriod;
                $totalOutQty = $issPeriod + $adjMinusPeriod;
                $endingBalance = $openingBalance + $receivedQty + $retPeriod - $totalOutQty;

                return (object) [
                    'cl2comb' => $code,
                    'item_description' => $item->item_description,
                    'chrgcode' => $item->chrgcode,
                    'supplier_name' => $supplierName,
                    'unit_price' => $unitPrice,
                    'opening_balance' => $openingBalance,
                    'received_qty' => $receivedQty,
                    'charged_qty' => $issPeriod,
                    'return_qty' => $retPeriod,
                    'cash_adj_out_qty' => $adjMinusPeriod,
                    'total_out_qty' => $totalOutQty,
                    'ending_balance' => $endingBalance,
                    'current_stock' => $currentStock,
                ];
            });

            return [
                'supplier' => ['suppcode' => $supplierCode, 'suppname' => $supplierName],
                'rows' => $rows,
                'totals' => [
                    'items' => $rows->count(),
                    'opening_balance' => (float) $rows->sum('opening_balance'),
                    'received_qty' => (float) $rows->sum('received_qty'),
                    'charged_qty' => (float) $rows->sum('charged_qty'),
                    'return_qty' => (float) $rows->sum('return_qty'),
                    'cash_adj_out_qty' => (float) $rows->sum('cash_adj_out_qty'),
                    'total_out_qty' => (float) $rows->sum('total_out_qty'),
                    'ending_balance' => (float) $rows->sum('ending_balance'),
                    'current_stock' => (float) $rows->sum('current_stock'),
                ],
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'supplier' => ['suppcode' => $supplierCode, 'suppname' => $supplierCode],
                'rows' => collect(),
                'totals' => $emptyTotals,
                'error' => 'Unable to connect to iHOMIS read-only database: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Build a chronological Central Supply (CSSR) Stock Card for a single iHOMIS item.
     *
     * @return array{
     *     item: ?object,
     *     opening_balance: float,
     *     ending_balance: float,
     *     movements: Collection<int, object>,
     *     totals: array{
     *         deliveries_qty: float,
     *         manual_in_qty: float,
     *         returns_qty: float,
     *         total_in_qty: float,
     *         charged_out_qty: float,
     *         cash_out_qty: float,
     *         other_adj_out_qty: float,
     *         total_out_qty: float,
     *         charge_slips: int
     *     },
     *     warning: ?string,
     *     error: ?string
     * }
     */
    public function itemStockCard(string $cl2comb, array $filters = []): array
    {
        [$start, $end] = $this->resolveDateBounds($filters);
        $startStr = $start->format('Y-m-d H:i:s');
        $endStr = $end->format('Y-m-d H:i:s');

        $emptyTotals = [
            'deliveries_qty' => 0.0,
            'manual_in_qty' => 0.0,
            'returns_qty' => 0.0,
            'total_in_qty' => 0.0,
            'charged_out_qty' => 0.0,
            'cash_out_qty' => 0.0,
            'other_adj_out_qty' => 0.0,
            'total_out_qty' => 0.0,
            'charge_slips' => 0,
        ];

        try {
            $conn = $this->ihomisConnection();

            $itemRow = $conn->table('hclass2 as c2')
                ->leftJoin('hclass1 as c1', 'c2.cl1comb', '=', 'c1.cl1comb')
                ->where('c2.cl2comb', $cl2comb)
                ->select([
                    'c2.cl2comb',
                    DB::raw("COALESCE(NULLIF(TRIM(c2.cl2desc), ''), c2.cl2comb) as item_description"),
                    'c2.uomcode',
                    'c2.cl2retprc',
                    'c1.cl1desc',
                ])
                ->first();

            if (! $itemRow) {
                return [
                    'item' => null,
                    'opening_balance' => 0.0,
                    'ending_balance' => 0.0,
                    'movements' => collect(),
                    'totals' => $emptyTotals,
                    'warning' => null,
                    'error' => 'Selected iHOMIS item was not found.',
                ];
            }

            $deliveryMeta = $conn->table('hstkdelivery as d')
                ->leftJoin('hsupplier as s', DB::raw('TRIM(d.wardcode)'), '=', DB::raw('TRIM(s.suppcode)'))
                ->where('d.cl2comb', $cl2comb)
                ->where('d.stockloc', self::CSSR_STOCKLOC)
                ->where('d.delstat', 'A')
                ->orderByDesc('d.deldteas')
                ->select([
                    DB::raw('TRIM(d.wardcode) as suppcode'),
                    DB::raw("COALESCE(NULLIF(TRIM(s.suppname), ''), NULLIF(TRIM(d.wardcode), ''), '') as supplier_name"),
                    'd.itemcode as chrgcode',
                    'd.uprice',
                ])
                ->first();

            $batchRows = $conn->table('hclass2h')
                ->where('cl2comb', $cl2comb)
                ->where('stockloc', self::CSSR_STOCKLOC)
                ->get(['stockbal', 'cl2retprc', 'costprc', 'hclass2sub', 'cl2dteas']);

            $currentStock = (float) $batchRows->sum(fn (object $r): float => (float) ($r->stockbal ?? 0));
            $earliestCssr = $batchRows->pluck('cl2dteas')->filter()->min();

            $item = (object) [
                'cl2comb' => (string) $itemRow->cl2comb,
                'item_description' => (string) $itemRow->item_description,
                'uom' => trim((string) ($itemRow->uomcode ?? '')),
                'supplier_code' => $deliveryMeta->suppcode ?? null,
                'supplier_name' => ($deliveryMeta?->supplier_name ?: trim((string) ($itemRow->cl1desc ?? ''))) ?: 'CSR',
                'chrgcode' => $deliveryMeta->chrgcode ?? ($batchRows->pluck('hclass2sub')->filter()->first() ?? null),
                'unit_price' => (float) ($batchRows->max('cl2retprc') ?? $itemRow->cl2retprc ?? 0),
                'unit_cost' => (float) ($batchRows->max('costprc') ?? $deliveryMeta->uprice ?? 0),
                'current_stock' => $currentStock,
                'earliest_cssr_at' => $earliestCssr ? Carbon::parse((string) $earliestCssr) : null,
            ];

            $delSinceStart = (float) $conn->table('hstkdelivery')
                ->where('cl2comb', $cl2comb)
                ->where('stockloc', self::CSSR_STOCKLOC)
                ->where('delstat', 'A')
                ->where('deldteas', '>=', $startStr)
                ->sum('delqty');

            $issSinceStart = (float) $conn->table('hrqdissue')
                ->where('cl2comb', $cl2comb)
                ->where('locacode', self::CSSR_STOCKLOC)
                ->where('status', 'A')
                ->where('issuedte', '>=', $startStr)
                ->sum('qty');

            $retSinceStart = (float) $conn->table('hrqdreturn')
                ->where('cl2comb', $cl2comb)
                ->where('locacode', self::CSSR_STOCKLOC)
                ->where('status', 'A')
                ->where('returndate', '>=', $startStr)
                ->sum('qty');

            $adjSinceStart = $conn->table('hadjust')
                ->where('itemcode', $cl2comb)
                ->where('locacode', self::HADJUST_LOCATION)
                ->where('itemtype', self::HADJUST_ITEMTYPE)
                ->where('trandate', '>=', $startStr)
                ->where(fn ($q) => $q->whereNull('adjcancel')->orWhere('adjcancel', '')->orWhere('adjcancel', 'N'))
                ->groupBy('plusminus')
                ->selectRaw('plusminus, SUM(COALESCE(qty, 0)) as total_qty')
                ->pluck('total_qty', 'plusminus');

            $adjPlusSinceStart = (float) ($adjSinceStart['+'] ?? 0);
            $adjMinusSinceStart = (float) ($adjSinceStart['-'] ?? 0);

            $openingBalance = $currentStock - (($delSinceStart + $adjPlusSinceStart + $retSinceStart) - ($issSinceStart + $adjMinusSinceStart));

            $movements = collect();

            $deliveryRows = $conn->table('hstkdelivery as d')
                ->leftJoin('hsupplier as s', DB::raw('TRIM(d.wardcode)'), '=', DB::raw('TRIM(s.suppcode)'))
                ->where('d.cl2comb', $cl2comb)
                ->where('d.stockloc', self::CSSR_STOCKLOC)
                ->where('d.delstat', 'A')
                ->where('d.deldteas', '>=', $startStr)
                ->where('d.deldteas', '<', $endStr)
                ->select([
                    'd.deldteas',
                    'd.delqty',
                    'd.sinvoice',
                    'd.risno',
                    'd.pono',
                    'd.delno',
                    'd.lotno',
                    'd.expiredte',
                    'd.uprice',
                    'd.wardcode',
                    DB::raw("COALESCE(NULLIF(TRIM(s.suppname), ''), NULLIF(TRIM(d.wardcode), ''), 'Supplier') as supplier_name"),
                ])
                ->get();

            foreach ($deliveryRows as $d) {
                $qty = (float) ($d->delqty ?? 0);
                $refs = collect([$d->sinvoice, $d->risno, $d->pono])
                    ->map(fn ($v): string => trim((string) $v))
                    ->filter()
                    ->unique()
                    ->implode(' / ');
                $lotPart = trim((string) ($d->lotno ?? ''));
                $expPart = ! empty($d->expiredte) ? Carbon::parse((string) $d->expiredte)->format('Y-m-d') : '';
                $remarks = collect([
                    $lotPart !== '' ? "Lot: {$lotPart}" : '',
                    $expPart !== '' ? "Exp: {$expPart}" : '',
                ])->filter()->implode(' | ');

                $movements->push((object) [
                    'movement_at' => (string) $d->deldteas,
                    'sort_order' => 1,
                    'reference_no' => $refs !== '' ? $refs : trim((string) ($d->delno ?? 'DELIVERY')),
                    'movement_type' => 'Delivery',
                    'category' => 'delivery',
                    'party_name' => (string) $d->supplier_name,
                    'patient_code' => null,
                    'lot_no' => $lotPart !== '' ? $lotPart : null,
                    'unit_price' => (float) ($d->uprice ?? 0),
                    'quantity_in' => $qty,
                    'quantity_out' => 0.0,
                    'remarks' => $remarks,
                ]);
            }

            $issueRows = $conn->table('hrqdissue as i')
                ->leftJoin('hperson as p', 'i.hpercode', '=', 'p.hpercode')
                ->where('i.cl2comb', $cl2comb)
                ->where('i.locacode', self::CSSR_STOCKLOC)
                ->where('i.status', 'A')
                ->where('i.issuedte', '>=', $startStr)
                ->where('i.issuedte', '<', $endStr)
                ->select([
                    'i.issuedte',
                    'i.pcchrgcod',
                    'i.hpercode',
                    'i.qty',
                    'i.pchrgup',
                    'i.chrgcode',
                    'p.patlast',
                    'p.patfirst',
                    'p.patmiddle',
                    'p.patsuffix',
                ])
                ->get();

            foreach ($issueRows as $iss) {
                $qty = (float) ($iss->qty ?? 0);
                $patientName = $this->formatPatientName($iss);
                $hpercode = trim((string) ($iss->hpercode ?? ''));

                $movements->push((object) [
                    'movement_at' => (string) $iss->issuedte,
                    'sort_order' => 4,
                    'reference_no' => trim((string) ($iss->pcchrgcod ?? '')) ?: 'CHARGE SLIP',
                    'movement_type' => 'Charged Dispense',
                    'category' => 'charged',
                    'party_name' => $patientName !== '' ? $patientName : ($hpercode !== '' ? "Patient #{$hpercode}" : 'Patient'),
                    'patient_code' => $hpercode !== '' ? $hpercode : null,
                    'lot_no' => null,
                    'unit_price' => (float) ($iss->pchrgup ?? 0),
                    'quantity_in' => 0.0,
                    'quantity_out' => $qty,
                    'remarks' => trim((string) ($iss->chrgcode ?? '')),
                ]);
            }

            $returnRows = $conn->table('hrqdreturn as r')
                ->leftJoin('hperson as p', 'r.hpercode', '=', 'p.hpercode')
                ->where('r.cl2comb', $cl2comb)
                ->where('r.locacode', self::CSSR_STOCKLOC)
                ->where('r.status', 'A')
                ->where('r.returndate', '>=', $startStr)
                ->where('r.returndate', '<', $endStr)
                ->select([
                    'r.returndate',
                    'r.pcchrgcod',
                    'r.hpercode',
                    'r.qty',
                    'r.pchrgup',
                    'r.chrgcode',
                    'r.remarks',
                    'p.patlast',
                    'p.patfirst',
                    'p.patmiddle',
                    'p.patsuffix',
                ])
                ->get();

            foreach ($returnRows as $ret) {
                $qty = (float) ($ret->qty ?? 0);
                $patientName = $this->formatPatientName($ret);
                $hpercode = trim((string) ($ret->hpercode ?? ''));

                $movements->push((object) [
                    'movement_at' => (string) $ret->returndate,
                    'sort_order' => 2,
                    'reference_no' => trim((string) ($ret->pcchrgcod ?? '')) ?: 'RETURN',
                    'movement_type' => 'Patient Return',
                    'category' => 'return',
                    'party_name' => $patientName !== '' ? $patientName : ($hpercode !== '' ? "Patient #{$hpercode}" : 'Patient Return'),
                    'patient_code' => $hpercode !== '' ? $hpercode : null,
                    'lot_no' => null,
                    'unit_price' => (float) ($ret->pchrgup ?? 0),
                    'quantity_in' => $qty,
                    'quantity_out' => 0.0,
                    'remarks' => trim((string) ($ret->remarks ?? $ret->chrgcode ?? '')),
                ]);
            }

            $adjustRows = $conn->table('hadjust')
                ->where('itemcode', $cl2comb)
                ->where('locacode', self::HADJUST_LOCATION)
                ->where('itemtype', self::HADJUST_ITEMTYPE)
                ->where('trandate', '>=', $startStr)
                ->where('trandate', '<', $endStr)
                ->where(fn ($q) => $q->whereNull('adjcancel')->orWhere('adjcancel', '')->orWhere('adjcancel', 'N'))
                ->select([
                    'refno',
                    'trandate',
                    'qty',
                    'plusminus',
                    'adjremarks',
                    'lotno',
                    'accounts',
                ])
                ->get();

            foreach ($adjustRows as $adj) {
                $qty = (float) ($adj->qty ?? 0);
                $isIn = trim((string) ($adj->plusminus ?? '')) === '+';
                $remarks = trim((string) ($adj->adjremarks ?? ''));
                $isCash = ! $isIn && str_contains(strtolower($remarks), 'cash');
                $lotPart = trim((string) ($adj->lotno ?? ''));

                $type = $isIn
                    ? 'Adjustment (+)'
                    : ($isCash ? 'Cash Sale' : 'Adjustment (-)');

                $category = $isIn
                    ? 'manual_in'
                    : ($isCash ? 'cash' : 'adj_out');

                $movements->push((object) [
                    'movement_at' => (string) $adj->trandate,
                    'sort_order' => $isIn ? 3 : 5,
                    'reference_no' => trim((string) ($adj->refno ?? '')) ?: 'ADJ',
                    'movement_type' => $type,
                    'category' => $category,
                    'party_name' => $remarks !== '' ? $remarks : ($isCash ? 'Cash Sale' : 'CSR Stock Adjustment'),
                    'patient_code' => null,
                    'lot_no' => $lotPart !== '' ? $lotPart : null,
                    'unit_price' => 0.0,
                    'quantity_in' => $isIn ? $qty : 0.0,
                    'quantity_out' => $isIn ? 0.0 : $qty,
                    'remarks' => $lotPart !== '' ? "Lot: {$lotPart}" : '',
                ]);
            }

            $sorted = $movements
                ->sort(function (object $a, object $b): int {
                    $cmp = strcmp($a->movement_at, $b->movement_at);
                    if ($cmp !== 0) {
                        return $cmp;
                    }

                    $sortCmp = $a->sort_order <=> $b->sort_order;
                    if ($sortCmp !== 0) {
                        return $sortCmp;
                    }

                    return strcmp($a->reference_no, $b->reference_no);
                })
                ->values();

            $running = $openingBalance;
            $sorted->transform(function (object $row) use (&$running): object {
                $running += $row->quantity_in - $row->quantity_out;
                $row->balance_after = $running;

                return $row;
            });

            $deliveriesQty = (float) $sorted->where('category', 'delivery')->sum('quantity_in');
            $manualInQty = (float) $sorted->where('category', 'manual_in')->sum('quantity_in');
            $returnsQty = (float) $sorted->where('category', 'return')->sum('quantity_in');
            $chargedOutQty = (float) $sorted->where('category', 'charged')->sum('quantity_out');
            $cashOutQty = (float) $sorted->where('category', 'cash')->sum('quantity_out');
            $otherAdjOutQty = (float) $sorted->where('category', 'adj_out')->sum('quantity_out');
            $distinctSlips = $sorted->where('category', 'charged')
                ->pluck('reference_no')
                ->filter()
                ->unique()
                ->count();

            $warning = null;
            if ($item->earliest_cssr_at && $start->lt($item->earliest_cssr_at->copy()->startOfDay())) {
                $warning = 'Selected start date is earlier than the CSSR batch start date ('.$item->earliest_cssr_at->format('M d, Y').'). Pre-CSSR CENSR movements are not included in CSSR running stock.';
            }

            return [
                'item' => $item,
                'opening_balance' => $openingBalance,
                'ending_balance' => $running,
                'movements' => $sorted,
                'totals' => [
                    'deliveries_qty' => $deliveriesQty,
                    'manual_in_qty' => $manualInQty,
                    'returns_qty' => $returnsQty,
                    'total_in_qty' => $deliveriesQty + $manualInQty + $returnsQty,
                    'charged_out_qty' => $chargedOutQty,
                    'cash_out_qty' => $cashOutQty,
                    'other_adj_out_qty' => $otherAdjOutQty,
                    'total_out_qty' => $chargedOutQty + $cashOutQty + $otherAdjOutQty,
                    'charge_slips' => $distinctSlips,
                ],
                'warning' => $warning,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'item' => null,
                'opening_balance' => 0.0,
                'ending_balance' => 0.0,
                'movements' => collect(),
                'totals' => $emptyTotals,
                'warning' => null,
                'error' => 'Unable to connect to iHOMIS read-only database: '.$e->getMessage(),
            ];
        }
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function resolveDateBounds(array $filters = []): array
    {
        $fromRaw = ! empty($filters['date_from'])
            ? (string) $filters['date_from']
            : now()->startOfMonth()->toDateString();
        $toRaw = ! empty($filters['date_to'])
            ? (string) $filters['date_to']
            : now()->endOfMonth()->toDateString();

        $start = Carbon::parse($fromRaw)->startOfDay();
        $endInclusive = Carbon::parse($toRaw)->startOfDay();
        $end = $endInclusive->lt($start)
            ? $start->copy()->addDay()
            : $endInclusive->copy()->addDay();

        return [$start, $end];
    }

    /**
     * @param  array<int, string>  $itemCodes
     * @return array{period: array<string, float>, since_start: array<string, float>}
     */
    private function aggregateDeliveriesByItem(ConnectionInterface $conn, array $itemCodes, string $startStr, string $endStr): array
    {
        $rows = $conn->table('hstkdelivery')
            ->where('stockloc', self::CSSR_STOCKLOC)
            ->where('delstat', 'A')
            ->where('deldteas', '>=', $startStr)
            ->whereIn('cl2comb', $itemCodes)
            ->get(['cl2comb', 'deldteas', 'delqty']);

        $period = [];
        $sinceStart = [];

        foreach ($rows as $row) {
            $code = (string) $row->cl2comb;
            $qty = (float) ($row->delqty ?? 0);
            $sinceStart[$code] = ($sinceStart[$code] ?? 0.0) + $qty;
            if ((string) $row->deldteas < $endStr) {
                $period[$code] = ($period[$code] ?? 0.0) + $qty;
            }
        }

        return ['period' => $period, 'since_start' => $sinceStart];
    }

    /**
     * @return array{period: array<string, float>, since_start: array<string, float>}
     */
    private function aggregateIssuesByItem(ConnectionInterface $conn, string $startStr, string $endStr): array
    {
        $period = $conn->table('hrqdissue')
            ->where('locacode', self::CSSR_STOCKLOC)
            ->where('status', 'A')
            ->where('issuedte', '>=', $startStr)
            ->where('issuedte', '<', $endStr)
            ->groupBy('cl2comb')
            ->selectRaw('cl2comb, SUM(COALESCE(qty, 0)) as total_qty')
            ->pluck('total_qty', 'cl2comb')
            ->map(fn ($v): float => (float) $v)
            ->all();

        $sinceStart = $conn->table('hrqdissue')
            ->where('locacode', self::CSSR_STOCKLOC)
            ->where('status', 'A')
            ->where('issuedte', '>=', $startStr)
            ->groupBy('cl2comb')
            ->selectRaw('cl2comb, SUM(COALESCE(qty, 0)) as total_qty')
            ->pluck('total_qty', 'cl2comb')
            ->map(fn ($v): float => (float) $v)
            ->all();

        return ['period' => $period, 'since_start' => $sinceStart];
    }

    /**
     * @return array{period: array<string, float>, since_start: array<string, float>}
     */
    private function aggregateReturnsByItem(ConnectionInterface $conn, string $startStr, string $endStr): array
    {
        $period = $conn->table('hrqdreturn')
            ->where('locacode', self::CSSR_STOCKLOC)
            ->where('status', 'A')
            ->where('returndate', '>=', $startStr)
            ->where('returndate', '<', $endStr)
            ->groupBy('cl2comb')
            ->selectRaw('cl2comb, SUM(COALESCE(qty, 0)) as total_qty')
            ->pluck('total_qty', 'cl2comb')
            ->map(fn ($v): float => (float) $v)
            ->all();

        $sinceStart = $conn->table('hrqdreturn')
            ->where('locacode', self::CSSR_STOCKLOC)
            ->where('status', 'A')
            ->where('returndate', '>=', $startStr)
            ->groupBy('cl2comb')
            ->selectRaw('cl2comb, SUM(COALESCE(qty, 0)) as total_qty')
            ->pluck('total_qty', 'cl2comb')
            ->map(fn ($v): float => (float) $v)
            ->all();

        return ['period' => $period, 'since_start' => $sinceStart];
    }

    /**
     * @param  array<int, string>  $itemCodes
     * @return array{
     *     plus_period: array<string, float>,
     *     plus_since_start: array<string, float>,
     *     minus_period: array<string, float>,
     *     minus_since_start: array<string, float>
     * }
     */
    private function aggregateAdjustmentsByItem(ConnectionInterface $conn, array $itemCodes, string $startStr, string $endStr): array
    {
        $rows = $conn->table('hadjust')
            ->where('locacode', self::HADJUST_LOCATION)
            ->where('itemtype', self::HADJUST_ITEMTYPE)
            ->where('trandate', '>=', $startStr)
            ->whereIn('itemcode', $itemCodes)
            ->where(fn ($q) => $q->whereNull('adjcancel')->orWhere('adjcancel', '')->orWhere('adjcancel', 'N'))
            ->get(['itemcode', 'trandate', 'qty', 'plusminus']);

        $plusPeriod = [];
        $plusSinceStart = [];
        $minusPeriod = [];
        $minusSinceStart = [];

        foreach ($rows as $row) {
            $code = (string) $row->itemcode;
            $qty = (float) ($row->qty ?? 0);
            $isPlus = trim((string) ($row->plusminus ?? '')) === '+';
            $inPeriod = (string) $row->trandate < $endStr;

            if ($isPlus) {
                $plusSinceStart[$code] = ($plusSinceStart[$code] ?? 0.0) + $qty;
                if ($inPeriod) {
                    $plusPeriod[$code] = ($plusPeriod[$code] ?? 0.0) + $qty;
                }
            } else {
                $minusSinceStart[$code] = ($minusSinceStart[$code] ?? 0.0) + $qty;
                if ($inPeriod) {
                    $minusPeriod[$code] = ($minusPeriod[$code] ?? 0.0) + $qty;
                }
            }
        }

        return [
            'plus_period' => $plusPeriod,
            'plus_since_start' => $plusSinceStart,
            'minus_period' => $minusPeriod,
            'minus_since_start' => $minusSinceStart,
        ];
    }

    private function ihomisConnection(): ConnectionInterface
    {
        $connection = DB::connection('ihomis');

        if (in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            $connection->statement('SET SESSION TRANSACTION READ ONLY');
        }

        return $connection;
    }

    private function normalizeChargeCode(?string $chrgcode): ?string
    {
        $code = trim((string) $chrgcode);

        return in_array($code, CsrSalesService::CSR_CHARGE_CODES, true) ? $code : null;
    }

    private function formatItemOptionLabel(object $row): string
    {
        $desc = trim((string) ($row->item_description ?? $row->cl2comb));
        $supplier = trim((string) ($row->supplier_name ?? 'CSR'));
        $chrg = trim((string) ($row->chrgcode ?? ''));
        $suffix = $chrg !== '' ? "{$supplier} · {$chrg}" : $supplier;

        return "{$desc} ({$suffix}) [{$row->cl2comb}]";
    }

    private function formatPatientName(object $row): string
    {
        $last = trim((string) ($row->patlast ?? ''));
        $first = trim((string) ($row->patfirst ?? ''));
        $middle = trim((string) ($row->patmiddle ?? ''));
        $suffix = trim((string) ($row->patsuffix ?? ''));

        if ($last === '' && $first === '') {
            return '';
        }

        $given = trim("{$first} {$middle} {$suffix}");

        return $last !== '' && $given !== ''
            ? "{$last}, {$given}"
            : ($last !== '' ? $last : $given);
    }
}
