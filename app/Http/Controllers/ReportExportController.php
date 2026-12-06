<?php

namespace App\Http\Controllers;

use App\Services\ReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ReportExportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function export(Request $request): Response
    {
        abort_unless($request->user()?->is_active && ! $request->user()?->isWard(), 403);

        $validated = $request->validate([
            'type' => ['required', 'in:stock_on_hand,deliveries,utilization,near_expiry,stock_card'],
            'format' => ['required', 'in:pdf,csv'],
            'item_id' => ['nullable', 'integer', 'exists:items,id'],
            'category' => ['nullable', 'in:medical_supply,drug_medicine'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'ward_id' => ['nullable', 'integer', 'exists:wards,id'],
            'recipient_type' => ['nullable', 'in:ward,patient'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'days' => ['nullable', 'integer', 'min:1', 'max:730'],
            'low_stock_only' => ['nullable', 'boolean'],
        ]);

        $type = $validated['type'];
        $format = $validated['format'];
        $filters = $validated;
        $generatedAt = now()->format('M d, Y h:i A');
        $preparedBy = $request->user()->name;
        $filterSummary = $this->reports->describeFilters($filters);

        if ($type === 'stock_card') {
            abort_if(empty($validated['item_id']), 422, 'Item is required for Stock Card report.');
            $card = $this->reports->stockCard((int) $validated['item_id'], $filters);

            if ($format === 'csv') {
                return $this->streamCsv(
                    'stock-card-'.$card['item']->id.'-'.now()->format('Ymd-His').'.csv',
                    ['Date', 'Reference No.', 'Type', 'From / To', 'Batch #', 'Qty In', 'Qty Out', 'Unit Cost', 'Total Cost', 'Balance After', 'Remarks'],
                    $card['movements']->map(fn ($m) => [
                        $m->movement_date?->format('Y-m-d'),
                        $m->reference_no,
                        $m->movement_type->getLabel(),
                        $m->party_name,
                        $m->stockBatch?->batch_number ?? '',
                        $m->quantity_in,
                        $m->quantity_out,
                        number_format((float) $m->unit_cost, 2, '.', ''),
                        number_format((float) $m->total_cost, 2, '.', ''),
                        $m->balance_after,
                        $m->remarks,
                    ])
                );
            }

            return Pdf::loadView('reports.stock_card', [
                'title' => 'General Form No. 18 - Stock Card',
                'item' => $card['item'],
                'movements' => $card['movements'],
                'generatedAt' => $generatedAt,
                'preparedBy' => $preparedBy,
                'filterSummary' => $filterSummary,
            ])->setPaper('a4', 'landscape')->download('rmph-stock-card-'.$card['item']->id.'.pdf');
        }

        if ($type === 'stock_on_hand') {
            $rows = $this->reports->stockOnHand($filters);

            if ($format === 'csv') {
                return $this->streamCsv(
                    'rmph-stock-on-hand-'.now()->format('Ymd-His').'.csv',
                    ['Stock No.', 'Description', 'Category', 'Unit', 'Stock on Hand', 'Reorder Point', 'Status', 'Stock Value (PHP)'],
                    $rows->map(fn ($item) => [
                        $item->stock_no,
                        $item->description,
                        $item->category->getLabel(),
                        $item->unit,
                        $item->current_stock,
                        $item->reorder_point,
                        $item->current_stock === 0 ? 'Out of Stock' : ($item->isLowStock() ? 'Low Stock' : 'In Stock'),
                        number_format($item->stock_value, 2, '.', ''),
                    ])
                );
            }

            return Pdf::loadView('reports.stock_on_hand', [
                'title' => 'Stock on Hand Report',
                'items' => $rows,
                'generatedAt' => $generatedAt,
                'preparedBy' => $preparedBy,
                'filterSummary' => $filterSummary,
            ])->setPaper('a4', 'landscape')->download('rmph-stock-on-hand.pdf');
        }

        if ($type === 'deliveries') {
            $deliveries = $this->reports->deliveryHistory($filters);

            if ($format === 'csv') {
                $csvRows = collect();
                foreach ($deliveries as $delivery) {
                    foreach ($delivery->stockBatches as $batch) {
                        $csvRows->push([
                            $delivery->delivery_date?->format('Y-m-d'),
                            $delivery->dr_number,
                            $delivery->supplier?->name,
                            $batch->item?->description,
                            $batch->item?->category?->getLabel(),
                            $batch->batch_number,
                            $batch->expiry_date?->format('Y-m-d') ?? 'No Expiry',
                            $batch->quantity_received,
                            $batch->quantity_remaining,
                            number_format((float) $batch->unit_cost, 2, '.', ''),
                            number_format((float) $batch->unit_cost * $batch->quantity_received, 2, '.', ''),
                            $delivery->receiver?->name ?? '',
                        ]);
                    }
                }

                return $this->streamCsv(
                    'rmph-delivery-history-'.now()->format('Ymd-His').'.csv',
                    ['Delivery Date', 'DR Number', 'Supplier', 'Item', 'Category', 'Batch / Lot #', 'Expiry Date', 'Qty Received', 'Qty Remaining', 'Unit Cost (PHP)', 'Line Total (PHP)', 'Received By'],
                    $csvRows
                );
            }

            return Pdf::loadView('reports.deliveries', [
                'title' => 'Consignment Delivery History Report',
                'deliveries' => $deliveries,
                'generatedAt' => $generatedAt,
                'preparedBy' => $preparedBy,
                'filterSummary' => $filterSummary,
            ])->setPaper('a4', 'landscape')->download('rmph-delivery-history.pdf');
        }

        if ($type === 'utilization') {
            $lines = $this->reports->utilizationIssuance($filters);

            if ($format === 'csv') {
                return $this->streamCsv(
                    'rmph-utilization-issuance-'.now()->format('Ymd-His').'.csv',
                    ['Issuance Date', 'Reference #', 'Recipient Type', 'Ward / Patient', 'Item', 'Category', 'Batch #', 'Supplier', 'Qty Issued', 'Unit Cost (PHP)', 'Total Cost (PHP)', 'Issued By'],
                    $lines->map(fn ($line) => [
                        $line->issuance?->issuance_date?->format('Y-m-d'),
                        $line->issuance?->reference_no,
                        $line->issuance?->recipient_type?->getLabel(),
                        $line->issuance?->recipient_display,
                        $line->item?->description,
                        $line->item?->category?->getLabel(),
                        $line->stockBatch?->batch_number,
                        $line->stockBatch?->supplier?->name,
                        $line->quantity,
                        number_format((float) $line->unit_cost, 2, '.', ''),
                        number_format((float) $line->total_cost, 2, '.', ''),
                        $line->issuance?->issuer?->name ?? '',
                    ])
                );
            }

            return Pdf::loadView('reports.utilization', [
                'title' => 'Utilization & Issuance Report',
                'lines' => $lines,
                'generatedAt' => $generatedAt,
                'preparedBy' => $preparedBy,
                'filterSummary' => $filterSummary,
            ])->setPaper('a4', 'landscape')->download('rmph-utilization-issuance.pdf');
        }

        // near_expiry
        $batches = $this->reports->nearExpiry($filters);

        if ($format === 'csv') {
            return $this->streamCsv(
                'rmph-near-expiry-'.now()->format('Ymd-His').'.csv',
                ['Item', 'Category', 'Unit', 'Supplier', 'Batch / Lot #', 'Expiry Date', 'Days Left', 'Status', 'Remaining Qty', 'Unit Cost (PHP)', 'Value at Risk (PHP)'],
                $batches->map(fn ($b) => [
                    $b->item?->description,
                    $b->item?->category?->getLabel(),
                    $b->item?->unit,
                    $b->supplier?->name,
                    $b->batch_number,
                    $b->expiry_date?->format('Y-m-d'),
                    $b->days_until_expiry,
                    $b->isExpired() ? 'Expired' : 'Near-Expiry',
                    $b->quantity_remaining,
                    number_format((float) $b->unit_cost, 2, '.', ''),
                    number_format((float) $b->unit_cost * $b->quantity_remaining, 2, '.', ''),
                ])
            );
        }

        return Pdf::loadView('reports.near_expiry', [
            'title' => 'Near-Expiry & Expired Stock Report',
            'batches' => $batches,
            'generatedAt' => $generatedAt,
            'preparedBy' => $preparedBy,
            'filterSummary' => $filterSummary,
        ])->setPaper('a4', 'landscape')->download('rmph-near-expiry.pdf');
    }

    private function streamCsv(string $filename, array $headers, iterable $rows): Response
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, is_array($row) ? $row : (array) $row);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
