# من بيتك · Men Baytak

A marketplace where home cooks sell meals from their own kitchens, customers order on web and mobile, and verified freelance drivers deliver. Kitchens and drivers pay a monthly subscription; the platform runs ordering, dispatch, live tracking, ratings and reporting.

## Repository layout

| Folder | What it is | Stack | Status |
|---|---|---|---|
| `backend/` | Shared API, real-time server, queues and the **admin CMS** | Laravel 12, Filament 5, Sanctum, Reverb, MySQL 8 | Built |
| `web/` | Customer website (SEO pages per kitchen and dish) + kitchen web dashboard | Next.js 16, Tailwind 4 | Built |
| `mobile/` | One app with customer, home-cook and driver modes | React Native + Expo SDK 58 | Built |

One API serves every front end: `http://localhost:8010/api/v1`.

| Port | Service |
|---|---|
| 8010 | Laravel API + admin CMS (8000 belongs to another local project) |
| 8090 | Reverb WebSockets (8080 is WAMP's Apache) |
| 3000 | Next.js website + kitchen dashboard |

## Run the backend locally (Windows / WAMP)

Requirements: PHP 8.2+, Composer 2, MySQL 8 on port **3307** (root, no password), Node 20+.

```powershell
cd backend
composer install
copy .env.example .env          # then fill the keys you have (see "Keys and secrets")
php artisan key:generate
php artisan migrate --seed      # platform config + demo data in local
php artisan storage:link
```

Run these in separate terminals:

```powershell
php artisan serve --host=0.0.0.0 --port=8010   # API + admin → http://localhost:8010/admin
                                               # (0.0.0.0 so phones/emulators on the LAN can reach it)
php artisan queue:work --queue=dispatch,notifications,default
php artisan schedule:work       # releases scheduled orders, dispatch safety net, subscriptions
php artisan reverb:start        # WebSockets on :8090 (live order status + driver GPS)
```

Admin staff must set up an authenticator app (Google Authenticator, 1Password…) on their first sign-in, with recovery codes. Turn this off for local work only with `ADMIN_MFA_REQUIRED=false`.

## Run the website and kitchen dashboard

```powershell
cd web
npm install
copy .env.example .env.local    # BACKEND_URL=http://127.0.0.1:8010, Reverb key/port 8090
npm run dev                     # → http://localhost:3000/ar  (kitchen dashboard: /ar/kitchen)
```

The browser never sees API tokens: the site's `/api/auth/*` and `/api/bff/*` routes keep them in httpOnly cookies and forward calls to Laravel. In production put the site's server IP in the API's `TRUSTED_PROXIES` so rate limits see the visitor's real IP.

## Run the mobile app

One app (`com.menbaytak.app`) for customers, home cooks and drivers. Users pick the mode on the login screen, switch from the Account tab, and choose the mode the app opens in ("Open the app as", saved on the account). One phone number is one account in every mode.

```powershell
cd mobile
npm install
copy .env.example .env.local    # EXPO_PUBLIC_API_URL: http://10.0.2.2:8010 (Android emulator) or http://<PC LAN IP>:8010 (phone)
npm start                       # Expo Go: browse the customer and kitchen screens
npm run android                 # native build (needed for driver background GPS, maps, push sounds)
```

Store builds: `eas build --profile production` (one listing per store); `preview` for internal testing.

### Demo accounts (local only)

| Who | Login |
|---|---|
| Super admin | `admin@menbaytak.com` / value of `ADMIN_SEED_PASSWORD` in `.env` |
| Operations, Support, Finance, Content, KYC reviewer | `<role>@menbaytak.test` / `password` |
| Customer (app) | phone `+96170000301`, OTP `123456` |
| Kitchen owners (app) | `+96170000101`, `+96170000102`, `+96170000103`, OTP `123456` |
| Driver (app) | `+96170000201`, OTP `123456` |
| Business buyer (app, B2B) | `+96170000401`, OTP `123456` — owner of "Beit Beirut Restaurants" |

The fixed OTP only works when `APP_ENV=local` and `OTP_DEV_FIXED_CODE` is set. Codes are also written to `storage/logs/laravel.log`.

## Business (B2B) buying — `b2b` branch

Supermarkets, restaurants and cloud kitchens buy through **business accounts**. The backend and the **web business portal** are built on this branch; the mobile app screens come next.

**Web business portal** — `http://localhost:3000/ar/business` (sign in as the demo business buyer below). Linked from the site header ("For business"), footer and account page.

| Page | What it does |
|---|---|
| `/business` | Overview: available credit, owed, open orders, credit bar, price list, recent orders. New businesses land on a sign-up form (business details + first branch on a map) and see a "under review" banner until approved. |
| `/business/order` | Order desk: pick branch and supplier, enter quantities in a product table at contract prices (with quantity tiers and portions left), required options inline, delivery now or scheduled, PO number, pay on account or cash; live server quote with tax and credit left. `?reorder=<orderId>` pre-fills an earlier order. |
| `/business/orders` | Orders across branches, filter by branch and status, invoice link, "Order again". Order tracking reuses `/orders/<id>`, which now shows branch, PO, tax and invoice. |
| `/business/invoices`, `/business/invoices/<id>` | Invoice list with overdue status; printable invoice (print → save as PDF). |
| `/business/statement` | Statement for any date range, printable. |
| `/business/branches`, `/business/team` | Owners add and edit branches (map pin) and people (role, optional branch limit). |

Colleagues in the same account can open each other's business orders (limited to their branch; viewers read-only).

- **Accounts, branches, people.** A business registers itself (`POST /api/v1/business`) and stays *pending* until staff approve it in the admin under **Customers → Business accounts**. Each account has delivery **branches** and **people** with a role: `owner` (manages everything), `buyer` (orders) or `viewer` (read-only), optionally limited to one branch.
- **Ordering.** The normal `POST /api/v1/orders` (and `/orders/quote`) with a `branch_id` instead of an `address_id`: the order goes to that branch, carries an optional `po_number`, and allows quantities up to 10,000 per line.
- **Price lists.** Under **Pricing → Price lists**: contract prices per product with quantity tiers (e.g. 1+ at $4.00, 50+ at $3.60), plus a default discount for unlisted products. A running promotion still wins if cheaper.
- **Credit.** `payment_method: credit` is offered when the account has a credit limit. Open credit orders reserve credit; an overdue invoice blocks new credit orders (`business.block_credit_when_overdue`).
- **Tax.** `tax.rate` in Platform rules (default 0) is added to goods + delivery after discounts, on every order; business accounts can be tax-exempt. Tax is posted to the `tax_payable` ledger wallet.
- **Invoices and statements.** Each delivered business order gets an invoice (due after the account's payment terms). Staff record full or partial payments from the account page or **Finance → Invoices**; payments go to the oldest open invoices first. The account statement (opening balance, charges, payments, closing balance) is in the admin and at `GET /api/v1/business/{id}/statement?from=&to=`.

Other endpoints: `GET /business`, `GET /business/{id}`, `…/branches`, `…/members`, `…/prices?kitchen_id=`, `…/orders`, `…/invoices`, `…/invoices/{invoice}`.

## Keys and secrets

Every token and key lives in an env file that is never committed: `backend/.env`, `web/.env.local`, `mobile/.env.local`. Each folder has a `.env.example` listing them all with blanks.

| Area | Variables |
|---|---|
| Database | `DB_*` (MySQL on 3307) |
| Real-time | `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` |
| Maps | `GOOGLE_MAPS_SERVER_KEY`, `GOOGLE_MAPS_ANDROID_KEY`, `GOOGLE_MAPS_IOS_KEY`, `GOOGLE_MAPS_WEB_KEY` |
| Sign-in | `GOOGLE_CLIENT_ID` and `APPLE_CLIENT_ID` (comma-separated accepted audiences), `ADMIN_MFA_REQUIRED` |
| Network | `TRUSTED_PROXIES` (load balancer / Cloudflare IPs) |
| Push | `FIREBASE_PROJECT_ID`, `FIREBASE_CREDENTIALS` (path to the service-account JSON) |
| OTP / SMS / WhatsApp | `OTP_DRIVER`, `TWILIO_*`, `WHATSAPP_*`, `MASKED_CALL_*` |
| KYC | `KYC_PROVIDER`, `SUMSUB_*`, `VERIFF_*` |
| Payments | `WHISH_*`, `CARD_GATEWAY_*` |
| Storage | `AWS_*`, `AWS_KYC_BUCKET` (private), `CDN_URL` |
| Search / monitoring | `MEILISEARCH_*`, `SENTRY_LARAVEL_DSN` |

Without a key, each integration falls back safely in development: OTPs and pushes go to the log, distances use a straight-line estimate, KYC goes to manual review, KYC files stay on the private local disk.

## Tests

```powershell
cd backend
php artisan test
```

Tests use the MySQL database `menbaytak_testing` (spatial queries need MySQL). They cover the full order lifecycle with dispatch and a balanced ledger, ordering rules, OTP login with refresh-token rotation, Google sign-in (signature, issuer, audience, expiry) and phone linking, Whish payments, admin two-step sign-in, and every admin screen for every role.

Web and mobile: `npx tsc --noEmit` and `npx eslint src` in each folder.

See [`backend/docs/API.md`](backend/docs/API.md) for the API and [`backend/docs/ARCHITECTURE.md`](backend/docs/ARCHITECTURE.md) for how the pieces fit.
