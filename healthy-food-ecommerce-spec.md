# Online Store for Packaged Healthy Food Products

> Requirements document for the Developer: project idea, User Stories, and Admin Dashboard components

---

## Part 1: Project Idea

**Scope:** An online store for **packaged and manufactured** healthy food products (grains, nuts, snacks, beverages, oils, sugar alternatives, dietary supplements, Keto / Gluten-free / Vegan products, etc.).

**Out of scope:** Fresh food, fruits and vegetables, and cooked meals.

This means the system needs things that don't exist in a regular store:

- Expiry dates and batches (Batch / Lot).
- Nutrition data, ingredients, and allergen information.
- Filters by dietary preference.
- No returns on opened products.

---

## Part 2: User Stories

### Epic 1: Browsing and Search (Customer)

| # | User Story | Brief Acceptance Criteria | Priority |
|---|---|---|---|
| 1.1 | As a customer, I want to browse products by category (snacks, grains, beverages...) so I can quickly find what I'm looking for | Main and sub-categories, a page for each category | MVP |
| 1.2 | As a customer, I want to filter by dietary preference (Keto, Vegan, Gluten-Free, Sugar-Free, High-Protein, Diabetic-Friendly) | Multiple filters that can be combined | MVP |
| 1.3 | As a customer with allergies, I want to exclude products that contain certain ingredients (nuts, lactose, gluten, sesame, soy) | "Does not contain" filter | MVP |
| 1.4 | As a customer, I want to search by name, brand, or ingredient, and see suggestions as I type | Autocomplete, typo tolerance, and search in both Arabic and English | MVP |
| 1.5 | As a customer, I want to filter by brand, price, and rating | Filters + sorting (cheapest, newest, best-selling) | MVP |
| 1.6 | As a customer, I want to compare two or three products (calories, protein, sugar) | Comparison page | Phase 2 |

### Epic 2: Product Page

| # | User Story | Acceptance Criteria | Priority |
|---|---|---|---|
| 2.1 | As a customer, I want to see the Nutrition Facts table per 100 g and per serving | Table: calories, protein, carbs, sugar, fat, fiber, sodium | MVP |
| 2.2 | As a customer, I want to see the ingredients and allergens clearly | Ingredients section + allergen Badges | MVP |
| 2.3 | As a customer, I want to know the expiry date before I buy | Show the nearest expiry date or "shelf life of at least X months" | MVP |
| 2.4 | As a customer, I want to see storage instructions, country of origin, manufacturer, and certifications (ISO, Organic, food safety authority license) | Fixed fields on the page | MVP |
| 2.5 | As a customer, I want to choose the size or package (250 g / 500 g / 1 kg) | Variants, each with its own price and stock | MVP |
| 2.6 | As a customer, I want to read reviews and photos from customers who actually bought the product | Reviews only from buyers (Verified Purchase) | Phase 2 |
| 2.7 | As a customer, I want to click "Notify me when available" if the product is out of stock | Email / SMS / WhatsApp notification | Phase 2 |

### Epic 3: Cart and Checkout

| # | User Story | Acceptance Criteria | Priority |
|---|---|---|---|
| 3.1 | As a customer, I want to add, edit, and remove items in the cart and see the total | The cart stays saved even if I'm not logged in | MVP |
| 3.2 | As a customer, I want to buy as a Guest without mandatory registration | Quick Checkout with name, mobile number, and address | MVP |
| 3.3 | As a customer, I want to choose my governorate and area so the shipping price and duration are shown | Shipping fees by governorate | MVP |
| 3.4 | As a customer, I want to pay with cash on delivery, card, Fawry, Vodafone Cash, or InstaPay | Payment gateway (Paymob / Fawry ...) + COD | MVP |
| 3.5 | As a customer, I want to enter a discount code | Validate expiry and minimum order value | MVP |
| 3.6 | As a customer, I want to see the free shipping threshold ("150 EGP left for free shipping") | Progress bar in the cart | Phase 2 |
| 3.7 | As a customer, I want to verify my mobile number with an OTP before confirming a COD order | Reduce fake orders | Phase 2 |

### Epic 4: Customer Account and Orders

| # | User Story | Priority |
|---|---|---|
| 4.1 | As a customer, I want to sign up with email / mobile / Google and save multiple addresses | MVP |
| 4.2 | As a customer, I want to track my order status (confirmed, being prepared, out for delivery, delivered) with a tracking number | MVP |
| 4.3 | As a customer, I want to reorder a previous order with one click (Reorder) | Phase 2 |
| 4.4 | As a customer, I want to request a cancellation or return according to the policy (opened products are non-returnable) | MVP |
| 4.5 | As a customer, I want a Wishlist | Phase 2 |
| 4.6 | As a customer, I want to subscribe to periodic delivery of a specific product (e.g., every month) at a discount | Phase 3 |
| 4.7 | As a customer, I want to earn loyalty points and redeem them for a discount | Phase 3 |

### Epic 5: Trust and Content

| # | User Story | Priority |
|---|---|---|
| 5.1 | As a customer, I want these pages: About Us, Return Policy, Shipping Policy, FAQ, Contact Us | MVP |
| 5.2 | As a customer, I want nutrition articles, tips, and recipes that use the store's products | Phase 2 |
| 5.3 | As a customer, I want a WhatsApp chat to contact support | MVP |

### Epic 6: Admin (Management)

| # | User Story | Priority |
|---|---|---|
| 6.1 | As an admin, I want to add, edit, and hide products (name, description, images, price, nutrition facts, ingredients, allergens, dietary tags) | MVP |
| 6.2 | As an admin, I want to bulk upload products from Excel / CSV | MVP |
| 6.3 | As an admin, I want to manage inventory by batch and expiry date, and receive alerts 30 / 60 / 90 days before expiry | MVP |
| 6.4 | As an admin, I want the system to dispatch stock using FEFO (First Expired, First Out) | Phase 2 |
| 6.5 | As an admin, I want to apply automatic discounts to products nearing expiry | Phase 2 |
| 6.6 | As an admin, I want to manage orders, change their status, and print shipping waybills and invoices | MVP |
| 6.7 | As an admin, I want to integrate the store with shipping companies (Bosta / Aramex / Mylerz ...) | Phase 2 |
| 6.8 | As an admin, I want to manage coupons, promotions, and banners | MVP |
| 6.9 | As an admin, I want reports on sales, profits, and best-selling products | MVP |
| 6.10 | As an admin, I want to add users with different permissions (manager, warehouse staff, customer service, accountant) | Phase 2 |

---

## Part 3: Admin Dashboard Components

### 1. Overview (Home)

- Sales for today / this week / this month, number of orders, and average order value (AOV).
- Orders that need action (new, pending, late).
- Sales chart.
- Alerts: low stock, products nearing expiry.
- Top 5 best-selling products.

### 2. Orders

- List with filters (status, date, governorate, payment method).
- Order details and status changes.
- Print invoice and shipping waybill.
- Cancellations, returns, and refunds.
- Internal notes and change log.

### 3. Products

- Add and edit with food-specific fields:
  - Nutrition facts, ingredients, allergens.
  - Dietary tags, certifications, regulatory authority license number.
  - Storage instructions, country of origin, weight.
- Variants (sizes and flavors) and multiple images.
- Categories, brands, and tags.
- Bulk import and export.

### 4. Inventory

- Quantity per SKU.
- **Batches and expiry dates** (the most important feature in your field).
- Reorder thresholds and out-of-stock alerts.
- Stock movements (incoming, outgoing, damaged, expired).
- Stocktaking and adjustments.

### 5. Suppliers and Purchasing (Suppliers)

- Supplier and company details.
- Purchase orders and goods receipt.
- Cost prices for calculating profit margin.

### 6. Customers

- Customer list and order history.
- Segments (VIP, new customers, lapsed customers).
- Blacklist for fake orders or rejected COD orders.

### 7. Marketing

- Coupons, promotions, and Bundles.
- Banners and sliders.
- Email / SMS / WhatsApp campaigns.
- Abandoned Cart Recovery.
- Facebook Pixel and Google Analytics integration.
- SEO for each product and category.

### 8. Shipping

- Zones and prices by governorate.
- Shipping companies and shipment tracking.
- Free shipping threshold.
- Tracking returned shipments and COD collection.

### 9. Payments

- Transactions and their status.
- Settlement of COD amounts with the shipping company.
- Refunds.

### 10. Content

- Static pages, blog, and FAQ.
- Reviews (approve / reject).

### 11. Reports

- Sales, profits, products, and customers.
- Expiry and damaged goods report.
- Shipping and returns report.
- Export to Excel / PDF.

### 12. Settings and Users

- Store details, currency, and taxes.
- Roles, permissions, and activity log.
- Email and notification templates.
- Backups.

---

## Part 4: Tips Before Handing Over to the Developer

1. **Split into phases:** MVP first (browsing, product page, cart, payment, orders, product and inventory management), then the rest.
2. **Your project's key differentiator** is expiry and batch management plus allergen and dietary filters, so make sure they're built into the database design from the start.
3. **Legal side:** Confirm the licensing requirements and food label information according to the Egyptian Food Safety Authority.
4. **Agree with the Developer on:** the platform (Shopify / WooCommerce / Custom), languages (Arabic + English with RTL), payment gateways, and shipping companies.

---

# Coupons and Flash Sales: User Stories and Admin Requirements

## Part 1: Coupons

### User Stories

| # | User Story | Acceptance Criteria | Priority |
|---|---|---|---|
| C1 | As an admin, I want to create a coupon with a code (manual or auto-generated) | Code is unique and case-insensitive | MVP |
| C2 | As an admin, I want to set the discount type: percentage %, fixed amount, or free shipping | If percentage, there is a **maximum discount cap** (e.g., 20% up to 100 EGP) | MVP |
| C3 | As an admin, I want to set a start and end date for the coupon | The coupon activates and deactivates automatically | MVP |
| C4 | As an admin, I want to set a minimum order value | Clear message to the customer if the order is below it | MVP |
| C5 | As an admin, I want to set the total number of uses and the number of uses per customer | Example: 500 total uses, once per customer | MVP |
| C6 | As an admin, I want to apply the coupon to specific products, categories, or brands, or exclude them | Include / Exclude selection | MVP |
| C7 | As an admin, I want to limit the coupon to new customers only or to a specific segment (e.g., VIP) | Check the customer's order history | Phase 2 |
| C8 | As an admin, I want to decide whether the coupon can be combined with other discounts (Flash Sale) or not | "Cannot be combined with promotions" option | MVP |
| C9 | As an admin, I want to disable, enable, or duplicate (Duplicate) a coupon | Active/Inactive button and Duplicate | MVP |
| C10 | As an admin, I want to see a performance report for each coupon | Number of uses, total discount given, total sales generated | MVP |
| C11 | As an admin, I want to create bulk coupons to send to different customers, each with a unique code | Create 100 codes at once + Excel export | Phase 2 |

### Coupon Creation Screen (Fields)

- Code and internal description.
- Discount type and value, and maximum discount cap.
- Minimum order value.
- Start and end date.
- Total usage limit and per-customer limit.
- Scope: all products / categories / products / brands (with exclusions).
- Target audience: everyone / new customers / segment.
- Whether it can be combined with other promotions.
- Status: Active / Inactive.

### Rules the Developer Must Implement

1. The coupon is validated **on the server**, not only in the UI.
2. Coupon usage is recorded when the order is **confirmed**, and if the order is cancelled, the usage is returned.
3. If only one coupon is allowed per order, define that explicitly.
4. The discount applies to prices after the Flash Sale discount (if combining is allowed).

---

## Part 2: Flash Sales

### User Stories

| # | User Story | Acceptance Criteria | Priority |
|---|---|---|---|
| F1 | As an admin, I want to create a Flash Sale with a name, banner, and a specific duration (start and end to the hour and minute) | Starts and ends automatically with no manual intervention | MVP |
| F2 | As an admin, I want to add products to the sale and set a sale price or discount percentage for each product (or Variant) | The original price appears struck through next to the sale price | MVP |
| F3 | As an admin, I want to set a **limited quantity** for each product in the sale | When the quantity runs out, the regular price returns or "Sold out" is shown | MVP |
| F4 | As an admin, I want to set a maximum purchase limit per customer (e.g., 3 items) | Validation in the cart and Checkout | MVP |
| F5 | As an admin, I want a Countdown timer shown to the customer on the home page and product page | Updates based on server time | MVP |
| F6 | As an admin, I want to schedule future sales in advance | List: upcoming / active / ended | MVP |
| F7 | As an admin, I want to add products quickly by category or brand instead of one by one | Bulk selection + a uniform discount percentage | Phase 2 |
| F8 | As an admin, I want to automatically discount products nearing expiry and add them to a sale | Linked to the expiry report (Story 6.5) | Phase 2 |
| F9 | As an admin, I want to see sale performance in real time | Sales, remaining quantity, number of visitors | MVP |
| F10 | As an admin, I want to end or pause the sale manually at any time | Immediate Stop button | MVP |
| F11 | As a customer, I want a "Today's Deals" page that shows all active Flash Sales | Dedicated page + Badge on the product card | MVP |
| F12 | As a customer, I want a reminder before the sale starts | "Remind me" by email/WhatsApp | Phase 3 |

### Flash Sale Creation Screen (Fields)

- Sale name, banner, and description.
- Start and end date and time.
- Products table: product/Variant, original price, sale price, allocated quantity, maximum per customer.
- Whether coupons are allowed with it.
- Status: Draft / Scheduled / Active / Ended.

### Important Technical Rules for the Developer

1. **Concurrency:** If thousands of customers buy at the same moment, quantity reservation must be done safely (Atomic update) to prevent overselling.
2. **Timing:** All calculations use server time (Africa/Cairo), not the customer's device.
3. **Cart reservation:** Decide whether a product at the sale price is reserved for a set time (e.g., 10 minutes) or until payment.
4. **Prices:** Store the sale price in the order (Snapshot) so reports and returns remain accurate.
5. **Inventory and batches:** The quantity allocated to the sale must be validated against actual stock and dispatched using FEFO.
6. **Cache:** If pages are cached, the price and countdown must refresh when the sale starts and ends.

---

## Part 3: Discount Priority Order

Agree with the Developer on a fixed order for applying discounts:

1. Base product price.
2. Product discount / Flash Sale.
3. Discount coupon (if combining is allowed).
4. Shipping fees (accounting for free shipping).

---

## Part 4: Where They Appear in the Dashboard

The **Marketing** section is divided into:

- **Coupons:** list + create + reports.
- **Flash Sales:** list (upcoming / active / ended) + create + real-time report.
- **Banners and Campaigns** (as is).

If you like, I can add this part to the main md file, create a separate file for it, or draw a Wireframe for the coupon and Flash Sale creation screens.
