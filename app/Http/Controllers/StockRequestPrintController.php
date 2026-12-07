<?php

namespace App\Http\Controllers;

use App\Models\StockRequest;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockRequestPrintController extends Controller
{
    public function __invoke(Request $request, StockRequest $stockRequest): View
    {
        abort_unless($request->user()?->can('view', $stockRequest) ?? false, 403);

        $stockRequest->loadMissing(['ward', 'requester', 'processor', 'items.item']);

        $copies = (int) $request->integer('copies', 1);
        $copies = $copies === 2 ? 2 : 1;

        return view('stock_requests.print_con_f01', [
            'stockRequest' => $stockRequest,
            'copies' => $copies,
        ]);
    }
}
