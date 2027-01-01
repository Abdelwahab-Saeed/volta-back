# Volta backend

Laravel 12 / PHP 8.4 API for the Volta store (frontend: the separate `volta-app` repo) plus a Blade admin dashboard.
Read `docs/offers-and-money.md` for the full history and reasoning behind money, offers and checkout.

## Commands
- Setup: `composer install && cp .env.example .env && php artisan key:generate`
- Tests: `php artisan test` (SQLite in memory, no MySQL needed). All tests must pass before pushing.
- Dev data: `php artisan migrate:fresh --seed` (includes offers of every type)

## Rules that are easy to break
- **Money is integer piasters** everywhere in the DB and PHP (`MoneyCast`). Pounds only at the edges:
  `Money::fromPounds()` on form/API input, `Money::toPounds()` in Resources, `Money::format()` in Blade.
  The API returns pounds. Never store or compute money as float.
- **Offers are bought directly, never through the cart**: `GET /api/offers/{id}/quote` → `POST /api/checkout/offer`
  (`OfferCheckoutController`). `/api/checkout` rejects `offer_id`. Cart-wide discounts are coupons.
  Only two offer types: `bundle` (per-product `offer_product.quantity`) and `buy_x_get_y`.
- **One pricing path**: `OfferPricing` prices offers (page, quote and checkout use it); `OrderPlacer` creates every
  order (stock locking, gifts, idempotency, notifications, Meta). Don't duplicate this logic in controllers.
- **The API sends offers display-ready** (`OfferResource`: localized `display` texts + prices, `purchase` info).
  Offer wording lives in `lang/{ar,en}/offers.php`; the frontend must not hardcode offer types or do offer math.
  A new offer type = backend only (pricing in `Offer`/`OfferPricing`, text in `lang/*/offers.php`, admin form).
- **Online payment (Paymob)**: `PaymentService::settle()` is the only code that marks an order paid, from a signed webhook
  or an inquiry, never from the browser. `orders.payment_status` = the money, `orders.status` = the parcel. Unpaid orders hold
  stock ~30 minutes, then `orders:expire-unpaid` cancels them (needs the `schedule:run` cron). Count sales with
  `Order::confirmed()`. Change a status only through `OrderCanceller`. Refunds are made in Paymob's dashboard, then marked in ours.
- Checkout guards: `expected_total` (409 when prices changed) and `Idempotency-Key` (a retry returns the same order).
- Coupons need no login and have no per-customer limit: one coupon per order, any number of orders. `max_uses` is the total limit.
- Guest cart joins the account cart on login via `POST /api/cart/merge` (larger quantity wins, so repeats are safe).
- **The storefront only shows and sells visible products**: `Product::visible()` in queries, `isSellable()` on a loaded
  model (switched on, not deleted, in a switched-on category that is not deleted). Every public product, wishlist,
  comparison, cart and checkout path goes through them; cart responses use `Cart::loadAvailableItems()`.
- **Display order**: products have an optional `product_order` (like `category_order`), set in the admin list or form.
  Lists use `Product::inDisplayOrder()` (ordered first, smallest first; then newest; then id, so pages are stable).
  `GET /api/products` uses it unless `sort=asc|desc` asks for price. Price sorting and the `min_price`/`max_price`
  filter use the price the customer pays (`Product::FINAL_PRICE_SQL`, same rule as `final_price`), and the response
  carries `price_range` (min/max before the price filter) for the storefront's slider.
- **Nothing is deleted for real**: every model uses `SoftDeletes`, except the cart, wishlist and comparison rows
  (a customer's current picks). A delete keeps the row's uploaded files. Relations an order reads (`Order::user()`,
  `Order::offer()`, `OrderItem::product()`) use `withTrashed()`. `coupons.code` and `users.email` are unique only among
  rows that are not deleted, checked by validation (`Rule::unique(...)->withoutTrashed()`), not by the database.
- **Images are uploaded only through `ImageUploader`** (`App\Services\ImageUploader`, built on `spatie/image`): it stores
  a WebP shrunk to fit 1920px (GIF/SVG kept as-is) and returns the relative path the image columns hold. Admin
  controllers use `ManagesUploads::replaceUpload()`. Never call `->store()` on an image directly.
  `php artisan images:convert-webp [--dry-run]` converts files uploaded before this (originals kept, CSV log in `storage/logs`).
- **Meta tracking must never break a request**: all calls go through `MetaService::send()` (timeout + logged failures).
  Tests block real HTTP (`Http::preventStrayRequests()` in `tests/TestCase.php`); fake what you need.
  Only **Purchase** is sent from the server, with `event_id` = order id (the storefront uses the same `eventID`).
  Don't add server copies of PageView/ViewContent/AddToCart: the Conversions API Gateway set up in Meta already
  copies browser events, and a server copy with a different id is counted twice.
- **Meta catalog feed**: `GET /api/feeds/meta-catalog.xml` (`?lang=en` for English), built live from the DB by
  `Feed\MetaCatalogFeedController`. It lists only `Product::visible()`, and `g:id` = product id, the same value as the
  Pixel's and the server Purchase's `content_ids`: keep them in step. Product links use `META_CATALOG_SITE_URL`.
- **SEO fields** on products, categories and posts: `slug` (`HasSlug` fills it from the English name, else the
  transliterated Arabic one, when left empty) and translatable `meta_title` / `meta_description`. Validation is shared
  through `SeoFields::RULES`; the admin form part is `admin/partials/seo-fields`. The storefront builds URLs as
  `/{type}/{id}-{slug}` and finds records by id only, so changing a slug never breaks a link. Resources send `slug`,
  the meta fields and `updated_at` (the sitemap's `lastmod`). Long texts typed in the admin (descriptions, article
  content) use the storefront's light format (`##` headings, `-` lists, `**bold**`, links), explained by
  `admin/partials/formatting-hint`; don't add a rich-text editor that stores HTML. The editor for these fields is
  `admin/partials/rich-text-editor` (toolbar + preview that only writes that format): pass `'rich' => true` to
  `translatable-field`. Offer descriptions and the About page (`admin/about-page`, settings rows `about_*`,
  `GET /api/about`, left out of `/api/settings`) use it too.
- **Settings** are key/value rows (`settings` table) sent as one object by `GET /api/settings`. The store's contact
  details (`phone`, `whatsapp`, `email`) live there, are required in the admin form and are cleaned by
  `ContactNumber::normalize()` (Arabic digits, spaces, dashes) before validation. They are stored as typed in Egypt
  (`01287484676`); the storefront builds the `tel:` / `wa.me` links. A new setting needs a migration that inserts
  its row only when missing (never overwrite what an admin saved) and a field in `admin/settings/index`.
- The admin dashboard is Arabic-only; API texts follow `Accept-Language` (`SetLocale` middleware).
- Admin UI: Tailwind Play CDN (no build step). The design system (brand colours, Cairo font, `.card`, `.btn-*`,
  `.input`, `.data-table`, `.badge-*`...) lives in `resources/views/admin/partials/head.blade.php`; icons are
  `<x-admin.icon name="..."/>`, plus `<x-admin.order-status>`, `<x-admin.money>`, `<x-admin.empty-state>`.
  Pages set `title`, optional `subtitle` / `actions` / `back`, and the layout draws the header. Destructive actions
  go through `confirmAction(formId, message)`. Nothing may live under `public/admin/` (it would shadow `/admin`).
- Migrations that change data must stop with a clear message on unexpected data instead of guessing,
  and must roll back cleanly. Old money columns are kept as `*_legacy` until a later cleanup migration.

## Deploying
Backend and `volta-app` changes to offers/cart/checkout must be deployed together. Before migrating production:
`php artisan down`, full `mysqldump`, then `php artisan migrate --force`.
Uploads accept up to 10 MB, so the server's `upload_max_filesize` / `post_max_size` must be at least 10M (PHP needs GD
with WebP). To convert existing images: back up `storage/app/public` and the DB, run `php artisan images:convert-webp --dry-run`,
then `php artisan images:convert-webp`.

## Git
Don't push to `main` directly; work on a branch and open a PR.
