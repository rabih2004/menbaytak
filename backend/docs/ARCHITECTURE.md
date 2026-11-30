# Backend architecture

Laravel 12 modular monolith. Every app talks to one versioned API; live updates flow back through Reverb; slow and timed work runs in queues; data is in MySQL 8 (spatial functions replace PostGIS).

## Code map

| Path | Responsibility |
|---|---|
| `app/Enums` | Typed statuses with Arabic/English labels and admin colours. `OrderStatus` holds the state machine. |
| `app/Models` | ~65 Eloquent models. `Concerns/` adds audit logging, distance queries, badges, subscriptions, private KYC files. |
| `app/Services/Orders` | `OrderService` — placing (capacity reserved under a row lock) and every status transition. `RefundService`. |
| `app/Services/Pricing` | `OrderPricer` validates a cart against every kitchen rule and prices it; `DeliveryFeeCalculator`. |
| `app/Services/Dispatch` | Timed dispatch: best-driver scoring → sequential offers → broadcast → admin. |
| `app/Services/Ledger` | Double-entry ledger. `OrderAccounting` turns order events into balanced postings. |
| `app/Services/Billing` | Subscriptions (trial, grace, suspension, proration), invoices, weekly payouts. |
| `app/Services/{Maps,Otp,Kyc,Push}` | Provider interfaces with swappable drivers (Google/Mapbox, SMS/WhatsApp/log, manual/Sumsub, FCM). |
| `app/Http/Controllers/Api/V1` | Customer, Kitchen, Driver, Catalogue, Auth, Billing, Webhook controllers. |
| `app/Filament` | Admin CMS: resources, actions, dashboard widgets, live map. |
| `config/menbaytak.php` | Business rules (timeouts, thresholds, cash limits). Admins override them in **Settings → Platform rules**. |

## Order lifecycle

```
Scheduled ──► Placed ──► Accepted ──► Preparing ──► Ready ──► Picked up ──► On the way ──► Delivered
                │                                      │                          │
                ├─► Rejected (kitchen / auto-timeout)  └─► Delivered (pickup)     └─► Failed ──► On the way / Cancelled
                └─► Cancelled (free until accepted, then support only)
```

- Every change writes `order_status_history`, broadcasts `OrderStatusChanged` on `order.{id}`, `kitchen.{id}`, `driver.{id}` and `ops`, and queues push notifications.
- Driver sub-steps (`driver_assigned`, `driver_arrived_kitchen`, `driver_arrived_customer`) are logged as events for delivery-time reports.
- `AutoRejectOrder` fires at the kitchen's accept deadline; `orders:release-scheduled` moves scheduled orders into the flow; `dispatch:sweep` is the per-minute safety net for missed timers.

Daily jobs (`routes/console.php`):

| Time | Command | What it does |
|---|---|---|
| 03:30 | `locations:prune` | Deletes GPS points past the retention period, except trips with an open ticket |
| 04:00 | `kyc:purge-rejected` | Deletes rejected KYC files, and all files of rejected applicants, after `kyc.rejected_documents_retention_days` |
| 05:00 | `drivers:enforce-standards` | ID/licence expiry reminders (30/7/1 days) and pause when expired; a warning below the rating/completion thresholds, suspension if still below after `drivers.days_to_improve` |
| 06:00 | `subscriptions:process` | Renewal/trial-end reminders (3 and 1 days before), renewal invoices, grace period, suspension |

## Dispatch

1. On accept, `dispatch_at = ready time − pickup lead`, so the driver arrives as food is ready.
2. `StartDispatch` scores online, verified, subscribed drivers within the search radius:
   `0.5·distance + 0.2·rating + 0.2·acceptance + 0.1·load` (weights in config).
3. The best driver gets a timed offer; on expiry or decline the next one does (up to 3).
4. Then the job is broadcast to all nearby drivers; if still unclaimed, it is flagged **Needs a driver** for an admin to assign from the live map.
5. Drivers over their cash limit are skipped for cash orders.

Proof at both ends: the driver enters the kitchen's 6-digit order code at pickup and the customer's 4-digit PIN (or a doorstep photo for "leave at door") on delivery.

## Money

Every money movement is one `ledger_transactions` row with `ledger_entries` that sum to zero. A positive wallet balance is money the platform owes the owner; a negative `driver_cash` balance is cash the driver holds for the platform.

| Event | Lines |
|---|---|
| Cash order delivered by platform driver | kitchen earnings +share · driver cash −(total − fee − tip) · platform revenue +commission · promotions −platform-funded discount |
| Prepaid order captured / delivered | gateway or wallet −total · clearing +total, then clearing −total · kitchen +share · driver earnings +fee+tip |
| Refund | funder −amount · customer credit +amount |
| Driver cash settlement | driver cash +amount · clearing −amount |
| Kitchen payout | kitchen earnings −amount · clearing +amount |

Commission is zero at launch (feature switch `commission`); the plan's `commission_rate` applies once it is on.

## Security

- Phone OTP: hashed codes, 5-minute expiry, attempt limits, per-phone and per-IP rate limits.
- Access tokens expire after 60 minutes and are scoped per app (`app:customer|kitchen|driver|web`); refresh tokens are single-use, device-bound, and reuse revokes the device session.
- Every endpoint checks ownership (a kitchen only touches its own orders; helpers only what their permissions allow).
- KYC files sit on a private disk, open only through 5-minute signed links, only for the KYC reviewer role, and each view is logged.
- Driver location is shown to a customer only on their own order's channel, only during delivery; the exact address reaches the driver only after pickup.
- Every admin change is in the audit log with before/after values.

## Production notes

- Switch `CACHE_STORE`, `QUEUE_CONNECTION` and `SESSION_DRIVER` to `redis` and run `laravel/horizon` (needs Linux; not installable on Windows).
- Run `php artisan schedule:run` every minute from cron and `reverb:start` under a process manager.
- Set `AWS_KYC_BUCKET` so KYC files move to a private, encrypted S3 bucket.
- Run admin staff with 2-step login (planned next) and enable Sentry.
