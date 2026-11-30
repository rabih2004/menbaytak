<?php

namespace App\Services\Orders;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\Order;
use App\Models\Refund;
use App\Models\User;
use App\Services\Ledger\OrderAccounting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Refunds are approved by admin/support and go to the wallet instantly. */
class RefundService
{
    public function __construct(protected OrderAccounting $accounting) {}

    public function request(Order $order, float $amount, string $reason, ?User $by = null, string $fundedBy = 'platform', ?int $ticketId = null): Refund
    {
        $alreadyRefunded = (float) $order->refunds()->whereIn('status', ['approved', 'processed'])->sum('amount');

        if ($amount <= 0 || $amount + $alreadyRefunded > (float) $order->total) {
            throw ValidationException::withMessages(['amount' => __('api/orders.refund_too_large')]);
        }

        return $order->refunds()->create([
            'amount' => $amount,
            'reason' => $reason,
            'funded_by' => $fundedBy,
            'ticket_id' => $ticketId,
            'status' => RefundStatus::Pending,
            'requested_by_id' => $by?->id,
        ]);
    }

    public function approve(Refund $refund, ?User $approver = null): Refund
    {
        if ($refund->status !== RefundStatus::Pending) {
            throw ValidationException::withMessages(['refund' => __('api/orders.refund_already_handled')]);
        }

        return DB::transaction(function () use ($refund, $approver) {
            $refund->update([
                'status' => RefundStatus::Processed,
                'approved_by_id' => $approver?->id,
                'processed_at' => now(),
            ]);

            $this->accounting->recordRefund($refund);

            $order = $refund->order;
            $total = (float) $order->refunds()->where('status', RefundStatus::Processed)->sum('amount');
            $order->update([
                'payment_status' => $total >= (float) $order->total ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded,
            ]);

            return $refund;
        });
    }

    public function refundFull(Order $order, string $reason): Refund
    {
        $refund = $this->request($order, (float) $order->total, $reason);

        return $this->approve($refund);
    }
}
