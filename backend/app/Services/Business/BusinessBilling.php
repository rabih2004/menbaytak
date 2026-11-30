<?php

namespace App\Services\Business;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\WalletType;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Services\Ledger\Ledger;
use App\Services\Ledger\LedgerLine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Accounts receivable for business buyers: one invoice per delivered business order,
 * payments allocated to the oldest open invoices first, and account statements read
 * straight from the company_receivable ledger wallet.
 */
class BusinessBilling
{
    public function __construct(protected Ledger $ledger) {}

    /** Issued when a business order is delivered. Credit orders stay open until paid. */
    public function invoiceOrder(Order $order): Invoice
    {
        $order->loadMissing(['company', 'items']);

        if ($existing = $order->invoice) {
            return $existing;
        }

        $paid = ! $order->isOnCredit() && $order->payment_status === PaymentStatus::Paid;
        $terms = (int) ($order->company?->payment_terms_days ?? platform('business.default_payment_terms_days', 30));

        return Invoice::create([
            'number' => $this->nextNumber(),
            'type' => 'order',
            'billable_type' => 'company',
            'billable_id' => $order->company_id,
            'order_id' => $order->id,
            'status' => $paid ? 'paid' : 'open',
            'currency' => $order->currency,
            'exchange_rate' => $order->exchange_rate,
            'subtotal' => $order->subtotal,
            'discount' => $order->discount,
            'tax' => $order->tax,
            'total' => $order->total,
            'amount_paid' => $paid ? $order->total : 0,
            'lines' => $this->lines($order),
            'period_start' => $order->created_at,
            'period_end' => $order->delivered_at ?? now(),
            'due_at' => $paid ? now() : now()->addDays($terms),
            'paid_at' => $paid ? now() : null,
        ]);
    }

    /**
     * A payment from the business, allocated to the given invoice or else to the oldest open invoices.
     * Any excess stays on the account as credit (positive receivable balance).
     */
    public function recordPayment(Company $company, float $amount, PaymentMethod $method, ?string $reference, ?User $by, ?Invoice $invoice = null): Payment
    {
        $amount = round($amount, 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('api/business.payment_amount_invalid')]);
        }

        if ($invoice && ($invoice->billable_type !== 'company' || $invoice->billable_id !== $company->id)) {
            throw ValidationException::withMessages(['invoice' => __('api/business.invoice_not_found')]);
        }

        return DB::transaction(function () use ($company, $amount, $method, $reference, $by, $invoice) {
            $payment = Payment::create([
                'payable_type' => $invoice ? 'invoice' : 'company',
                'payable_id' => $invoice?->id ?? $company->id,
                'method' => $method,
                'provider' => $method->value,
                'provider_reference' => $reference,
                'status' => 'succeeded',
                'amount' => $amount,
                'currency' => 'USD',
                'recorded_by_id' => $by?->id,
                'receipt_number' => 'RCPT-'.now()->format('ymdHis').random_int(10, 99),
                'paid_at' => now(),
            ]);

            $this->ledger->post('business_payment', $payment, [
                LedgerLine::make($this->receipts($method), -$amount, 'Payment received'),
                LedgerLine::make($this->ledger->wallet($company, WalletType::CompanyReceivable), $amount, 'Payment on account'),
            ], "Payment {$payment->receipt_number} from {$company->name}");

            $this->allocate($company, $amount, $invoice);

            return $payment;
        });
    }

    /** A refund on a business credit order is a credit note: it reduces what the business owes. */
    public function creditRefund(Refund $refund): void
    {
        $order = $refund->order;
        $amount = (float) $refund->amount;

        $this->ledger->post('refund', $refund, [
            LedgerLine::make($this->refundFunder($refund), -$amount, 'Refund funded'),
            LedgerLine::make($this->ledger->wallet($order->company, WalletType::CompanyReceivable), $amount, 'Credit note'),
        ], "Credit note on order {$order->number}");

        if ($order->invoice) {
            $this->allocate($order->company, $amount, $order->invoice, onlyThatInvoice: true);
        }
    }

    /**
     * Opening balance, every movement in the period and the closing balance.
     * Balances are "owed by the business": positive = the business owes us.
     *
     * @return array{company: string, from: string, to: string, opening_balance: float, closing_balance: float, entries: list<array>, open_invoices: list<array>}
     */
    public function statement(Company $company, Carbon $from, Carbon $to): array
    {
        $wallet = $this->ledger->wallet($company, WalletType::CompanyReceivable);
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();

        $opening = -(float) LedgerEntry::where('wallet_id', $wallet->id)->where('created_at', '<', $from)->sum('amount');

        $entries = LedgerEntry::with('transaction')
            ->where('wallet_id', $wallet->id)
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('created_at')->orderBy('id')
            ->get();

        $running = $opening;
        $rows = $entries->map(function (LedgerEntry $e) use (&$running) {
            $owed = -(float) $e->amount;
            $running = round($running + $owed, 2);

            return [
                'date' => $e->created_at->toIso8601String(),
                'type' => $e->transaction?->type,
                'description' => $e->transaction?->description,
                'debit' => $owed > 0 ? round($owed, 2) : 0.0,   // charged to the business
                'credit' => $owed < 0 ? round(-$owed, 2) : 0.0, // paid or credited
                'balance' => $running,
            ];
        })->all();

        return [
            'company' => $company->name,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'opening_balance' => round($opening, 2),
            'closing_balance' => round($running, 2),
            'entries' => $rows,
            'open_invoices' => $company->invoices()->where('type', 'order')->where('status', 'open')->orderBy('due_at')->get()
                ->map(fn (Invoice $i) => [
                    'number' => $i->number,
                    'total' => (float) $i->total,
                    'balance_due' => $i->balanceDue(),
                    'due_at' => $i->due_at?->toDateString(),
                    'overdue' => $i->isOverdue(),
                ])->all(),
        ];
    }

    protected function allocate(Company $company, float $amount, ?Invoice $first = null, bool $onlyThatInvoice = false): void
    {
        $invoices = $company->invoices()->where('type', 'order')->where('status', 'open')
            ->when($first, fn ($q) => $q->orderByRaw('id = ? desc', [$first->id]))
            ->when($onlyThatInvoice && $first, fn ($q) => $q->whereKey($first->id))
            ->orderBy('due_at')->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($invoices as $invoice) {
            if ($amount <= 0) {
                break;
            }

            $applied = min($amount, $invoice->balanceDue());
            $amount = round($amount - $applied, 2);
            $paidNow = round((float) $invoice->amount_paid + $applied, 2);
            $settled = $paidNow >= (float) $invoice->total;

            $invoice->update([
                'amount_paid' => $paidNow,
                'status' => $settled ? 'paid' : 'open',
                'paid_at' => $settled ? now() : null,
            ]);

            if ($settled && $invoice->order && $invoice->order->isOnCredit()) {
                $invoice->order->update(['payment_status' => PaymentStatus::Paid]);
            }
        }
    }

    protected function receipts(PaymentMethod $method)
    {
        return match ($method) {
            PaymentMethod::Whish => $this->ledger->platform(WalletType::GatewayWhish),
            PaymentMethod::Card => $this->ledger->platform(WalletType::GatewayCard),
            default => $this->ledger->platform(WalletType::GatewayBank),
        };
    }

    protected function refundFunder(Refund $refund)
    {
        $order = $refund->order;

        return match ($refund->funded_by) {
            'kitchen' => $this->ledger->wallet($order->kitchen, WalletType::KitchenEarnings),
            'driver' => $this->ledger->wallet($order->delivery?->driver, WalletType::DriverEarnings),
            default => $this->ledger->platform(WalletType::PlatformPromotions),
        };
    }

    /** @return list<array<string, mixed>> */
    protected function lines(Order $order): array
    {
        $lines = $order->items->map(fn ($item) => [
            'description' => $item->name,
            'quantity' => $item->quantity,
            'unit_price' => (float) $item->unit_price + (float) $item->options_price,
            'total' => (float) $item->line_total,
        ])->all();

        foreach (['delivery_fee' => 'Delivery', 'discount' => 'Discount', 'tax' => 'Tax', 'tip' => 'Tip'] as $field => $label) {
            $value = (float) $order->{$field};

            if ($value > 0) {
                $lines[] = ['description' => $label, 'quantity' => 1, 'unit_price' => $field === 'discount' ? -$value : $value, 'total' => $field === 'discount' ? -$value : $value];
            }
        }

        return $lines;
    }

    protected function nextNumber(): string
    {
        do {
            $number = 'INV-'.now()->format('ymd').'-'.str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        } while (Invoice::where('number', $number)->exists());

        return $number;
    }
}
