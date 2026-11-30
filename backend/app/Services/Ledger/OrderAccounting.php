<?php

namespace App\Services\Ledger;

use App\Enums\PaymentMethod;
use App\Enums\WalletType;
use App\Models\Order;
use App\Models\Refund;
use App\Services\Business\BusinessBilling;

/**
 * Turns order events into balanced ledger postings.
 *
 * total = subtotal − discount + delivery_fee + tip + tax
 * discount = kitchen-funded part + platform-funded part
 * kitchen share = subtotal − kitchen-funded discount − platform commission
 * tax is always owed to the tax authority (tax_payable), whoever collected it
 */
class OrderAccounting
{
    public function __construct(protected Ledger $ledger) {}

    public function recordDelivered(Order $order): void
    {
        $order->loadMissing(['kitchen', 'delivery.driver']);

        [$kitchenFunded, $platformFunded] = $this->splitDiscount($order);
        $commission = (float) $order->platform_commission;
        $kitchenShare = (float) $order->subtotal - $kitchenFunded - $commission;
        $driverPay = (float) $order->delivery_fee + (float) $order->tip;
        $driver = $order->usesPlatformDriver() ? $order->delivery?->driver : null;

        $tax = (float) $order->tax;

        $kitchenWallet = $this->ledger->wallet($order->kitchen, WalletType::KitchenEarnings);
        $revenue = $this->ledger->platform(WalletType::PlatformRevenue);
        $promotions = $this->ledger->platform(WalletType::PlatformPromotions);

        $lines = [
            LedgerLine::make($revenue, $commission, 'Commission'),
            LedgerLine::make($promotions, -$platformFunded, 'Platform-funded discount'),
            LedgerLine::make($this->ledger->platform(WalletType::TaxPayable), $tax, 'Tax collected'),
        ];

        if ($order->payment_method === PaymentMethod::Cash && ! $driver) {
            // Pickup or kitchen's own delivery: the kitchen already holds the customer's cash (tax included)
            $lines[] = LedgerLine::make($kitchenWallet, -$commission + $platformFunded - $tax, 'Cash collected by kitchen');
        } elseif ($order->payment_method === PaymentMethod::Credit) {
            // Business on account: it now owes the full total; kitchen and driver are paid as usual
            $lines[] = LedgerLine::make($this->ledger->wallet($order->company, WalletType::CompanyReceivable), -(float) $order->total, 'Invoiced on account');
            $lines[] = LedgerLine::make($kitchenWallet, $kitchenShare, 'Order earnings');

            if ($driver) {
                $lines[] = LedgerLine::make($this->ledger->wallet($driver, WalletType::DriverEarnings), $driverPay, 'Delivery fee and tip');
            } else {
                $lines[] = LedgerLine::make($kitchenWallet, $driverPay, 'Own delivery fee and tip');
            }
        } elseif ($order->payment_method === PaymentMethod::Cash) {
            // Platform driver collected cash; keeps fee and tip, owes the rest
            $driverCash = $this->ledger->wallet($driver, WalletType::DriverCash);
            $lines[] = LedgerLine::make($kitchenWallet, $kitchenShare, 'Order earnings');
            $lines[] = LedgerLine::make($driverCash, -((float) $order->total - $driverPay), 'Cash collected from customer');
        } else {
            // The customer's payment was moved into clearing at capture (recordPrepaid);
            // release it here to the kitchen and driver.
            $clearing = $this->ledger->platform(WalletType::PlatformClearing);
            $lines[] = LedgerLine::make($clearing, -(float) $order->total, 'Release prepaid order');
            $lines[] = LedgerLine::make($kitchenWallet, $kitchenShare, 'Order earnings');

            if ($driver) {
                $lines[] = LedgerLine::make($this->ledger->wallet($driver, WalletType::DriverEarnings), $driverPay, 'Delivery fee and tip');
            } else {
                $lines[] = LedgerLine::make($kitchenWallet, $driverPay, 'Own delivery fee and tip');
            }
        }

        $this->ledger->post('order_delivered', $order, $lines, "Order {$order->number}", $order->exchange_rate);
    }

    /** Online payment captured: money sits in clearing until delivery or refund. */
    public function recordPrepaid(Order $order): void
    {
        $source = match ($order->payment_method) {
            PaymentMethod::Wallet => $this->ledger->wallet($order->customer, WalletType::CustomerCredit),
            PaymentMethod::Whish => $this->ledger->platform(WalletType::GatewayWhish),
            default => $this->ledger->platform(WalletType::GatewayCard),
        };

        $this->ledger->post('order_paid', $order, [
            LedgerLine::make($source, -(float) $order->total, 'Customer payment'),
            LedgerLine::make($this->ledger->platform(WalletType::PlatformClearing), (float) $order->total, 'Held until delivery'),
        ], "Order {$order->number}", $order->exchange_rate);
    }

    /** Refund to the customer's wallet (instant) funded by the platform, kitchen or driver. */
    public function recordRefund(Refund $refund): void
    {
        $order = $refund->order;

        if ($order->isOnCredit() && $order->company) {
            app(BusinessBilling::class)->creditRefund($refund);

            return;
        }

        $amount = (float) $refund->amount;

        $funder = match ($refund->funded_by) {
            'kitchen' => $this->ledger->wallet($order->kitchen, WalletType::KitchenEarnings),
            'driver' => $this->ledger->wallet($order->delivery?->driver, WalletType::DriverEarnings),
            default => $this->ledger->platform(WalletType::PlatformPromotions),
        };

        $this->ledger->post('refund', $refund, [
            LedgerLine::make($funder, -$amount, 'Refund funded'),
            LedgerLine::make($this->ledger->wallet($order->customer, WalletType::CustomerCredit), $amount, 'Refund to wallet'),
        ], "Refund on order {$order->number}");
    }

    /** @return array{0: float, 1: float} [kitchen-funded, platform-funded] */
    protected function splitDiscount(Order $order): array
    {
        $discount = (float) $order->discount;

        return match ($order->discount_funded_by) {
            'kitchen' => [$discount, 0.0],
            'shared' => (function () use ($order, $discount) {
                $kitchen = round($discount * ((float) ($order->coupon?->kitchen_share_percent ?? 50) / 100), 2);

                return [$kitchen, round($discount - $kitchen, 2)];
            })(),
            default => [0.0, $discount],
        };
    }
}
