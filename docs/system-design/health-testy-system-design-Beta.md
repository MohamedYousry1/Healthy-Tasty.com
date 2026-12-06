# Healthy Testy — System Design

As-built design of the Laravel API in this repository. It describes the running system, not a future rewrite.

Product rules live in `docs/specs/healthy-food-ecommerce-prd.md`. The technical contract lives in `docs/specs/healthy-food-ecommerce-trd.md`. HTTP contracts live in `docs/api/openapi-customer.yaml` and `docs/api/openapi-admin.yaml`. Where this document and those files disagree, the code is what ships today; the last section lists the gaps and recommended follow-ups. No source file was changed to produce this document.

| Item | Value |
|---|---|
| Product | Packaged healthy-food store (not fresh produce, not cooked meals) |
| Runtime name | Healthy Testy |
| Shape | One Laravel API. No storefront and no admin UI in this repository |
| Style | Modular monolith |
| Currency | EGP, stored as integer piasters (`150.00` EGP = `15000`) |
| Languages | Arabic and English on every admin-managed content field |
| Search | MySQL (`LIKE` on normalized columns plus an ngram `FULLTEXT` index) |
| Payments | Cash on delivery, and Paymob Accept (auth token, payment key, iframe) |
| Clock | Timestamps stored in UTC. Offer windows and the order-number day use `Africa/Cairo` |
| Observed stack | Laravel 13, PHP `^8.3` (image is PHP 8.4), MySQL 8.4, Redis 7 |

---

## 1. What this system is

Healthy Testy sells packaged food: grains, nuts, snacks, drinks, oils, sugar alternatives, supplements, and diet-pattern products (keto, vegan, gluten-free, and similar). Four facts are in the data model from the first slice and are not optional decorations:

- Stock is batches with an expiry date. Sellable quantity is derived. The nearest unexpired batch is allocated first.
- A product carries nutrition, ingredients, allergens, and dietary tags. Shoppers can require tags and exclude allergens.
- Opened goods cannot be returned. The buyer must acknowledge that the pack is unopened, and the request must fall inside `return_window_hours`.
- The server owns price, discount, stock, and shipping. A later storefront must display numbers from the API and must not recompute them.

Compliance text (license number, ingredients, allergens, nutrition, certificates) is stored and shown. The system does not decide whether a label is legally sufficient.

### Actors

| Actor | How they enter | What they can do |
|---|---|---|
| Visitor | No account. Cart token from `POST /api/v1/cart` | Browse, search, fill a cart, quote shipping |
| Customer | Email or Egyptian mobile plus password, or a Google ID token | Profile, addresses, own orders, cancel, request a return |
| Guest at checkout | Name, mobile, and address on the order. No account | Place, track, and cancel with order number plus mobile |
| Admin | Email and password. One role, `admin`, holding every seeded permission | Catalog, stock, orders, marketing, content, settings, reports |

Partial staff roles (warehouse, support, accountant) are not assigned. The eight permission names already exist so a later role split does not rename the API.

---

## 2. Architecture

One deployable application, one MySQL database, one Redis cache. Checkout holds a single database transaction across stock reservation, price snapshot, and promotion reservation. Splitting that into separate services would break the invariant the product depends on: the buyer is charged for the quantity that was actually reserved, at the price that was actually snapshotted.

```text
Clients (future storefront, future admin UI, Postman)
        │  HTTPS  JSON  /api/v1
        ▼
┌───────────────────────────────────────────────┐
│  Laravel app                                  │
│  routes/api.php → module route files          │
│  guards: customer | admin   ability + permission │
│                                               │
│  Identity  Catalog  Inventory  Shipping       │
│  Cart  Marketing  Orders  Payments            │
│  Content  Reporting                           │
│                                               │
│  app/Shared: envelope, money, locale,         │
│              idempotency, token ability       │
└───────────────┬───────────────────────────────┘
                │
     ┌──────────┼──────────┐
     ▼          ▼          ▼
   MySQL      Redis     Paymob Accept
   data +     cache +   iframe + webhook
   queue      rate      (HTTPS callback)
              limits
```

Three processes share the same image and the same code mount:

| Process | Command | Role |
|---|---|---|
| `app` | `php artisan serve --host=0.0.0.0 --port=8000` | HTTP |
| `queue` | `php artisan queue:work --sleep=1 --tries=3 --timeout=120` | Database queue (imports, mail) |
| `scheduler` | `php artisan schedule:work` | Reservation release, flash-sale status, best-sellers, expiry, alerts |

Redis is shared by all three so a catalog write on `app` invalidates keys the other processes would read. Redis is not the source of sellable quantity or of the price charged at checkout. A Redis restart only forces the next read to rebuild from MySQL.

The queue driver is `database`, not Redis. There is no `cache` table and no Laravel Scout.

### Module layout

Code lives under `app/Modules/{Name}/`. `routes/api.php` loads each module's `Routes/api.php` under the prefix `api/v1`. `App\Providers\ModuleServiceProvider` loads migrations for Identity, Shipping, Catalog, Inventory, Cart, Orders, Content, and Marketing. Payments and Reporting have no migrations of their own.

The intended public surface between modules, used inside the checkout transaction, is:

| Gateway | Operations the caller is supposed to use |
|---|---|
| `CatalogGateway` | `variantSnapshot(variantId)` — variant, product, and base price |
| `InventoryGateway` | `availableQty`, `nearestExpiry`, `reserve`, `commit`, `release` |
| `ShippingGateway` | `quote(governorateId, areaId, merchandiseSubtotal)` |
| `MarketingGateway` | `priceLines`, `reservePromotions`, `commitPromotions`, `releasePromotions` |

Models and action classes are not a public API. Reporting is read-only against operational tables. It does not write stock, orders, or prices.

As built, some callers also touch another module's Eloquent models. `PlaceOrder` reads `Cart`, `CustomerAddress`, `StoreSetting`, `Governorate`, and `Area` directly. `CatalogReader` calls `InventoryGateway` and `MarketingGateway` while building a product card. `ReportQuery` reads orders, batches, products, returns, and shipping rates directly. `ReportingGateway` only exposes an `orders()` query builder. Those leaks are recorded in section 12. They are not a license to add more of them.

### What each module owns

| Module | Owns | Called by |
|---|---|---|
| Identity | `customers`, `customer_addresses`, `admins`, Sanctum tokens, Spatie roles on the `admin` guard | Cart merge on login; orders when an address or account is attached |
| Catalog | Categories (two levels), brands, products, variants, images, nutrition, allergens, dietary tags, certifications, price log | Cart and orders for a variant snapshot; marketing for scope checks |
| Inventory | `batches`, `stock_movements`, stocktake sessions, admin notifications | Orders on reserve, commit, and release |
| Shipping | `governorates`, `areas`, `shipping_rates` | Cart quote and order placement |
| Cart | `carts`, `cart_items`, optional `coupon_code` | Orders when the cart becomes an order |
| Marketing | Coupons, scopes, redemptions, flash sales, flash-sale items, banners | Cart display and order pricing |
| Orders | `orders`, lines, allocations, status history, notes, return requests, and the `payments` rows | Payments when a webhook or refund updates a payment |
| Payments | Paymob HTTP client, HMAC check, webhook action. No tables | Orders after the amount is known |
| Content | `store_settings` (single row, id `1`), `pages`, `faqs` | Checkout reads settings; public pages and the invoice read them |
| Reporting | No operational tables | Admin report endpoints |

`payments` is created by the Orders migration and the `Payment` model lives in Orders. Payments is an adapter around Paymob. Replacing Paymob should not require a new order schema.

Shipping carriers (Bosta, Aramex, and similar) are not integrated. Tracking is a string an admin types. COD collection is an admin action, not a carrier settlement.

---

## 3. Runtime

`docker-compose.yml` runs:

| Service | Image | Host port |
|---|---|---|
| `app`, `queue`, `scheduler` | Local build from `php:8.4-cli` | `8000` on `app` only |
| `mysql` | `mysql:8.4` | `3306` |
| `redis` | `redis:7-alpine` | `6379`, no volume |
| `phpmyadmin` | `phpmyadmin:5` | `8081` |
| `mailpit` | `axllent/mailpit` | SMTP `1025`, UI `8025` |

MySQL data volume is `mysql_data`. `docker/mysql/my.cnf` sets `utf8mb4_unicode_ci`, `ngram_token_size = 2`, and `innodb_ft_min_token_size = 2` before the first migration. The ngram size is what makes Arabic `FULLTEXT` usable. `docker/mysql/init.sql` creates the test database on first boot.

PHP extensions in the image: `pdo_mysql`, `mbstring`, `gd`, `zip`, `bcmath`, `opcache`, `intl`, `redis`.

Local URLs: API `http://localhost:8000`, phpMyAdmin `http://localhost:8081`, Mailpit `http://localhost:8025`. Database user shown to phpMyAdmin is `healthy`. A Paymob webhook cannot reach `localhost`; local card tests need an HTTPS tunnel registered in the Paymob dashboard.

Environment that the design depends on (names only; values stay in `.env`):

- `APP_URL`, `APP_TIMEZONE=UTC`, MySQL on host `mysql`, database `healthy_testy`
- `CACHE_STORE=redis`, `REDIS_CLIENT=phpredis`, `QUEUE_CONNECTION=database`
- `SANCTUM_EXPIRATION` (seeded expectation is 10080 minutes)
- `ADMIN_EMAIL`, `ADMIN_PASSWORD` — the seeder upserts this admin and assigns role `admin`
- `GOOGLE_CLIENT_ID` — Google ID token audience
- `PAYMOB_API_KEY`, `PAYMOB_INTEGRATION_ID`, `PAYMOB_IFRAME_ID`, `PAYMOB_HMAC_SECRET`, `PAYMOB_BASE_URL`
- `CORS_ALLOWED_ORIGINS`

`config/store.php` fixes the business timezone at `Africa/Cairo`. Coupon windows, flash-sale windows, the order-number date, and expiry "today" use that zone. Stored timestamps remain UTC. Offer windows in responses use a Cairo offset. Other timestamps use UTC with a `Z` suffix.

Composer packages that carry the design: `laravel/framework` `^13.17`, `laravel/sanctum`, `spatie/laravel-permission`, `google/auth`, `maatwebsite/excel`, `barryvdh/laravel-dompdf`. HTTP to Paymob uses Laravel's HTTP client. Tests in the tree are PHPUnit feature tests (`tests/Feature/Phase1AcceptanceTest.php`, `Phase2AcceptanceTest.php`, `Phase3AcceptanceTest.php`, `AllEndpointsSmokeTest.php`).

`routes/web.php` serves the framework welcome view. Phase 4 (the storefront) is specified in `docs/planning/phases/phase-4.md` and is not built here.

---

## 4. Shared HTTP contract

Every JSON route is under `/api/v1`. `GET /api/v1/health` returns `data.status = ok`. Laravel's own `/up` probe is separate.

Success envelope:

```json
{ "data": {}, "meta": {}, "errors": [] }
```

A single resource uses an empty `meta` object. A list puts `page`, `per_page` (default 20, cap 100), `total`, and `last_page` in `meta`.

Error envelope:

```json
{
  "data": null,
  "meta": {},
  "errors": [{ "code": "stock_unavailable", "field": null, "message": { "ar": "", "en": "" } }]
}
```

| HTTP | Code | When |
|---|---|---|
| 401 | `unauthenticated` | Missing or invalid bearer token, or a Paymob webhook whose HMAC does not match |
| 403 | `forbidden` | Admin token without the route permission, or a token whose ability is wrong |
| 404 | `not_found` | Missing resource, including a track or guest cancel whose mobile does not match |
| 409 | business code | Conflict: stock, idempotency, illegal status change |
| 422 | `validation_error` or a business code | Bad input or a rule the client can fix |
| 429 | `rate_limited` | Per-IP limiter |

Business codes thrown by the domain include `stock_unavailable`, `coupon_invalid`, `coupon_minimum`, `coupon_limit`, `coupon_not_combinable`, `flash_limit`, `idempotency_conflict`, `invalid_status_transition`, `return_window_closed`, and `opened_not_returnable`. A Paymob amount or currency mismatch sets payment status `review` rather than returning one of these codes to Paymob; the webhook still answers 200 after a valid signature.

Headers:

- `Authorization: Bearer {token}` for customer and admin routes
- `X-Cart-Token` for cart and checkout
- `Idempotency-Key` required on `POST /api/v1/orders`

Two responses are not JSON: the admin invoice and waybill are `text/html`. The sales export is `xlsx` or `pdf`.

Rate limits, keyed by IP in Redis:

| Limiter | Routes | Limit |
|---|---|---|
| `auth` | Register, login, Google, admin login | 5 / minute |
| `orders` | `POST /orders` | 10 / minute |
| `suggestions` | `GET /search/suggestions` | 60 / minute |
| `webhook` | Paymob webhook | 60 / minute |

CORS allows the configured origins plus `Authorization`, `Content-Type`, `X-Cart-Token`, and `Idempotency-Key`.

### Money, locale, and mobile

`App\Shared\Money\Piasters` formats an integer as a two-decimal string and turns an Egyptian mobile `01xxxxxxxxx` into Paymob's `+20` form by dropping the leading zero. Percents on coupons and flash items are basis points (`percent_bp`; 1500 means 15%). `tax_rate_bp` is printed on the invoice and is not added to `total_piasters`. The seeded value is 0.

Admin-managed text is stored as `*_ar` and `*_en`. The API returns `{ "ar": "", "en": "" }`. Writes that require both languages reject a missing side. A normalized column (`*_norm`) is written for search. Customer name, address lines, and notes stay a single string. `App\Shared\Locale\ArabicNormalizer` is applied before search and before coupon-code comparison.

An Egyptian mobile is `01` plus nine digits, stored as 11 digits.

### Identity and authorization

Two Sanctum guards, both token drivers:

| Guard | Model | Token ability |
|---|---|---|
| `customer` | `Customer` | `customer` |
| `admin` | `Admin` | `admin` |

`EnsureTokenAbility` rejects a token that authenticated but does not carry the ability named on the route. Admin routes then pass Spatie's `permission:{name},admin`.

Seeded permissions, all granted to role `admin`:

`catalog.manage`, `inventory.manage`, `orders.manage`, `marketing.manage`, `content.manage`, `reports.view`, `payments.view`, `settings.manage`.

Customer registration accepts email or mobile. Google login verifies an ID token against `GOOGLE_CLIENT_ID` and links `google_sub`. Password reset emails the customer. Login merges a guest cart identified by `X-Cart-Token` into the customer cart.

There are no Sanctum cookie sessions for the API. `SESSION_DRIVER` is not part of the API design.

---

## 5. Domain model

Identifiers in URLs are `bigint`. The human order number is separate: `HT-` + Cairo `YYYYMMDD` + `-` + a six-digit daily sequence, allocated inside the checkout transaction with a lock on the latest number for that day.

### Catalog

A category has an optional parent, so the public tree is two levels. A product belongs to one category and one brand. Status is `draft`, `active`, or `hidden`. Only `active` products appear in the public list.

A variant is the SKU. It has a unique `sku`, bilingual name, optional `net_weight_grams`, `price_piasters`, `reorder_qty`, and `is_active`. Price changes are appended to `variant_price_logs`.

Around the product: images on the `public` disk under `products/{product_id}/` (jpeg, png, webp, 5 MB), one `nutrition_facts` row (calories, protein, carbs, sugar, fat, fiber, sodium, each per 100 g and per serving), many-to-many allergens and dietary tags, and certification names.

`expiry_display` is `nearest_batch` or `shelf_life`. The card shows the nearest sellable expiry, or the shelf-life policy when the product is configured that way. `rating_avg` stays 0 and `rating_count` stays 0. Sort `rating` is accepted so a later review feature does not change the query contract.

Search normalizes the query, then matches a prefix on normalized name and brand, a contains-match on normalized ingredients, and `MATCH ... AGAINST` in natural language mode on `name_ar`, `name_en`, `ingredients_ar`, `ingredients_en`. Suggestions start after two characters and return at most 10 rows of type `product` or `brand`.

Public sort values: `cheapest`, `newest`, `best_selling`, `rating`. `best_selling` uses the cached id list rebuilt by the scheduler, not a column on `products`.

Seeded dictionaries: allergens `nuts`, `lactose`, `gluten`, `sesame`, `soy`; dietary tags `keto`, `vegan`, `gluten_free`, `sugar_free`, `high_protein`, `diabetic_friendly`.

### Inventory

```text
available = qty_on_hand - qty_reserved
```

only on batches whose `expires_on` is today or later in Cairo. A batch is unique on `(product_variant_id, lot_code)` and stores `unit_cost_piasters` for profit reports.

`reserve` locks candidate batches `FOR UPDATE` in expiry order and conditionally increments `qty_reserved`. Each take becomes an `order_allocations` row in state `reserved` and a `stock_movements` row of type `reserved`. If the line cannot be filled, the transaction throws `stock_unavailable` and rolls back.

`commit` subtracts the allocation from both `qty_on_hand` and `qty_reserved`, sets the allocation to `committed`, and writes `outbound`. `release` returns reserved quantity to available, or returns committed quantity to `qty_on_hand`, sets the allocation to `released`, and writes `released`.

Manual movement types are `inbound`, `damaged`, and `adjustment`. The daily expiry command writes `expired` and zeroes `qty_on_hand` when `qty_reserved` is 0 and leftover quantity remains.

A stocktake session is `open`, then `posted`. Posting writes an `adjustment` movement for `counted_qty - system_qty` per line.

Admin notifications are `low_stock`, `expiry_30`, `expiry_60`, and `expiry_90`, deduped per subject and alert day. Mail is sent when mail is configured. Mailpit catches that mail locally.

Adding a cart line does not reserve stock. Reservation happens only inside order placement.

### Shipping

Twenty-seven Egyptian governorates are seeded. Areas start empty until an admin adds them. A rate is either an area rate or a governorate fallback (`area_id` null). Unique indexes keep one rate per area and one fallback per governorate.

`ShippingGateway.quote` prefers the area rate, then the governorate fallback. If `store_settings.free_shipping_threshold_piasters` is set and the merchandise subtotal reaches it, the fee becomes 0. The quote also returns ETA day bounds and the piasters still needed for free shipping. A missing rate is a 422 on the address, not a silent zero.

A `free_shipping` coupon zeros the fee after this quote. It does not change the rate table.

### Cart

A cart token is 64 hex characters from 32 random bytes. `expires_at` is 30 days from the last touch. An expired or unknown token is 404. Lines are unique per `(cart, variant)`. Quantity changes merge into the existing line. The cart may store one `coupon_code`. A second distinct code returns `coupon_limit`. Applying a coupon validates it. It does not consume a redemption. Consumption happens in `POST /orders`.

### Marketing

One coupon per order. Types:

| Type | Effect |
|---|---|
| `percent` | `percent_bp` of the eligible line subtotal, then optional `max_discount_piasters` |
| `fixed` | `value_piasters`, capped at the eligible subtotal |
| `free_shipping` | Shipping fee becomes 0. The waived fee is stored as `coupon_discount_piasters` on the order |

The coupon must be active, inside its UTC window, and the merchandise subtotal must reach `min_subtotal_piasters`. Optional `usage_limit` and `usage_limit_per_customer` (customer id or guest mobile) are enforced when the order is placed. Scopes are `include` or `exclude` against a product, category, or brand. A percent or fixed coupon that matches nothing eligible returns `coupon_invalid`. `combinable_with_flash` and the flash sale's `allow_coupons` decide whether a flash price and a coupon may stack. A refusal is `coupon_not_combinable`.

Discount piasters are spread across eligible lines so the line snapshots sum to the order discount.

A flash sale is `draft`, `scheduled`, `active`, or `ended`. Times are sent with a Cairo offset and stored in UTC. Each item points at one variant and discounts by a sale price or by `percent_bp`. It has `qty_allocated`, `qty_sold`, `qty_reserved`, optional `max_per_customer`, and `sold_out_behavior` of `revert_price` or `show_sold_out`. On a real purchase, `show_sold_out` with insufficient remaining quantity throws `flash_limit`. Otherwise an exhausted item reverts to the catalog price. Reservation of flash quantity uses a conditional update on `qty_allocated - qty_sold - qty_reserved` in the same transaction as the batch reservation. An admin stop sets `stopped_at` and status `ended`. The next cart read prices without that sale.

Banners are an image, bilingual alt text, optional link, sort order, and an optional active window.

Redemptions are `reserved`, then `consumed` when payment commits, or `released` when the order fails, expires, or is cancelled.

### Orders and payments

An order freezes the commercial facts so later catalog edits do not rewrite history:

- Address columns plus `address_snapshot` (governorate and area names, recipient name, mobile)
- Line snapshots: SKU, bilingual product and variant names, quantities, base price, sale price, flash discount, coupon discount, line total, optional `flash_sale_item_id`
- Header totals: merchandise subtotal, flash discount, coupon discount, coupon id and code, shipping fee, `total_piasters`

`total_piasters` is merchandise minus the coupon's product discount, plus shipping. A free-shipping coupon stores the waived fee as the coupon discount and sets shipping to 0, so the total is the merchandise subtotal. Flash discount is already inside the sale unit price, so it is not subtracted again.

Order status:

```text
pending_payment ──webhook ok──► confirmed ──► being_prepared ──► out_for_delivery ──► delivered
        │                           │                │                                    │
        │ fail / timeout            └──── cancel ────┘                                    │
        ▼                                                                                ▼
 payment_failed                                                              return_requested
                                                                                    │
                                                                         approved → returned
                                                                         rejected → delivered
```

COD placement skips `pending_payment` and inserts `confirmed` with payment status `cod_pending`, and it commits stock and promotions in the same transaction. Paymob placement inserts `pending_payment` / `pending`, leaves allocations `reserved`, and sets `reservation_expires_at` to now plus `reservation_minutes` (seeded default 15).

Customer or guest cancellation is allowed only from `confirmed` or `being_prepared`. `out_for_delivery` and later cannot be cancelled by the buyer. Cancellation releases stock and promotions. A still-pending COD payment becomes `unpaid`. A collected COD or a paid card payment becomes `refund_pending`. A paid Paymob order then calls the Paymob refund API. An approved `return_requests` row of type `cancellation` is written immediately.

A return is allowed only from `delivered`, only when the client sends an unopened acknowledgement, and only before `delivered_at + return_window_hours` (seeded default 48). Otherwise the codes are `invalid_status_transition`, `opened_not_returnable`, or `return_window_closed`. The order moves to `return_requested`. An admin decision moves it to `returned` (stock released, Paymob refund if the payment was `paid`) or back to `delivered`.

Admin transitions that are not in the map return 409 `invalid_status_transition`. Every accepted change appends `order_status_histories`. Internal notes go to `order_notes` and do not change status. `tracking_number` is a separate patch. COD collection (`payments.view`) sets the payment to collected. It does not move the fulfillment status.

`idempotency_keys` stores actor type (`customer` or `guest`), actor key (customer id or cart token), the client key, a SHA-256 of the body, and the response. The same actor, key, and body replay the stored response. The same key with a different body returns 409 `idempotency_conflict`.

### Content and settings

`store_settings` is a single row, primary key 1. It holds bilingual store name, currency `EGP`, phone, email, WhatsApp number, free-shipping threshold, reservation minutes, return window hours, `cod_enabled`, `paymob_enabled`, and `tax_rate_bp`. Checkout rejects COD or Paymob when the matching flag is off.

Pages are exactly the keys `about`, `returns`, `shipping`, and `contact`. FAQs are an ordered bilingual list. Public contact returns the phone, email, and a `https://wa.me/{number}` link. That is not the WhatsApp Business API.

---

## 6. Checkout sequence

`PlaceOrder` is the only writer that is allowed to make stock, price, and promotions agree.

1. Resolve the idempotency replay, or continue.
2. Reject an unknown payment method, or a method disabled in `store_settings`.
3. Open a transaction. Lock the cart row.
4. Reject an empty cart, an inactive variant, or a product that is not `active`.
5. Resolve the address from a saved `address_id` or from the request body. Name and mobile are required. Mobile must match `^01\d{9}$`. Paymob requires an email.
6. Snapshot each variant through `CatalogGateway`.
7. Bind the coupon (explicit `coupon_code`, otherwise the code already on the cart). Two different codes are `coupon_limit`.
8. `MarketingGateway.priceLines` applies the active flash price and the coupon.
9. Quote shipping on the merchandise subtotal (sum of sale unit price times quantity). Apply the free-shipping coupon after the quote.
10. Lock `store_settings` row 1 and allocate the next `HT-` number.
11. Insert the order and one line per cart item, copying names and prices onto the line.
12. `InventoryGateway.reserve` each line (nearest expiry first).
13. `reservePromotions` for the flash quantities and the coupon redemption.
14. If the method is COD, `commit` stock and `commitPromotions` immediately. Status is `confirmed`.
15. Insert the `payments` row (`cod` / `cod_pending`, or `paymob` / `pending`).
16. Delete the cart lines.
17. Commit the transaction.
18. For Paymob, after the commit, request the iframe. If Paymob cannot start the payment, a second transaction releases stock and promotions and sets the order to `payment_failed`.
19. Store the idempotency response and return 201 with `number`, statuses, `total_piasters`, and, for Paymob, `payment.iframe_url`.

The iframe call is outside the first transaction on purpose. Holding row locks across an HTTP call to Paymob would stall stock for everyone else.

### Paymob

`PaymobClient` uses the classic Accept sequence:

1. `POST /api/auth/tokens` with the API key. The token is cached as `paymob:auth-token` for 50 minutes.
2. `POST /api/ecommerce/orders` with `amount_cents` equal to `total_piasters`, currency `EGP`, and `merchant_order_id` set to the human order number. The returned Paymob order id is stored on `payments.paymob_order_id`.
3. `POST /api/acceptance/payment_keys` with billing data from the address snapshot. The phone is converted to `+20`. Expiration is `reservation_minutes * 60` seconds.
4. The iframe URL is `{base}/api/acceptance/iframes/{iframe_id}?payment_token={token}`.

The webhook is `POST /api/v1/payments/paymob/webhook`. `PaymobHmac` checks HMAC-SHA512 with `hash_equals`. A bad signature returns 401 and writes nothing.

Inside a transaction the handler locks the payment by `paymob_order_id`, then the order:

- If the order is already `confirmed`, the payment is already `review`, or the order is not `pending_payment`, it returns 200 and does nothing. Paymob retries are safe.
- A `pending` callback is stored and ignored.
- Success with `amount_cents` different from `total_piasters`, or currency other than `EGP`, releases stock and promotions and sets payment status to `review`.
- Success with a matching amount commits stock and promotions, sets the order to `confirmed` / `paid`, and appends a status history row from `pending_payment`.
- Failure releases stock and promotions and sets `payment_failed` / `failed`.

A database error is left to surface as 500 so Paymob retries.

`reservations:release` runs every minute. It locks each `pending_payment` order whose `reservation_expires_at` is in the past, releases stock and promotions, and sets `payment_failed`. A webhook that already confirmed the order loses the race because the status is no longer `pending_payment`.

Refunds from cancellation or an approved return call Paymob when the payment method is Paymob and the local status is paid or moving to `refund_pending`. The local status is updated even when the remote refund call does not complete; operations then see `refund_pending` rather than a silent success.

---

## 7. API map

All paths below are relative to `/api/v1`. Field-level schemas stay in the OpenAPI files. This map is the surface the design has to keep stable.

### Public and customer

| Area | Methods and paths | Gate |
|---|---|---|
| Health | `GET /health` | none |
| Catalog | `GET /categories`, `/brands`, `/products`, `/products/{id}` | none |
| Search | `GET /search/suggestions` | throttle |
| Shipping | `GET /governorates` | none |
| Cart | `POST /cart`, `GET /cart`, `POST /cart/items`, `PATCH /cart/items/{id}`, `DELETE /cart/items/{id}`, `POST /cart/shipping-quote`, `POST /cart/coupon`, `DELETE /cart/coupon` | `X-Cart-Token` after create |
| Marketing read | `GET /flash-sales/today`, `GET /banners` | none |
| Content | `GET /pages/{about\|returns\|shipping\|contact}`, `GET /faqs`, `GET /contact` | none |
| Checkout | `POST /orders` | cart token, idempotency key, throttle |
| Guest aftercare | `GET /orders/track`, `POST /orders/{number}/cancellations` | order number + mobile |
| Auth | `POST /auth/register`, `/auth/login`, `/auth/google`, `/auth/forgot-password`, `/auth/reset-password` | throttle on the first three |
| Customer | `POST /auth/logout`, `GET\|PATCH /customer/me`, address CRUD, `GET /customer/orders`, `GET /customer/orders/{number}`, cancel, return | `auth:customer` + ability `customer` |
| Paymob | `POST /payments/paymob/webhook` | HMAC, not a bearer token |

Product list filters combine: `category_id`, `brand_id`, `dietary_tag_ids[]`, `exclude_allergen_ids[]`, `price_min_piasters`, `price_max_piasters`, `q`, `sort`, page.

### Admin

| Permission | Surface |
|---|---|
| none beyond `auth:admin` + ability `admin` | `POST /admin/auth/login`, logout, `GET /admin/me` |
| `catalog.manage` | Categories, brands, allergen and dietary-tag dictionaries, products, images, variants, spreadsheet import and export |
| `inventory.manage` | Batches, movements, notifications, stocktake open / lines / post |
| `orders.manage` | Order list and detail, status, tracking, notes, return decision, HTML invoice, HTML waybill, customer list and detail |
| `payments.view` | `PATCH /admin/orders/{number}/cod-collected` |
| `settings.manage` | Areas, shipping rates, store settings |
| `marketing.manage` | Coupons (including duplicate and report), flash sales (including stop and report), banners |
| `content.manage` | Pages and FAQs |
| `reports.view` | Overview (`today`, `week`, `month`), sales, expiry, shipping-and-returns, sales export |

Customer admin reads are under `orders.manage`: name, mobile, email, order count, order total, then addresses and order numbers on the detail route.

Sales figures count orders in `confirmed`, `being_prepared`, `out_for_delivery`, `delivered`, `return_requested`, `returned`, and `refunded`. Profit is those sales minus the sum of `unit_cost_piasters` on committed allocations. Expiry report lists batches with `qty_on_hand > 0` expiring within 90 Cairo days. Overview is cached for 60 seconds. There is no visitor counter on flash sales.

Import accepts a spreadsheet upload. A bad row does not roll back a good row. After accepted rows, catalog cache version is bumped. Export uses the same permission as catalog management.

Invoice and waybill render from the order snapshot, not from the live catalog. The invoice prints `tax_rate_bp` as a percentage and does not add it to the total.

---

## 8. Cache, queue, and schedule

Cache keys are hints. MySQL is the authority for stock and for the price written onto an order. Product list pages are cached for 10 minutes under a key that includes `catalog:version`, so a write can invalidate every list by incrementing the version. Cards attach live available quantity after the cache read, so a cached page cannot sell a quantity the batches no longer have. The cached page can still be a few minutes stale on names and prices until the version bumps. Checkout never reads that cache for the price it charges. It calls `variantSnapshot` and `priceLines` inside the transaction.

| Key | TTL | Invalidation |
|---|---|---|
| `catalog:version` | until bumped | Catalog writes and a successful import |
| `catalog:categories`, `catalog:brands`, `catalog:allergens`, `catalog:dietary-tags` | 24 h | Category and brand writes forget their keys; version bump forgets categories and brands |
| `catalog:products:v{version}:…` | 10 min | Dies with the version, or by TTL |
| `catalog:best-selling` | until replaced | `catalog:rebuild-best-selling` every 15 minutes |
| `shipping:rate:{governorate}:{area}` | 24 h | Rate update. Missing area is `0` |
| `store:public` | 24 h | Settings update |
| `content:page:{key}`, `content:faqs`, `content:contact` | 24 h | Page, FAQ, or settings write |
| `marketing:*` for today's flash sales and active banners | short read cache | Sale or banner write, and the status sync command |
| `reports:overview:{period}` | 60 s | TTL only |
| `paymob:auth-token` | 50 min | TTL |
| Rate-limit counters | one minute | TTL |

`catalog:best-selling` is an ordered list of product ids from quantities on orders in `confirmed`, `being_prepared`, `out_for_delivery`, and `delivered`.

Schedule in `routes/console.php`:

| Command | When | Effect |
|---|---|---|
| `reservations:release` | every minute | Expire unpaid Paymob holds |
| `flash-sales:sync-status` | every minute | Move sales between `scheduled`, `active`, and `ended` from their UTC window |
| `catalog:rebuild-best-selling` | every 15 minutes | Replace the best-seller id list |
| `inventory:expire-batches` | 00:10 Africa/Cairo | Write `expired` and zero on-hand when nothing is reserved |
| `inventory:alerts` | 08:00 Africa/Cairo | Low stock and 30/60/90-day expiry notifications, plus mail when configured |

Product import is a queued job (`ImportProducts`) so a large sheet does not hold the HTTP worker. The queue table is the Laravel `jobs` table. Failed jobs retry up to three times with a 120-second timeout.

---

## 9. Security and operational boundaries

- Customer tokens and admin tokens are different abilities on different providers. A customer token cannot call `/admin` even if someone copies the permission middleware poorly, because the guard and the ability both have to match.
- Guest tracking and guest cancellation compare the mobile on the order (guest mobile, or the customer's mobile) and return 404 on a mismatch, so the order number alone is not a lookup key.
- Webhook authentication is HMAC, not a shared bearer token in the admin table. The raw callback is stored on the payment row for audit.
- Idempotency is scoped to the actor. One customer cannot replay another customer's key.
- Stock updates are conditional (`qty_on_hand - qty_reserved >= take`) under row locks. Two checkouts cannot both take the last unit.
- Images are constrained by size and type and stored on the `public` disk. The response `url` is absolute from `APP_URL`.
- Secrets (`PAYMOB_*`, `ADMIN_PASSWORD`, database passwords, `APP_KEY`) stay in the environment. They are not seed data beyond the local default admin password, which operators must change.
- The API does not embed a carrier credential or a project-specific UNC path. Shipping is rows in MySQL.

The HTML invoice and waybill interpolate snapshotted names through Laravel's `e()` helper. They are admin-only documents.

---

## 10. Delivery slices

The MVP is three API slices. A fourth slice is the storefront, specified and not present in this tree.

| Slice | In the codebase now | Still outside |
|---|---|---|
| 1 — sell | Identity, bilingual catalog, batch stock, zone shipping, guest cart, COD and Paymob, cancel and return, HTML invoice and waybill, Redis read cache | — |
| 2 — discounts | One coupon, flash sales with protected quantity, banners, coupon and flash reports on the admin routes | Visitor counts, bulk coupon generation, new-customer targeting, automatic near-expiry discounts |
| 3 — operations | Pages, FAQ, WhatsApp link, stocktake, expiry and low-stock alerts, overview and sales and expiry and shipping reports, spreadsheet import and export, customer admin list | Articles, campaigns, abandoned-cart mail, analytics pixels, purchase orders, a full manual warehouse-issue workflow |
| 4 — storefront | Contract only (`docs/planning/phases/phase-4.md`, `docs/api/CUSTOMER_API_SPEC.md`) | The UI itself. It must not add routes, tables, or pricing rules |

Explicitly deferred product work, and not represented by tables beyond unused rating columns: reviews, wishlist, compare, reorder, loyalty, subscriptions, partial admin roles, and live carrier booking.

Phase acceptance tests exist for slices 1–3. They are the regression net for the flows in this document.

---

## 11. Request paths that matter

### Browse

`GET /products` reads the versioned cache, then overlays `availableQty` and the current flash block. `flash` is `null` when no active item covers the variant. When it is present, the client counts down from `starts_at`, `ends_at`, and `server_now`. The server does not expect the client to decide whether the deal is still valid at checkout. `priceLines` decides again inside the order transaction.

### Cart

`POST /cart` returns the token once. The client sends it back as `X-Cart-Token`. `POST /cart/shipping-quote` needs a governorate and an optional area. The quote is not stored. Checkout quotes again.

### Customer login

A successful login issues a Sanctum token with ability `customer` and merges the guest cart into the customer's cart so lines and the coupon survive authentication.

### Admin fulfillment

The happy path an operator walks is: paid or COD order appears as `confirmed`, then `being_prepared`, then `out_for_delivery` with a tracking number, then `delivered`. COD collection is a separate money action. A return request waits in `return_requested` until a decision.

### Reports

Reports run aggregate queries. They do not listen to domain events and they do not keep their own fact table. A 60-second overview cache is the only concession to repeated dashboard loads. Export reuses the sales query and streams `xlsx` or `pdf`.

---

## 12. As-built gaps and recommendations

These are observations. They are not changes. Nothing in the application was edited to "fix" them.

1. **Module boundaries are softer than the gateway table.** `PlaceOrder` constructs addresses from Identity and Shipping models and reads `StoreSetting` itself. `ReportQuery` joins operational models across Catalog, Inventory, Orders, and Shipping. `CatalogReader` depends on Inventory and Marketing to decorate a card. Recommendation: when the next feature needs cross-module data, add a method on the owning gateway instead of a new Eloquent import. In particular, address resolution and the settings read belong on a narrow port so Orders does not grow a second copy of shipping rules. Do not do that refactor as a drive-by. The checkout transaction is the risky part of the system.

2. **`payments` is owned by the Orders migration, and the `Payment` model lives in Orders.** Payments is a Paymob adapter plus the webhook. That split matches "replacing Paymob should not reshape orders", and it also means there is no Payments persistence module to discover. Recommendation: leave the table where it is. Document new payment columns in the Orders migration. Keep HMAC, iframe, and refund HTTP inside `App\Modules\Payments`.

3. **The TRD describes a service provider per module.** The code uses one `ModuleServiceProvider` that loads eight migration folders, and `routes/api.php` requires route files by name. Recommendation: keep the single loader. A provider per module adds boot order without a second deployable. If a module is extracted later, Payments (webhook) and the notification mailer are the first candidates, because they already sit behind an HTTP or queue boundary. Checkout stays in-process.

4. **Reporting's gateway is a stub.** `ReportingGateway::orders()` returns `Order::query()`. The real reports are `ReportQuery`. Recommendation: either make the controller depend on `ReportQuery` only, or move the report methods onto the gateway so the name matches the rule "reporting reads through its own query object". Do not let report code start calling `InventoryGateway.reserve` or updating orders.

5. **Tests are PHPUnit feature tests.** The TRD names Pest. `composer.json` requires `phpunit/phpunit` and does not require Pest. Recommendation: keep PHPUnit unless the team wants Pest's syntax. New acceptance coverage should extend `Phase1AcceptanceTest`, `Phase2AcceptanceTest`, and `Phase3AcceptanceTest` rather than a second stack.

6. **Mailpit is part of Compose and is not in the TRD service table.** It is the local SMTP catcher for password reset and admin alerts. Recommendation: keep it in local Compose. Do not point production at Mailpit. Production mail stays in the environment's mail config.

7. **`refunded` is counted by sales reports and is not a status `OrderWorkflow` writes.** Cancellation and returns stop at `refund_pending` on the payment. Recommendation: either teach the workflow to set an order or payment status the report already names, after a confirmed Paymob refund, or drop `refunded` from the report's status list so operators are not shown a state the API cannot reach. Until one of those happens, treat `refund_pending` as the operational refund state.

8. **A Paymob amount mismatch leaves the order in `pending_payment` with payment status `review` after stock has been released.** The webhook will not touch it again, because `review` short-circuits. The reservation sweeper also ignores it, because the status is no longer something it selects only when still `pending_payment` — it selects `pending_payment`, so a `review` order is not expired by the sweeper either. It sits until an operator looks. Recommendation: an admin filter or a note on the order when status is `pending_payment` and payment status is `review`, so the row cannot be prepared and shipped. Do not auto-confirm those orders.

9. **Phase 4 must stay a client.** The storefront adds no pricing, no stock rule, and no `/admin` calls. Amounts stay integers in piasters until the screen formats them. Language choice is a client concern. The payload always contains both languages for content fields.

10. **Cache must not become the stock ledger.** Any new "faster catalog" work should keep `availableQty` and `priceLines` on the write path inside the order transaction. Putting sellable quantity only in Redis would oversell after a flush or a missed invalidation.

---

## 13. How to read a change against this design

A change fits the system when:

- Price, coupon eligibility, flash quantity, and batch quantity for a new order still change inside one database transaction.
- Money is an integer number of piasters, and a percent is basis points.
- A new public field that an admin edits has Arabic and English, or it is a customer-typed string and stays one field.
- Stock still allocates the earliest unexpired batch first, and a cart add still does not reserve.
- Paymob is still confirmed only by a valid webhook with a matching amount and currency `EGP`.
- Reports still do not write operational rows.
- The customer contract and the admin contract stay in their own OpenAPI files, under `/api/v1` and `/api/v1/admin`.

A change needs a written decision in the PRD or TRD first when it adds a carrier, a second payment provider, partial admin roles, reviews, or any rule that lets the client compute a total the server will later charge.
