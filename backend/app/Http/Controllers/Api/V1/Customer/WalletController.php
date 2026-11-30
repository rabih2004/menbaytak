<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Enums\WalletType;
use App\Http\Controllers\Controller;
use App\Services\Ledger\Ledger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Wallet credit: instant refunds, promo credit, referral rewards. */
class WalletController extends Controller
{
    public function show(Request $request, Ledger $ledger): JsonResponse
    {
        $wallet = $ledger->wallet($request->user(), WalletType::CustomerCredit);

        return response()->json(['data' => [
            'balance' => (float) $wallet->balance,
            'currency' => $wallet->currency,
            'entries' => $wallet->entries()->with('transaction:id,type,description')->latest('id')->limit(50)->get()->map(fn ($e) => [
                'amount' => (float) $e->amount,
                'type' => $e->transaction->type,
                'description' => $e->transaction->description,
                'at' => $e->created_at?->toIso8601String(),
            ]),
        ]]);
    }
}
