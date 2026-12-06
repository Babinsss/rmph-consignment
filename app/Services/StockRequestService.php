<?php

namespace App\Services;

use App\Enums\RecipientType;
use App\Enums\StockRequestStatus;
use App\Models\Item;
use App\Models\StockRequest;
use App\Models\StockRequestItem;
use App\Models\User;
use App\Models\Ward;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockRequestService
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function createRequest(array $header, array $lines, User $user): StockRequest
    {
        return DB::transaction(function () use ($header, $lines, $user): StockRequest {
            $wardId = $user->isWard() ? $user->ward_id : ($header['ward_id'] ?? null);
            if (! $wardId) {
                throw ValidationException::withMessages([
                    'ward_id' => 'Ward / Cost Center is required.',
                ]);
            }

            $ward = Ward::query()->findOrFail($wardId);
            if (! $ward->is_active) {
                throw ValidationException::withMessages([
                    'ward_id' => 'Selected ward is inactive.',
                ]);
            }

            if (empty($lines)) {
                throw ValidationException::withMessages([
                    'lines' => 'Add at least one item to request.',
                ]);
            }

            $request = StockRequest::create([
                'reference_no' => ! empty($header['reference_no'])
                    ? $header['reference_no']
                    : $this->generateReference(),
                'ward_id' => $ward->id,
                'requested_by' => $user->id,
                'request_date' => $header['request_date'] ?? now()->toDateString(),
                'status' => StockRequestStatus::Pending,
                'notes' => $header['notes'] ?? null,
            ]);

            foreach ($lines as $line) {
                $qty = (int) ($line['quantity_requested'] ?? 0);
                if ($qty <= 0) {
                    throw ValidationException::withMessages([
                        'lines' => 'Requested quantity must be greater than zero.',
                    ]);
                }

                $item = Item::query()->findOrFail($line['item_id']);
                if (! $item->is_active) {
                    throw ValidationException::withMessages([
                        'lines' => "{$item->description} is inactive.",
                    ]);
                }

                StockRequestItem::create([
                    'stock_request_id' => $request->id,
                    'item_id' => $item->id,
                    'quantity_requested' => $qty,
                    'quantity_issued' => 0,
                    'notes' => $line['notes'] ?? null,
                ]);
            }

            return $request->fresh(['ward', 'requester', 'items.item']);
        });
    }

    /**
     * @param  array<int, int>  $approvedQuantities  Map of stock_request_item_id => approved qty
     */
    public function fulfillRequest(
        int $requestId,
        array $approvedQuantities,
        User $processor,
        ?string $issuanceDate = null,
        ?string $notes = null,
    ): StockRequest {
        return DB::transaction(function () use ($requestId, $approvedQuantities, $processor, $issuanceDate, $notes): StockRequest {
            $request = StockRequest::query()
                ->with(['items.item', 'ward'])
                ->lockForUpdate()
                ->findOrFail($requestId);

            if (! $request->isPending()) {
                throw ValidationException::withMessages([
                    'status' => 'Only pending requests can be fulfilled.',
                ]);
            }

            $issuanceLines = [];
            $allFullyIssued = true;

            foreach ($request->items as $line) {
                $qtyApproved = (int) ($approvedQuantities[$line->id] ?? $line->quantity_requested);
                if ($qtyApproved < 0 || $qtyApproved > $line->quantity_requested) {
                    throw ValidationException::withMessages([
                        'lines' => "Approved quantity for {$line->item->description} must be between 0 and {$line->quantity_requested}.",
                    ]);
                }

                if ($qtyApproved < $line->quantity_requested) {
                    $allFullyIssued = false;
                }

                if ($qtyApproved > 0) {
                    $issuanceLines[] = [
                        'item_id' => $line->item_id,
                        'quantity' => $qtyApproved,
                    ];
                }
            }

            if (empty($issuanceLines)) {
                throw ValidationException::withMessages([
                    'lines' => 'Approve at least 1 unit or reject the request instead.',
                ]);
            }

            $issuance = $this->inventory->recordIssuance(
                [
                    'reference_no' => null,
                    'issuance_date' => $issuanceDate ?? now()->toDateString(),
                    'recipient_type' => RecipientType::Ward->value,
                    'ward_id' => $request->ward_id,
                    'notes' => $notes ?: "Request {$request->reference_no}",
                ],
                $issuanceLines,
                $processor->id
            );

            foreach ($request->items as $line) {
                $qtyApproved = (int) ($approvedQuantities[$line->id] ?? $line->quantity_requested);
                $line->update(['quantity_issued' => $qtyApproved]);
            }

            $request->update([
                'status' => $allFullyIssued
                    ? StockRequestStatus::Fulfilled
                    : StockRequestStatus::PartiallyFulfilled,
                'issuance_id' => $issuance->id,
                'processed_by' => $processor->id,
                'processed_at' => now(),
            ]);

            return $request->fresh(['ward', 'requester', 'processor', 'issuance', 'items.item']);
        });
    }

    public function rejectRequest(int $requestId, string $reason, User $processor): StockRequest
    {
        return DB::transaction(function () use ($requestId, $reason, $processor): StockRequest {
            $request = StockRequest::query()->lockForUpdate()->findOrFail($requestId);

            if (! $request->isPending()) {
                throw ValidationException::withMessages([
                    'status' => 'Only pending requests can be rejected.',
                ]);
            }

            if (trim($reason) === '') {
                throw ValidationException::withMessages([
                    'rejection_reason' => 'Rejection reason is required.',
                ]);
            }

            $request->update([
                'status' => StockRequestStatus::Rejected,
                'rejection_reason' => trim($reason),
                'processed_by' => $processor->id,
                'processed_at' => now(),
            ]);

            return $request->fresh(['ward', 'requester', 'processor', 'items.item']);
        });
    }

    public function cancelRequest(int $requestId, User $user): StockRequest
    {
        return DB::transaction(function () use ($requestId, $user): StockRequest {
            $request = StockRequest::query()->lockForUpdate()->findOrFail($requestId);

            if (! $request->isPending()) {
                throw ValidationException::withMessages([
                    'status' => 'Only pending requests can be cancelled.',
                ]);
            }

            if ($user->isWard() && $request->ward_id !== $user->ward_id) {
                throw ValidationException::withMessages([
                    'ward_id' => 'You can only cancel your own ward requests.',
                ]);
            }

            $request->update([
                'status' => StockRequestStatus::Cancelled,
                'processed_by' => $user->id,
                'processed_at' => now(),
            ]);

            return $request->fresh(['ward', 'requester', 'processor', 'items.item']);
        });
    }

    /**
     * @return array{start: Carbon, end: Carbon}
     */
    public function resolvePeriodBounds(string $period, array $filters = []): array
    {
        if ($period === 'day') {
            $date = Carbon::parse($filters['date'] ?? now()->toDateString());

            return ['start' => $date->copy()->startOfDay(), 'end' => $date->copy()->endOfDay()];
        }

        if ($period === 'month') {
            $year = (int) ($filters['year'] ?? now()->year);
            $month = (int) ($filters['month'] ?? now()->month);
            $anchor = Carbon::createFromDate($year, $month, 1);

            return ['start' => $anchor->copy()->startOfMonth(), 'end' => $anchor->copy()->endOfMonth()];
        }

        $year = (int) ($filters['year'] ?? now()->year);
        $anchor = Carbon::createFromDate($year, 1, 1);

        return ['start' => $anchor->copy()->startOfYear(), 'end' => $anchor->copy()->endOfYear()];
    }

    /**
     * @return array{rows: Collection, totals: array{requests: int, requested_qty: int, issued_qty: int, pending_qty: int}}
     */
    public function wardPeriodSummary(?int $wardId, string $period, array $filters = []): array
    {
        $bounds = $this->resolvePeriodBounds($period, $filters);

        $baseQuery = StockRequestItem::query()
            ->join('stock_requests', 'stock_requests.id', '=', 'stock_request_items.stock_request_id')
            ->join('items', 'items.id', '=', 'stock_request_items.item_id')
            ->whereDate('stock_requests.request_date', '>=', $bounds['start']->toDateString())
            ->whereDate('stock_requests.request_date', '<=', $bounds['end']->toDateString())
            ->where('stock_requests.status', '!=', StockRequestStatus::Cancelled->value);

        if ($wardId !== null) {
            $baseQuery->where('stock_requests.ward_id', $wardId);
        }

        if (! empty($filters['category'])) {
            $baseQuery->where('items.category', $filters['category']);
        }

        if (! empty($filters['status'])) {
            $baseQuery->where('stock_requests.status', $filters['status']);
        }

        if (! empty($filters['search'])) {
            $term = '%'.trim((string) $filters['search']).'%';
            $baseQuery->where(function ($q) use ($term): void {
                $q->where('items.description', 'like', $term)
                    ->orWhere('items.stock_no', 'like', $term);
            });
        }

        $rows = (clone $baseQuery)
            ->select([
                'items.id as item_id',
                'items.stock_no',
                'items.description',
                'items.category',
                'items.unit',
            ])
            ->selectRaw('COUNT(DISTINCT stock_requests.id) as request_count')
            ->selectRaw('SUM(stock_request_items.quantity_requested) as requested_qty')
            ->selectRaw('SUM(stock_request_items.quantity_issued) as issued_qty')
            ->selectRaw("SUM(CASE WHEN stock_requests.status = 'pending' THEN stock_request_items.quantity_requested ELSE 0 END) as pending_qty")
            ->groupBy('items.id', 'items.stock_no', 'items.description', 'items.category', 'items.unit')
            ->orderByDesc('requested_qty')
            ->orderBy('items.description')
            ->get();

        $totalRequests = (int) (clone $baseQuery)->distinct()->count('stock_requests.id');

        return [
            'rows' => $rows,
            'totals' => [
                'requests' => $totalRequests,
                'requested_qty' => (int) $rows->sum('requested_qty'),
                'issued_qty' => (int) $rows->sum('issued_qty'),
                'pending_qty' => (int) $rows->sum('pending_qty'),
            ],
        ];
    }

    private function generateReference(): string
    {
        $datePart = now()->format('Ymd');
        $base = "REQ-{$datePart}-";
        $count = StockRequest::query()->where('reference_no', 'like', "{$base}%")->count() + 1;

        return $base.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
    }
}
