version: 1

# Contract 006: Product master

Spec: docs/specs/specs/006-product-master.md। এক Laravel project, Livewire; আলাদা API নেই।
Data: docs/specs/data-dictionary.md §৩ (Category, Brand, Product, ProductUnit)। RetailerPrice এই build-এ নেই।

## Ownership
| Layer | ফাইল |
|---|---|
| backend | migrations (`categories`, `brands`, `products`, `product_units`), `app/Models/{Category,Brand,Product,ProductUnit}.php`, `app/Domain/Products/*`, `app/Http/Controllers/*` (যদি লাগে), `routes/web.php`, `AuditAction.php`, `AppServiceProvider` morph map, `database/seeders/PermissionSeeder.php` (নতুন key লাগলে), `tests/` |
| frontend | `app/Livewire/Products/*`, `resources/views/products/*`, `resources/views/livewire/products/*`, `lang/{bn,en}/products.php`, `lang/*/validation.php` (attribute), `lang/*/nav.php`, `config/navigation.php` |

## Data
- `categories`: id, parent_id null FK self, name_bn null(100), name_en (100) **unique** (soft-deleted সহ বিবেচনা: unique index শুধু active row-এর জন্য নয়, তাই service-এ যাচাই), sort_order int 0, deleted_at।
- `brands`: id, name(100) unique, deleted_at।
- `products`: data dictionary অনুযায়ী। `sku` unique(50); `avg_cost` decimal(14,4) default 0; `vat_category_id` **plain nullable unsignedBigInteger, FK নেই** (spec 024 যোগ করবে); `min_stock` decimal(14,3); soft deletes। Index: `name_en`, `name_bn`, `category_id`, `brand_id`।
- `product_units`: id, product_id FK, unit_name(30), qty_in_base decimal(14,3) default 1, is_base bool, mrp decimal(14,2), wholesale_price decimal(14,2), barcode null(50) **unique**; unique (`product_id`,`unit_name`)। timestamps সব table-এ।
- Morph map: `product`, `product_unit`, `category`, `brand`।
- AuditAction যোগ: `PRODUCT_CREATED='product.created'`, `PRODUCT_UPDATED='product.updated'`, `PRODUCT_PRICE_CHANGED='product.price_changed'`, `PRODUCT_DEACTIVATED`, `PRODUCT_REACTIVATED`, `PRODUCT_DELETED`, `CATEGORY_CREATED|UPDATED|DELETED`, `BRAND_CREATED|UPDATED|DELETED` (`product.deactivated` ইত্যাদি স্ট্রিং)। `lang/*/audit.php`-এ এগুলোর নাম frontend-এর দায়িত্ব।

## Backend API (PHP) — namespace `App\Domain\Products`
```php
class UnitConverter {                       // কেবল এই একটা helper-এ রূপান্তর
  public function toBase(ProductUnit $u, string|float $qty): string;      // qty * qty_in_base, ৩ দশমিক
  public function fromBase(ProductUnit $u, string|float $baseQty): string;
}
class ProductService {
  public function create(array $data, array $units, ?UploadedFile $image, User $by): Product;
  public function update(Product $p, array $data, array $units, ?UploadedFile $image, bool $removeImage, User $by): Product;
  public function setActive(Product $p, bool $active, User $by): void;
  public function delete(Product $p, User $by): void;   // transaction থাকলে RuleViolation; নইলে soft delete
  public function find(int $id, User $by): Product;     // units সহ; avg_cost শুধু product.view_cost থাকলে
  public function priceHistory(Product $p): Collection; // audit_logs product.price_changed, নতুন আগে
  public function costFor(Product $p, User $by): ?string; // product.view_cost ছাড়া null
}
// $data: sku?, name_en, name_bn?, category_id, brand_id?, vat_category_id?, min_stock, track_expiry, show_on_website, description?, is_active
// $units: array of [id?, unit_name, qty_in_base, is_base, mrp, wholesale_price, barcode?] — ১ থেকে ৩টা
class CategoryService { create/update/delete(Category,User) ; tree(): array }   // নিজের ancestor নিষেধ; পণ্য/সন্তান থাকলে delete নিষেধ
class BrandService    { create/update/delete }                                  // পণ্য থাকলে delete নিষেধ
class ProductLookup { public function search(string $term, int $limit = 20): Collection; } // সক্রিয় পণ্য; barcode exact (সেই unit আগে) → SKU exact → name (bn/en prefix, তারপর contains)
class ProductImageService { store(Product,UploadedFile): string; remove(Product): void }  // public disk `products/{id}/`, 1200px max + 200px thumb (GD), random নাম, JPG/PNG/WebP ≤ 2MB
interface ProductUsage { public function hasTransactions(Product $p): bool; public function unitUsed(ProductUnit $u): bool; } // এখন default impl সবসময় false (container-এ bind); test double দিয়ে যাচাই
```
- `ProductService` create/update এক transaction-এ unit সহ; ঠিক ১টা `is_base` ও তার `qty_in_base=1`; বাকিগুলোর `qty_in_base>1`; unit_name product-এ unique; সর্বোচ্চ ৩; `mrp>0`, `wholesale_price>0`। `wholesale_price>mrp` **সার্ভারে আটকাবে না** (UI confirm করে)।
- যেকোনো unit-এর mrp বা wholesale_price বদলালে **ঠিক ১টা** `product.price_changed` audit (subject=`ProductUnit`, old/new `{mrp,wholesale_price}`) একই transaction-এ; অন্য ক্ষেত্র বদলালে নয়।
- `avg_cost` কোনো form/array থেকে লেখা যায় না (mass-assignment বন্ধ)। `Product::$hidden = ['avg_cost']`; list query `select`-এ avg_cost নেই; cost শুধু `costFor`।
- SKU খালি হলে স্বয়ংক্রিয়: `P` + ৬ অঙ্কের ক্রম (যেমন `P000012`), unique নিশ্চিত।
- Duplicate SKU/barcode: `ValidationException`, বার্তায় সংঘর্ষকারী পণ্যের নাম (`products.errors.barcode_taken` `:name`)।
- Used unit (usage true) মুছতে বা `qty_in_base` বদলাতে নিষেধ; used product delete নিষেধ, deactivate চলে।
- Rule violation: `App\Domain\Products\ProductRuleException` (বার্তা lang key, UI inline দেখায়)।
- প্রতিটা write-এ audit `AuditService::record` একই transaction-এ।

## Routes (auth)
| Method | Path | Name | Permission | Component |
|---|---|---|---|---|
| GET | /products | products.index | product.view | `Products\Index` (D1) |
| GET | /products/create | products.create | product.update | `Products\Form` (D2) |
| GET | /products/{product}/edit | products.edit | product.update | `Products\Form` |
| GET | /products/categories | products.categories | product.update | `Products\Taxonomy` (D4, tab=categories) |
| GET | /products/brands | products.brands | product.update | `Products\Taxonomy` (tab=brands) |
| GET | /products/{product} | products.show | product.view | `Products\Show` (D3) |
`/products/categories` ও `/brands` route `{product}`-এর **আগে** নিবন্ধিত হবে। অননুমোদিত → 403; অজানা id → 404। Livewire প্রতিটা action-এ আবার permission যাচাই। `product.view_cost`: `ProductService::costFor`-এর মাধ্যমেই।

## Frontend
- D1 list: thumbnail, SKU, নাম (ভাষা অনুযায়ী), category, brand, base unit, base unit-এর wholesale ও MRP, status badge, `avg_cost` কলাম **শুধু** `product.view_cost`, stock কলাম placeholder "—"; search (নাম/SKU/barcode), filter (category, brand, সক্রিয়, expiry-tracked), density, pagination (২০)।
- D2 form: নাম (en/bn), SKU (খালি = অটো), category, brand, base unit (নাম, MRP, wholesale, barcode), "বড় unit যোগ করুন" (সর্বোচ্চ ২টি বাড়তি: নাম, base-এ পরিমাণ, MRP, wholesale, barcode), VAT category picker **লুকানো** (tax_mode off), min stock, track expiry, show on website, ছবি (preview, সরান), বিবরণ, active। wholesale>mrp হলে হলুদ সতর্কতা chip ও সংরক্ষণে confirm। `Ctrl+S` সংরক্ষণ। `avg_cost` কোনো ক্ষেত্র নেই।
- D3 show: তথ্য, unit ও দাম, দামের ইতিহাস (কে, কখন, আগে/পরে), cost block শুধু `product.view_cost`।
- D4: দুই tab (ক্যাটেগরি, ব্র্যান্ড), search, পাশের panel-এ যোগ/সম্পাদনা, parent picker, sort order, মোছা (ব্যবহারে থাকলে error)।
- Nav: `product` item url `/products`; Livewire public property-তে `avg_cost` থাকবে না (Product model পুরোটা public property করবেন না; id ও scalar রাখুন)।
- Lang: `lang/{bn,en}/products.php` parity; validation attribute নাম।

## Error format
Validation: Livewire inline (বাংলা)। Rule exception: inline বা toast। 403/404 view। JSON চাইলে `{message}`।

## Changelog
- v1: initial
