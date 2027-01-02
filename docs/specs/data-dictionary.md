# Data Dictionary: Wholesale Sales Management System

উৎস: [docs/PRD.md](../PRD.md) (Draft 3), ২৮টি spec ([MAP.md](MAP.md))। Database: MySQL (shared hosting), engine InnoDB, charset utf8mb4।

## সাধারণ নিয়ম

- **নাম:** table plural snake_case (`invoice_items`), field snake_case ইংরেজি। এই ফাইলে entity-র নাম singular।
- **Primary key:** `id` bigint unsigned auto-increment।
- **টাকা:** `decimal(14,2)`। **Quantity:** `decimal(14,3)`। **শতাংশ:** `decimal(5,2)`।
- **Stock সবসময় base unit-এ।** বড় unit (Carton) বিক্রি বা কেনার সময় `qty × qty_in_base` দিয়ে base unit-এ রূপান্তর।
- **Timestamps:** প্রতিটা entity-তে `created_at`, `updated_at` (নিচের table-এ আলাদা করে লেখা নেই), যেখানে ব্যতিক্রম, সেখানে notes-এ লেখা।
- **কখনো মোছা যায় না (void/reverse):** Invoice, Payment, Purchase, SupplierPayment, CreditNote, SupplierReturn, SalaryPayment, StockMovement, AuditLog। এগুলোতে `deleted_at` নেই।
- **Soft delete (`deleted_at`):** Product, Retailer, Supplier, Staff, Category, Brand, Area, Role।
- **Ledger (বাকির হিসাব) আলাদা table নয়, হিসাব করা হয়:**
  - Retailer balance = `opening_due` + Σ active Invoice.total − Σ active Payment.amount − Σ active CreditNote.total। ধনাত্মক = due, ঋণাত্মক = advance।
  - Supplier balance = `opening_due` + Σ active Purchase.total − Σ active SupplierPayment.amount − Σ active SupplierReturn.total।
- **`created_by` / `voided_by`:** `users.id`-এর reference।

---

## ১. Auth ও Role

### User
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| name | varchar(100) | no | no | — | — | |
| email | varchar(150) | yes | yes | — | — | login |
| phone | varchar(20) | yes | yes | — | — | login বিকল্প |
| password | varchar(255) | no | no | — | — | hash |
| is_super_admin | boolean | no | no | false | — | true হলে সব permission, মোছা বা সীমিত করা যাবে না |
| language | enum(bn,en) | no | no | bn | — | UI ভাষা |
| density | enum(comfort,compact) | no | no | comfort | — | ব্যক্তিগত পছন্দ: আরামদায়ক বা ঘন table (spec 002) |
| is_active | boolean | no | no | true | — | |
| last_login_at | datetime | yes | no | — | — | |
| remember_token | varchar(100) | yes | no | — | — | Laravel standard |
| must_change_password | boolean | no | no | false | — | Admin reset-এর পর true, প্রথম লগইনে বদলাতে বাধ্য (spec 004) |

### Role
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| name | varchar(60) | no | yes | — | — | যেমন Manager |
| is_system | boolean | no | no | false | — | default role, নাম বদলানো যাবে, মোছা যাবে না |
| deleted_at | datetime | yes | no | — | — | |

### Permission
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| key | varchar(80) | no | yes | — | — | `module.action`, যেমন `invoice.void`, `product.view_cost`, `salary.view` |
| module | varchar(40) | no | no | — | — | |
| label_bn | varchar(100) | no | no | — | — | |
| label_en | varchar(100) | no | no | — | — | |

Seed করা, Admin বদলায় না।

### RolePermission
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| role_id | bigint | no | composite pk | — | Role.id | |
| permission_id | bigint | no | composite pk | — | Permission.id | |

### UserRole
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| user_id | bigint | no | composite pk | — | User.id | |
| role_id | bigint | no | composite pk | — | Role.id | |

---

## ২. Retailer

### Area
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| name | varchar(100) | no | yes | — | — | |
| deleted_at | datetime | yes | no | — | — | |

### Retailer
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| code | varchar(20) | no | yes | auto | — | R-000001 |
| shop_name | varchar(150) | no | no | — | — | |
| owner_name | varchar(100) | yes | no | — | — | |
| phone | varchar(20) | no | yes | — | — | |
| address | varchar(255) | yes | no | — | — | |
| bin | varchar(20) | yes | no | — | — | দোকানের BIN, নিবন্ধিত মোডে দেখা যায় |
| area_id | bigint | yes | no | — | Area.id | |
| credit_limit | decimal(14,2) | no | no | 0 | — | পার হলে শুধু warning |
| opening_due | decimal(14,2) | no | no | 0 | — | Excel import থেকে; ঋণাত্মক = advance |
| opening_date | date | yes | no | — | — | |
| bin | varchar(20) | yes | no | — | — | ঐচ্ছিক, শুধু অঙ্ক ৯ থেকে ১৩; VAT registered mode-এ invoice-এ ছাপা (spec 024) |
| is_active | boolean | no | no | true | — | |
| deleted_at | datetime | yes | no | — | — | |

Credit limit বদল AuditLog-এ যাবে।

---

## ৩. Product ও Price

দাম আসে `ProductUnit.wholesale_price` থেকে। Staff বদলালে `Invoice Item.price_source = manual` ও AuditLog।

### Category
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| parent_id | bigint | yes | no | — | Category.id | |
| name_bn | varchar(100) | yes | no | — | — | |
| name_en | varchar(100) | no | yes | — | — | |
| sort_order | int | no | no | 0 | — | |
| deleted_at | datetime | yes | no | — | — | |

### Brand
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| name | varchar(100) | no | yes | — | — | |
| deleted_at | datetime | yes | no | — | — | |

### Product
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| sku | varchar(50) | no | yes | — | — | |
| name_bn | varchar(150) | yes | no | — | — | |
| name_en | varchar(150) | no | no | — | — | |
| category_id | bigint | no | no | — | Category.id | |
| brand_id | bigint | yes | no | — | Brand.id | |
| vat_category_id | bigint | yes | no | — | VatCategory.id | null = VAT নেই |
| avg_cost | decimal(14,4) | no | no | 0 | — | প্রতি base unit, purchase-এ স্বয়ংক্রিয় আপডেট; `product.view_cost` permission ছাড়া দেখানো যাবে না |
| min_stock | decimal(14,3) | no | no | 0 | — | base unit |
| track_expiry | boolean | no | no | false | — | |
| show_on_website | boolean | no | no | true | — | Phase 2 |
| image_path | varchar(255) | yes | no | — | — | |
| description | text | yes | no | — | — | |
| is_active | boolean | no | no | true | — | |
| deleted_at | datetime | yes | no | — | — | |

Current stock এখানে রাখা হয় না, `StockLot.quantity` যোগ করে পাওয়া যায়।

### ProductUnit
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| product_id | bigint | no | no | — | Product.id | |
| unit_name | varchar(30) | no | no | — | — | Piece, Carton |
| qty_in_base | decimal(14,3) | no | no | 1 | — | base unit-এর সংখ্যা; base unit-এর জন্য ১ |
| is_base | boolean | no | no | false | — | প্রতি product-এ ঠিক একটা true |
| mrp | decimal(14,2) | no | no | — | — | |
| wholesale_price | decimal(14,2) | no | no | — | — | default wholesale price |
| barcode | varchar(50) | yes | yes | — | — | |

Unique: (`product_id`, `unit_name`)।

---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| retailer_id | bigint | no | no | — | Retailer.id | |
| product_unit_id | bigint | no | no | — | ProductUnit.id | |
| price | decimal(14,2) | no | no | — | — | |

Unique: (`retailer_id`, `product_unit_id`)। যেকোনো বদল AuditLog-এ।

---

## ৪. Stock

### StockLot
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| product_id | bigint | no | no | — | Product.id | |
| expiry_date | date | yes | no | — | — | null = expiry নেই। Expiry track করা product-এ আবশ্যক |
| quantity | decimal(14,3) | no | no | 0 | — | base unit, বর্তমান stock |
| unit_cost | decimal(14,4) | no | no | 0 | — | এই lot-এর cost |
| purchase_item_id | bigint | yes | no | — | PurchaseItem.id | null = opening stock |

বিক্রিতে expiry আগে (FEFO), expiry null হলে পুরনো lot আগে। Unique: (`product_id`, `expiry_date`, `purchase_item_id`)।

### StockMovement
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| product_id | bigint | no | no | — | Product.id | |
| stock_lot_id | bigint | yes | no | — | StockLot.id | |
| type | enum(opening,purchase,sale,sale_void,return_in,supplier_return,damage,adjustment,purchase_void) | no | no | — | — | |
| quantity | decimal(14,3) | no | no | — | — | সাইন সহ, ধনাত্মক = বাড়ল |
| ref_type | varchar(40) | yes | no | — | — | invoice, purchase, credit_note, damage ইত্যাদি |
| ref_id | bigint | yes | no | — | — | |
| note | varchar(255) | yes | no | — | — | |
| created_by | bigint | no | no | — | User.id | |

Insert-only। `updated_at` নেই।

### StockCount
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| count_date | date | no | no | — | — | |
| product_id | bigint | no | no | — | Product.id | |
| system_qty | decimal(14,3) | no | no | — | — | গণনার সময় system-এ |
| counted_qty | decimal(14,3) | no | no | — | — | |
| difference | decimal(14,3) | no | no | — | — | counted − system |
| reason | varchar(255) | yes | no | — | — | |
| adjusted | boolean | no | no | false | — | true হলে StockMovement(adjustment) তৈরি |
| created_by | bigint | no | no | — | User.id | |

### Damage
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| damage_date | date | no | no | — | — | |
| product_id | bigint | no | no | — | Product.id | |
| stock_lot_id | bigint | yes | no | — | StockLot.id | |
| quantity | decimal(14,3) | no | no | — | — | base unit |
| unit_cost | decimal(14,4) | no | no | — | — | লোকসান হিসাবে profit-এ যায় |
| reason | enum(broken,expired,lost,other) | no | no | — | — | |
| note | varchar(255) | yes | no | — | — | |
| credit_note_id | bigint | yes | no | — | CreditNote.id | ফেরত মাল ক্ষতিগ্রস্ত হলে (spec 014) |
| voided_at | datetime | yes | no | — | — | Credit Note void হলে বাতিল চিহ্ন |
| created_by | bigint | no | no | — | User.id | |

---

## ৫. Supplier ও Purchase

### Supplier
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| code | varchar(20) | no | yes | auto | — | S-000001 |
| name | varchar(150) | no | yes | — | — | |
| contact_person | varchar(100) | yes | no | — | — | |
| phone | varchar(20) | yes | no | — | — | |
| address | varchar(255) | yes | no | — | — | |
| opening_due | decimal(14,2) | no | no | 0 | — | আপনি যত দেনা |
| opening_date | date | yes | no | — | — | |
| is_active | boolean | no | no | true | — | |
| deleted_at | datetime | yes | no | — | — | |

### Purchase
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| purchase_no | varchar(30) | no | yes | — | — | PUR-000001 |
| supplier_id | bigint | no | no | — | Supplier.id | |
| purchase_date | date | no | no | — | — | |
| supplier_invoice_no | varchar(50) | yes | no | — | — | |
| subtotal | decimal(14,2) | no | no | — | — | |
| vat_total | decimal(14,2) | no | no | 0 | — | কেনার VAT |
| total | decimal(14,2) | no | no | — | — | |
| paid_amount | decimal(14,2) | no | no | 0 | — | তৎক্ষণাৎ পরিশোধ; >০ হলে একটা SupplierPayment (account সহ) স্বয়ংক্রিয় তৈরি হয় |
| status | enum(active,void) | no | no | active | — | |
| vat_mode_snapshot | enum(off,registered,turnover) | no | no | off | — | সেভের সময়ের কর মোড |
| void_reason | varchar(255) | yes | no | — | — | |
| voided_by | bigint | yes | no | — | User.id | |
| voided_at | datetime | yes | no | — | — | |
| note | varchar(255) | yes | no | — | — | |
| created_by | bigint | no | no | — | User.id | |

### PurchaseItem
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| purchase_id | bigint | no | no | — | Purchase.id | |
| product_unit_id | bigint | no | no | — | ProductUnit.id | |
| quantity | decimal(14,3) | no | no | — | — | কেনা unit-এ |
| base_qty | decimal(14,3) | no | no | — | — | quantity × qty_in_base |
| unit_cost | decimal(14,4) | no | no | — | — | কেনা unit-এ |
| base_unit_cost | decimal(14,4) | no | no | — | — | unit_cost ÷ qty_in_base |
| vat_amount | decimal(14,2) | no | no | 0 | — | |
| line_total | decimal(14,2) | no | no | — | — | |
| expiry_date | date | yes | no | — | — | track_expiry হলে আবশ্যক |

### SupplierPayment
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| payment_no | varchar(30) | no | yes | — | — | SPAY-000001 |
| supplier_id | bigint | no | no | — | Supplier.id | |
| purchase_id | bigint | yes | no | — | Purchase.id | optional, মোট due কমে |
| amount | decimal(14,2) | no | no | — | — | Cash |
| account_id | bigint | no | no | cash account | Account.id | কোন account থেকে বেরোল |
| paid_on | date | no | no | — | — | |
| status | enum(active,reversed) | no | no | active | — | |
| reverse_reason | varchar(255) | yes | no | — | — | |
| reversed_by | bigint | yes | no | — | User.id | |
| reversed_at | datetime | yes | no | — | — |  |
| note | varchar(255) | yes | no | — | — | |
| created_by | bigint | no | no | — | User.id | |

### SupplierReturn (Debit Note)
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| return_no | varchar(30) | no | yes | — | — | DN-000001 |
| supplier_id | bigint | no | no | — | Supplier.id | |
| purchase_id | bigint | no | no | — | Purchase.id | |
| return_date | date | no | no | — | — | |
| vat_total | decimal(14,2) | no | no | 0 | — | ফেরত পণ্যের VAT, total-এর ভেতরে |
| total | decimal(14,2) | no | no | — | — | supplier due কমায় |
| status | enum(active,void) | no | no | active | — | |
| reason | varchar(255) | yes | no | — | — | |
| void_reason | varchar(255) | yes | no | — | — |  |
| voided_by | bigint | yes | no | — | User.id |  |
| voided_at | datetime | yes | no | — | — |  |
| created_by | bigint | no | no | — | User.id | |

### SupplierReturnItem
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| supplier_return_id | bigint | no | no | — | SupplierReturn.id | |
| purchase_item_id | bigint | no | no | — | PurchaseItem.id | |
| quantity | decimal(14,3) | no | no | — | — | |
| base_qty | decimal(14,3) | no | no | — | — | stock কমে |
| unit_cost | decimal(14,4) | no | no | — | — | |
| vat_amount | decimal(14,2) | no | no | 0 | — | line_total-এর বাইরে |
| line_total | decimal(14,2) | no | no | — | — | |

---

## ৬. Sales (Invoice, Return, Payment)

### Invoice
POS ও সাধারণ order একই table। `source` দিয়ে আলাদা।

| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| invoice_no | varchar(30) | no | yes | — | — | ক্রমিক, ফাঁক নেই। VAT registered হলে `INV-2026-2027-000123` (fiscal year জুলাই-জুন), নইলে `INV-000123` (spec 024) |
| fiscal_year | varchar(9) | yes | no | — | — | 2026-2027 |
| serial | int | no | no | — | — | fiscal year-এর ভিতরে ক্রম। Unique: (`fiscal_year`, `serial`) |
| retailer_id | bigint | no | no | — | Retailer.id | |
| invoice_date | datetime | no | no | — | — | |
| source | enum(order,pos) | no | no | order | — | |
| subtotal | decimal(14,2) | no | no | — | — | discount-এর আগে |
| discount_type | enum(amount,percent) | yes | no | — | — | মোট discount |
| discount_value | decimal(14,2) | no | no | 0 | — | |
| discount_total | decimal(14,2) | no | no | 0 | — | line + মোট discount |
| vat_total | decimal(14,2) | no | no | 0 | — | VAT বন্ধ থাকলে ০ |
| total | decimal(14,2) | no | no | — | — | |
| paid_amount | decimal(14,2) | no | no | 0 | — | তৎক্ষণাৎ জমা (account সহ Payment row স্বয়ংক্রিয় তৈরি হয়) |
| due_before | decimal(14,2) | no | no | 0 | — | তোলার সময় retailer-এর আগের due (snapshot) |
| credit_limit_snapshot | decimal(14,2) | no | no | 0 | — | তোলার সময়ের limit |
| over_limit | boolean | no | no | false | — | warning পার করে confirm হলে true |
| vat_mode_snapshot | enum(off,registered,turnover) | no | no | off | — | |
| prices_include_vat | boolean | no | no | false | — | snapshot |
| status | enum(active,void) | no | no | active | — | |
| void_reason | varchar(255) | yes | no | — | — | |
| voided_by | bigint | yes | no | — | User.id | |
| voided_at | datetime | yes | no | — | — | |
| print_count | int | no | no | 0 | — | পরের copy_no-র জন্য (spec 015) |
| note | varchar(255) | yes | no | — | — | |
| created_by | bigint | no | no | — | User.id | |

### InvoiceItem
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| invoice_id | bigint | no | no | — | Invoice.id | |
| product_unit_id | bigint | no | no | — | ProductUnit.id | |
| stock_lot_id | bigint | yes | no | — | StockLot.id | FEFO অনুযায়ী, একাধিক lot হলে সারি ভাগ হবে |
| quantity | decimal(14,3) | no | no | — | — | বিক্রির unit-এ |
| base_qty | decimal(14,3) | no | no | — | — | stock-এর জন্য |
| list_price | decimal(14,2) | no | no | — | — | system-নির্ধারিত দাম |
| price_source | enum(default,manual) | no | no | — | — | |
| unit_price | decimal(14,2) | no | no | — | — | বিক্রির দাম (staff বদলালে ≠ list_price) |
| mrp | decimal(14,2) | no | no | — | — | snapshot |
| discount_amount | decimal(14,2) | no | no | 0 | — | line discount |
| vat_category_name | varchar(60) | yes | no | — | — | snapshot |
| vat_rate | decimal(5,2) | no | no | 0 | — | snapshot |
| vat_amount | decimal(14,2) | no | no | 0 | — | |
| cost_at_sale | decimal(14,4) | no | no | — | — | প্রতি base unit, profit-এর জন্য; Sales role-এ লুকানো |
| line_total | decimal(14,2) | no | no | — | — | |

`price_source = manual` বা `unit_price ≠ list_price` হলে "দাম বদলানো" report ও AuditLog-এ যায়।

### Payment (Collection)
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| payment_no | varchar(30) | no | yes | — | — | PAY-000001 |
| retailer_id | bigint | no | no | — | Retailer.id | |
| invoice_id | bigint | yes | no | — | Invoice.id | শুধু order তোলার সময়ের জমা; পরের collection-এ null |
| amount | decimal(14,2) | no | no | — | — | Cash |
| account_id | bigint | no | no | cash account | Account.id | কোন account-এ ঢুকল |
| paid_on | date | no | no | — | — | |
| status | enum(active,reversed) | no | no | active | — | |
| reverse_reason | varchar(255) | yes | no | — | — | |
| reversed_by | bigint | yes | no | — | User.id | |
| reversed_at | datetime | yes | no | — | — | |
| print_count | int | no | no | 0 | — | spec 015 |
| note | varchar(255) | yes | no | — | — | |
| created_by | bigint | no | no | — | User.id | |

Invoice-wise allocation নেই; retailer-এর মোট due কমে।

### CreditNote (Retailer Return)
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| credit_note_no | varchar(30) | no | yes | — | — | CN-000001 (VAT registered হলে Mushak 6.7 ফরম্যাটের জন্য প্রস্তুত) |
| retailer_id | bigint | no | no | — | Retailer.id | |
| invoice_id | bigint | no | no | — | Invoice.id | |
| note_date | date | no | no | — | — | |
| subtotal | decimal(14,2) | no | no | — | — | |
| vat_total | decimal(14,2) | no | no | 0 | — | |
| total | decimal(14,2) | no | no | — | — | retailer due কমায়, টাকা ফেরত নেই |
| status | enum(active,void) | no | no | active | — | |
| reason | varchar(255) | yes | no | — | — | |
| void_reason | varchar(255) | yes | no | — | — |  |
| voided_by | bigint | yes | no | — | User.id |  |
| voided_at | datetime | yes | no | — | — |  |
| print_count | int | no | no | 0 | — | spec 015 |
| created_by | bigint | no | no | — | User.id | |

### CreditNoteItem
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| credit_note_id | bigint | no | no | — | CreditNote.id | |
| invoice_item_id | bigint | no | no | — | InvoiceItem.id | |
| quantity | decimal(14,3) | no | no | — | — | |
| base_qty | decimal(14,3) | no | no | — | — | |
| unit_price | decimal(14,2) | no | no | — | — | |
| vat_amount | decimal(14,2) | no | no | 0 | — | |
| line_total | decimal(14,2) | no | no | — | — | |
| restock | enum(restock,damage) | no | no | restock | — | restock = stock বাড়ে, damage = Damage entry তৈরি |

---

## ৭. Delivery

### DeliveryTrip
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| trip_no | varchar(30) | no | yes | — | — | TRIP-000001 |
| trip_date | date | no | no | — | — | |
| driver_user_id | bigint | yes | no | — | User.id | Delivery role-এর ব্যবহারকারী |
| driver_name | varchar(100) | yes | no | — | — | user না থাকলে |
| vehicle_name | varchar(60) | yes | no | — | — | |
| vehicle_no | varchar(30) | yes | no | — | — | |
| status | enum(planned,on_the_way,completed) | no | no | planned | — | |
| note | varchar(255) | yes | no | — | — | |
| created_by | bigint | no | no | — | User.id | |

### Delivery
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| invoice_id | bigint | no | yes | — | Invoice.id | প্রতি invoice-এ একটা |
| method | enum(own,courier,pickup) | no | no | own | — | pickup = ক্রেতা নিজে নিয়ে গেল |
| trip_id | bigint | yes | no | — | DeliveryTrip.id | own হলে |
| courier_name | varchar(100) | yes | no | — | — | courier হলে |
| tracking_no | varchar(60) | yes | no | — | — | |
| courier_fee | decimal(14,2) | no | no | 0 | — | শুধু তথ্য। হিসাবে ধরতে "Expense হিসেবে যোগ করুন" বোতামে Expense তৈরি হয় (দুইবার গোনা এড়াতে) |
| status | enum(pending,packed,on_the_way,delivered,cancelled) | no | no | pending | — | |
| cancel_reason | varchar(255) | yes | no | — | — | cancelled হলে আবশ্যক, চূড়ান্ত (spec 019) |
| delivered_at | datetime | yes | no | — | — | |
| note | varchar(255) | yes | no | — | — | |

Delivery role শুধু সেই Delivery দেখে যার `trip.driver_user_id` সে নিজে।

### DeliveryStatusLog
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| delivery_id | bigint | no | no | — | Delivery.id | |
| from_status | varchar(20) | yes | no | — | — | |
| to_status | varchar(20) | no | no | — | — | |
| changed_by | bigint | no | no | — | User.id | |
| changed_at | datetime | no | no | now | — | |

---

## ৮. Staff ও Salary

### Staff
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| user_id | bigint | yes | yes | — | User.id | system-এ login থাকলে |
| name | varchar(100) | no | no | — | — | |
| phone | varchar(20) | yes | no | — | — | |
| designation | varchar(60) | yes | no | — | — | |
| monthly_salary | decimal(14,2) | no | no | 0 | — | |
| joined_on | date | yes | no | — | — | |
| is_active | boolean | no | no | true | — | |
| deleted_at | datetime | yes | no | — | — | |

### SalaryPayment
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| entry_no | varchar(30) | no | yes | — | — | SAL-000001 (spec 022) |
| staff_id | bigint | no | no | — | Staff.id | |
| type | enum(salary,advance,bonus,deduction) | no | no | — | — | advance = অগ্রিম দেওয়া, deduction = বেতন থেকে কাটা (advance কর্তনসহ) |
| for_month | char(7) | yes | no | — | — | 2026-12; advance-এও লেখা যায় |
| amount | decimal(14,2) | no | no | — | — | সবসময় ধনাত্মক; type দিয়ে বোঝা যায় |
| account_id | bigint | yes | no | cash account | Account.id | null = deduction (Cash নড়ে না) |
| paid_on | date | no | no | — | — | |
| status | enum(active,reversed) | no | no | active | — | |
| reverse_reason | varchar(255) | yes | no | — | — |  |
| reversed_by | bigint | yes | no | — | User.id |  |
| reversed_at | datetime | yes | no | — | — |  |
| note | varchar(255) | yes | no | — | — | |
| created_by | bigint | no | no | — | User.id | |

**নিয়ম:** `salary` = আসলে হাতে দেওয়া টাকা (advance কেটে নেওয়ার পরের)। `advance` = আগাম দেওয়া টাকা। `bonus` = বাড়তি। `deduction` শুধু তথ্য, Cash বেরোয় না, `account_id` null। Account থেকে বেরোয় salary + bonus + advance। Profit-এ খরচ একই (salary + bonus + advance)।

---

## ৯. VAT ও Settings

### VatCategory
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| name | varchar(60) | no | yes | — | — | Standard 15% |
| is_exempt | boolean | no | no | false | — | Exempt হলে রেট প্রযোজ্য নয় |
| is_active | boolean | no | no | true | — | |

Seed (ডিফল্ট, বদলানো যায়): Standard ১৫%, Trading stage ৫%, Wholesale ১.৫%, Zero ০%, Exempt। রেট ও সময় যাচাই বাকি (PRD §9)।

### VatRateHistory
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| vat_category_id | bigint | no | no | — | VatCategory.id | |
| rate | decimal(5,2) | no | no | — | — | |
| effective_from | date | no | no | — | — | |
| created_by | bigint | yes | no | — | User.id | null = seed |

Insert-only, মোছা যায় না। বর্তমান রেট = `effective_from ≤ আজ` এর মধ্যে সবচেয়ে নতুন। Unique: (`vat_category_id`, `effective_from`)।

### Setting
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| key | varchar(80) | no | yes (pk) | — | — | |
| value | text | yes | no | — | — | |
| updated_by | bigint | yes | no | — | User.id | |

প্রয়োজনীয় key: `company_name`, `company_address`, `company_phone`, `logo_path`, `bin` (ঐচ্ছিক), `tax_mode` (off/registered/turnover, ডিফল্ট off), `turnover_tax_rate`, `prices_include_vat`, `invoice_footer`, `invoice_language` (bn/en), `currency_symbol`। `tax_mode`, `prices_include_vat`, `bin`-এর বদল AuditLog-এ। নতুন key (spec 025): `default_language`, `login_max_attempts` (৫), `login_lock_minutes` (১৫), `expiry_warning_days` (৩০), `old_date_warning_days` (৩০)। সব বদল `SettingService` দিয়ে, `settings.changed` লগসহ।

### PrinterProfile
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| name | varchar(60) | no | yes | — | — | Counter 80mm |
| paper | enum(mm58,mm80,a4,custom) | no | no | mm80 | — | |
| width_mm | smallint | yes | no | — | — | custom হলে |
| font_size_pt | decimal(4,1) | no | no | 10 | — | |
| margin_mm | decimal(4,1) | no | no | 2 | — | |
| show_logo | boolean | no | no | true | — | |
| footer_text | varchar(255) | yes | no | — | — | |
| copies | tinyint | no | no | 1 | — | |
| visible_fields | json | yes | no | — | — | কোন field দেখাবে, যেমন mrp, vat, bin |
| is_default | boolean | no | no | false | — | |

---

## ১০. Accounts

**Account balance** = `opening_balance` + Σ জমা − Σ খরচ (active সারি)।
- **জমা:** Payment (retailer collection), OtherIncome, OwnerTransaction(capital), AccountTransfer (to_account)।
- **খরচ:** SupplierPayment, SalaryPayment (salary, bonus, advance), Expense, OwnerTransaction(withdrawal), AccountTransfer (from_account)।

### Account
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| name | varchar(80) | no | yes | — | — | Cash, ABC Bank |
| type | enum(cash,bank) | no | no | — | — | |
| bank_name | varchar(100) | yes | no | — | — | |
| account_no | varchar(40) | yes | no | — | — | |
| opening_balance | decimal(14,2) | no | no | 0 | — | |
| opening_date | date | yes | no | — | — | |
| is_default | boolean | no | no | false | — | Payment-এর ডিফল্ট account (Cash) |
| is_active | boolean | no | no | true | — | |
| deleted_at | datetime | yes | no | — | — | |

Seed: একটা Cash account (`is_default = true`), মোছা বা নিষ্ক্রিয় করা যায় না।

### AccountTransfer
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| transfer_no | varchar(30) | no | yes | — | — | TRF-000001 |
| from_account_id | bigint | no | no | — | Account.id | |
| to_account_id | bigint | no | no | — | Account.id | ≠ from_account_id |
| amount | decimal(14,2) | no | no | — | — | |
| transfer_date | date | no | no | — | — | |
| status | enum(active,void) | no | no | active | — | |
| void_reason | varchar(255) | yes | no | — | — | |
| voided_by | bigint | yes | no | — | User.id |  |
| voided_at | datetime | yes | no | — | — |  |
| note | varchar(255) | yes | no | — | — | |
| created_by | bigint | no | no | — | User.id | |

### ExpenseCategory
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| name_bn | varchar(80) | yes | no | — | — | |
| name_en | varchar(80) | no | yes | — | — | |
| is_system | boolean | no | no | false | — | Courier ইত্যাদি seed করা, মোছা যায় না |
| is_active | boolean | no | no | true | — | |

### Expense
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| expense_no | varchar(30) | no | yes | — | — | EXP-000001 |
| expense_category_id | bigint | no | no | — | ExpenseCategory.id | |
| account_id | bigint | no | no | — | Account.id | যেখান থেকে বেরোল |
| amount | decimal(14,2) | no | no | — | — | |
| expense_date | date | no | no | — | — | |
| receipt_path | varchar(255) | yes | no | — | — | ছবি বা PDF, সর্বোচ্চ ২ MB |
| recurring_expense_id | bigint | yes | no | — | RecurringExpense.id | বারবার হওয়া খরচ থেকে তৈরি হলে |
| delivery_id | bigint | yes | no | — | Delivery.id | courier ভাড়া থেকে তৈরি হলে |
| note | varchar(255) | yes | no | — | — | |
| status | enum(active,void) | no | no | active | — | |
| void_reason | varchar(255) | yes | no | — | — | |
| voided_by | bigint | yes | no | — | User.id | |
| voided_at | datetime | yes | no | — | — |  |
| created_by | bigint | no | no | — | User.id | |

### RecurringExpense
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| title | varchar(100) | no | no | — | — | দোকান ভাড়া |
| expense_category_id | bigint | no | no | — | ExpenseCategory.id | |
| account_id | bigint | no | no | — | Account.id | ডিফল্ট account |
| amount | decimal(14,2) | no | no | — | — | |
| day_of_month | tinyint | no | no | — | — | ১–২৮ |
| last_paid_month | char(7) | yes | no | — | — | 2026-12, সতর্কতা বন্ধ করতে |
| is_active | boolean | no | no | true | — | |

Dashboard-এ সতর্কতা: `day_of_month` পার হয়েছে ও চলতি মাসে পরিশোধ হয়নি। "পরিশোধ করুন" চাপলে Expense তৈরি, `last_paid_month` আপডেট। নিজে নিজে টাকা কাটে না।

### OtherIncome
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| income_no | varchar(30) | no | yes | — | — | INC-000001 |
| title | varchar(120) | no | no | — | — | |
| account_id | bigint | no | no | — | Account.id | যেখানে ঢুকল |
| amount | decimal(14,2) | no | no | — | — | |
| income_date | date | no | no | — | — | |
| note | varchar(255) | yes | no | — | — | |
| status | enum(active,void) | no | no | active | — | |
| void_reason | varchar(255) | yes | no | — | — | |
| voided_by | bigint | yes | no | — | User.id |  |
| voided_at | datetime | yes | no | — | — |  |
| created_by | bigint | no | no | — | User.id | |

### OwnerTransaction
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| txn_no | varchar(30) | no | yes | — | — | OWN-000001 |
| type | enum(capital,withdrawal) | no | no | — | — | capital = মালিক দিলেন, withdrawal = তুললেন |
| account_id | bigint | no | no | — | Account.id | |
| amount | decimal(14,2) | no | no | — | — | |
| txn_date | date | no | no | — | — | |
| note | varchar(255) | yes | no | — | — | |
| status | enum(active,void) | no | no | active | — | |
| void_reason | varchar(255) | yes | no | — | — | |
| voided_by | bigint | yes | no | — | User.id |  |
| voided_at | datetime | yes | no | — | — |  |
| created_by | bigint | no | no | — | User.id | |

Withdrawal profit-এর খরচ নয়।

### CashCount (দিন শেষে মেলানো)
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| account_id | bigint | no | no | — | Account.id | |
| count_date | date | no | no | — | — | Unique: (`account_id`, `count_date`) |
| system_balance | decimal(14,2) | no | no | — | — | |
| counted_balance | decimal(14,2) | no | no | — | — | হাতে গোনা আসল |
| difference | decimal(14,2) | no | no | — | — | counted − system |
| note | varchar(255) | yes | no | — | — | |
| created_by | bigint | no | no | — | User.id | |

পার্থক্য ০ না হলে AuditLog-এ `cash.difference`। এই entry কোনো balance বদলায় না, শুধু রেকর্ড।

---

## ১১. System

### AuditLog
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| user_id | bigint | yes | no | — | User.id | system কাজে null |
| action | varchar(60) | no | no | — | — | নিচের তালিকা দেখুন |
| entity_type | varchar(40) | no | no | — | — | |
| entity_id | bigint | yes | no | — | — | |
| old_values | json | yes | no | — | — | |
| new_values | json | yes | no | — | — | |
| reason | varchar(255) | yes | no | — | — | |
| ip_address | varchar(45) | yes | no | — | — | |
| created_at | datetime | no | no | now | — | |

**স্থায়ী ও insert-only:** কখনো update, delete, purge বা archive নয়। `updated_at` নেই। Index: (`entity_type`, `entity_id`), `action`, `created_at`, `user_id`। (Shared hosting-এ DB-স্তরে UPDATE/DELETE বন্ধ করা সম্ভব না-ও হতে পারে, তাই application-এ AuditLog model-এ update/delete পদ্ধতি রাখা হবে না।)

**`action` তালিকা (ধাপ ১):**

| action | কখন | entity_type |
|---|---|---|
| invoice.price_changed | order-এ staff দাম বদলালে | invoice_item |
| product.price_changed | MRP বা wholesale price বদলালে | product_unit |
| product.cost_changed | purchase-এ average cost বদলালে | product |
| stock.adjusted | stock adjustment | stock_count |
| invoice.voided, payment.reversed, purchase.voided ইত্যাদি | void/reverse | সংশ্লিষ্ট |
| credit_limit.changed | credit limit বদল | retailer |
| opening_due.changed | retailer বা supplier-এর opening due বদল | retailer / supplier |
| salary.changed | staff-এর monthly_salary বদল | staff |
| salary.paid | বেতন, advance, bonus বা deduction entry | salary_payment |
| expense.created, expense.voided | খরচ যোগ ও void | expense |
| transfer.created, transfer.voided | Cash/Bank জমা-তোলা | account_transfer |
| owner.capital, owner.withdrawal | মালিকের টাকা দেওয়া/তোলা | owner_transaction |
| account.updated | account বা opening balance বদল | account |
| cash.difference | দিন শেষে Cash-এ পার্থক্য | cash_count |
| vat.rate_changed, vat.mode_changed, vat.product_category_changed | VAT সংক্রান্ত | সংশ্লিষ্ট |
| user.created, user.deactivated, user.password_reset | account বদল | user |
| role.updated | role বা permission বদল | role |
| invoice.printed | print বা reprint (new_values-এ `copy_no`, `is_reprint`) | invoice |
| user.updated, user.reactivated, user.password_changed | user-র তথ্য বদল, পুনরায় সক্রিয়, নিজের password বদল | user |
| role.permissions_changed | role-এর permission সেট বদল (যোগ ও বাদ) | role |
| credit_note.voided, supplier_return.voided | Credit Note বা Debit Note void | সংশ্লিষ্ট |
| supplier_return.created | Debit Note তৈরি (average cost বদলায় বলে) | supplier_return |
| delivery.cancelled, delivery.reopened | Delivery বাতিল বা Delivered থেকে ফেরানো | delivery |
| income.created, income.voided, owner.voided | অন্য আয়ের entry ও void, owner টাকা void | সংশ্লিষ্ট |
| recurring_expense.created | বারবার হওয়া খরচ তৈরি | recurring_expense |
| salary.reversed | বেতন entry reverse | salary_payment |
| vat.settings_changed | "দাম VAT-সহ", Turnover রেট, BIN বদল | setting |
| settings.changed | যেকোনো সেটিং বদল (গোপন মানের শুধু নাম) | setting |
| import.completed | Excel import সম্পন্ন (ধরন, মোট, সফল, ব্যর্থ) | import_log |
| backup.downloaded | backup ফাইল নামানো | backup |

**ধাপ ২ (পরে):** `report.viewed`, `report.exported`, retailer/supplier/product তথ্য বদল, delivery তথ্য বদল, settings বদল।

### LoginLog
Login-এর পরিমাণ বেশি, ব্যর্থ চেষ্টায় user থাকে না, তাই AuditLog-এ নয়, আলাদা table। এটাও স্থায়ী ও insert-only।

| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| user_id | bigint | yes | no | — | User.id | ভুল username হলে null |
| identifier | varchar(150) | no | no | — | — | যে email বা phone দিয়ে চেষ্টা |
| success | boolean | no | no | — | — | |
| failure_reason | varchar(60) | yes | no | — | — | wrong_password, inactive, ইত্যাদি |
| event | enum(login,logout,password_changed,password_reset) | no | no | login | — | logout ও password বদল ট্রেস করতে (spec 002, 004) |
| ip_address | varchar(45) | yes | no | — | — | |
| user_agent | varchar(255) | yes | no | — | — | |
| created_at | datetime | no | no | now | — | |

Index: `user_id`, `ip_address`, `created_at`। `updated_at` নেই।

### ImportLog
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| import_type | enum(products,retailers,suppliers,opening_stock,retailer_due,supplier_due) | no | no | — | — | |
| file_name | varchar(150) | no | no | — | — | |
| total_rows | int | no | no | 0 | — | |
| success_rows | int | no | no | 0 | — | |
| failed_rows | int | no | no | 0 | — | |
| error_file_path | varchar(255) | yes | no | — | — | ভুল সারির তালিকা |
| file_path | varchar(255) | yes | no | — | — | upload করা ফাইল, private storage (spec 026) |
| status | enum(previewed,completed,failed) | no | no | previewed | — | |
| created_by | bigint | no | no | — | User.id | |

### NumberCounter
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — |  |
| name | varchar(40) | no | no | — | — | invoice, payment, credit_note, purchase ইত্যাদি |
| fiscal_year | varchar(9) | no | no | '' | — | ফাঁকা স্ট্রিং = বছর-ভাগ নেই (NULL নয়, কারণ MySQL unique NULL-এ কাজ করে না) |
| last_value | int | no | no | 0 | — | সারি lock করে বাড়ানো, ফাঁকহীন (spec 012) |

Unique: (`name`, `fiscal_year`)। ফাঁকহীন নম্বরের উৎস। ব্যর্থ transaction নম্বর খরচ করে না।

### WebsiteRequest
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| reference | varchar(12) | no | yes | — | — | এলোমেলো, ক্রমিক নয় (spec 029) |
| type | enum(order,quotation) | no | no | order | — | |
| name | varchar(100) | no | no | — | — | |
| phone | varchar(20) | no | no | — | — | 01XXXXXXXXX |
| shop_name | varchar(150) | yes | no | — | — | |
| address | varchar(300) | yes | no | — | — | |
| note | varchar(1000) | yes | no | — | — | |
| status | varchar(20) | no | no | new | — | |
| submit_token | uuid | no | yes | — | — | double click ঠেকায় |
| ip | varchar(45) | yes | no | — | — | |
| retailer_id | bigint | yes | no | — | Retailer.id | spec 030 |
| invoice_id | bigint | yes | no | — | Invoice.id | spec 030; সর্বশেষ অর্ডার |
| staff_note | varchar(1000) | yes | no | — | — | spec 030; ক্রেতা দেখেন না |
| handled_by | bigint | yes | no | — | User.id | spec 030 |
| handled_at | timestamp | yes | no | — | — | spec 030 |

### WebsiteRequestItem
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| website_request_id | bigint | no | no | — | WebsiteRequest.id | cascade |
| product_id | bigint | yes | no | — | Product.id | মুছলে null |
| product_unit_id | bigint | yes | no | — | ProductUnit.id | মুছলে null |
| product_name | varchar(150) | no | no | — | — | snapshot |
| unit_name | varchar(30) | no | no | — | — | snapshot |
| qty | decimal(14,3) | no | no | — | — | |
| mrp | decimal(14,2) | no | no | — | — | snapshot |

### Quotation
Spec 030। Stock, বাকি বা টাকা বদলায় না।

| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| quotation_no | varchar(20) | no | yes | — | — | QT-000001, ফাঁকহীন |
| website_request_id | bigint | yes | no | — | WebsiteRequest.id | |
| retailer_id | bigint | no | no | — | Retailer.id | |
| quotation_date | date | no | no | — | — | |
| valid_until | date | no | no | — | — | শুরুতে ৭ দিন পরে |
| subtotal, discount_total, vat_total, total | decimal(14,2) | no | no | — | — | invoice-এর একই হিসাব |
| discount_type | enum(amount,percent) | yes | no | — | — | |
| discount_value | decimal(14,2) | no | no | 0 | — | |
| prices_include_vat | boolean | no | no | false | — | |
| note | varchar(255) | yes | no | — | — | |
| status | enum(open,ordered,cancelled) | no | no | open | — | মেয়াদ শেষ হলো হিসাব করা অবস্থা |
| invoice_id | bigint | yes | no | — | Invoice.id | সর্বশেষ অর্ডার |
| idempotency_token | varchar(64) | yes | yes | — | — | double click ঠেকায় |
| created_by | bigint | no | no | — | User.id | |

### QuotationItem
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| quotation_id | bigint | no | no | — | Quotation.id | |
| product_unit_id | bigint | no | no | — | ProductUnit.id | |
| quantity | decimal(14,3) | no | no | — | — | |
| list_price, unit_price, mrp, line_total | decimal(14,2) | no | no | — | — | snapshot |
| discount_amount, vat_amount | decimal(14,2) | no | no | 0 | — | |
| vat_rate | decimal(5,2) | no | no | 0 | — | |

### CreditApproval
Spec 031। ক্রেডিট লিমিটের বেশি বাকিতে বিক্রির অনুরোধ। অঙ্ক কখনো বদলায় না, নতুন অঙ্কে নতুন অনুরোধ হয়।

| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| retailer_id | bigint | no | no | — | Retailer.id | |
| requested_by | bigint | no | no | — | User.id | |
| total, credit_amount, due_before, credit_limit, due_after | decimal(14,2) | no | no | — | — | অনুরোধের সময়ের হিসাব, server-এ করা |
| note | varchar(255) | yes | no | — | — | কেন দরকার |
| status | enum(pending,approved,rejected,used,cancelled) | no | no | pending | — | মেয়াদ শেষ হলো হিসাব করা অবস্থা |
| valid_on | date | no | no | — | — | শুধু এই দিন চলে |
| decided_by | bigint | yes | no | — | User.id | |
| decided_at | timestamp | yes | no | — | — | |
| decision_note | varchar(255) | yes | no | — | — | নাকচের কারণ |
| invoice_id | bigint | yes | no | — | Invoice.id | যে বিক্রিতে লেগেছে |

### DueReminder
Spec 032। দোকানকে পাঠানো বাকির তাগাদা।

| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| retailer_id | bigint | no | no | — | Retailer.id | |
| channel | enum(whatsapp,sms) | no | no | — | — | |
| phone | varchar(20) | no | no | — | — | snapshot |
| message | varchar(500) | no | no | — | — | যা পাঠানো হয়েছে |
| due_amount | decimal(14,2) | no | no | — | — | snapshot |
| parts | tinyint | no | no | 1 | — | কত SMS-এর খরচ (আনুমানিক) |
| status | enum(opened,sending,sent,failed,unknown) | no | no | — | — | ২ মিনিটের পুরোনো sending মানে unknown |
| response | varchar(255) | yes | no | — | — | কোম্পানির উত্তর, key বাদ দিয়ে |
| sent_by | bigint | no | no | — | User.id | |

### Cheque
Spec 033। চেকের খাতা। পাস হলে তবেই Payment বা SupplierPayment তৈরি হয়।

| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| direction | enum(received,issued) | no | no | — | — | দোকান থেকে পাওয়া / সরবরাহকারীকে দেওয়া |
| retailer_id | bigint | yes | no | — | Retailer.id | received হলে |
| supplier_id | bigint | yes | no | — | Supplier.id | issued হলে |
| amount | decimal(14,2) | no | no | — | — | |
| cheque_no | varchar(30) | no | no | — | — | একই পক্ষ, ব্যাংক ও নম্বর pending/cleared থাকলে আবার নেওয়া হয় না |
| bank_name | varchar(100) | no | no | — | — | |
| cheque_date | date | no | no | — | — | |
| account_id | bigint | yes | no | — | Account.id | bank ধরনের |
| status | enum(pending,cleared,bounced,cancelled) | no | no | pending | — | |
| cleared_on | date | yes | no | — | — | |
| payment_id | bigint | yes | no | — | Payment.id | শেষবার পাস হওয়ার পেমেন্ট |
| supplier_payment_id | bigint | yes | no | — | SupplierPayment.id | |
| reason | varchar(255) | yes | no | — | — | ফেরত বা বাতিলের কারণ |
| decided_by, decided_at | bigint, timestamp | yes | no | — | User.id | |
| note | varchar(255) | yes | no | — | — | |
| created_by | bigint | no | no | — | User.id | |
| idempotency_token | varchar(64) | yes | yes | — | — | double click |

### BankStatement
Spec 034। তোলা একটা statement ফাইল। মুছলে লাইন ও জোড়া মোছে, হিসাব বদলায় না।

| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| account_id | bigint | no | no | — | Account.id | bank বা mobile |
| file_name | varchar | no | no | — | — | |
| from_date, to_date | date | no | no | — | — | |
| line_count | int | no | no | — | — | যোগ হওয়া নতুন লাইন |
| created_by | bigint | no | no | — | User.id | |

### BankStatementLine
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| bank_statement_id | bigint | no | no | — | BankStatement.id | cascade |
| account_id | bigint | no | fingerprint-সহ | — | Account.id | |
| position | int | no | no | — | — | statement-এর ক্রম |
| line_date | date | no | no | — | — | |
| description, reference | varchar | — | no | — | — | |
| amount_in, amount_out | decimal(14,2) | no | no | 0 | — | একটাই শূন্যের বেশি |
| balance | decimal(14,2) | yes | no | — | — | ব্যাংকের লেখা ব্যালান্স |
| fingerprint | char(64) | no | account-সহ | — | — | একই লাইন দুবার ঠেকায় |

### BankMatch
| field | type | nullable | unique | default | references | notes |
|---|---|---|---|---|---|---|
| id | bigint | no | yes (pk) | — | — | |
| bank_statement_line_id | bigint | no | no | — | BankStatementLine.id | cascade; এক লাইনে একাধিক এন্ট্রি হতে পারে |
| account_id, source_type, source_id | bigint, varchar(40), bigint | no | একসাথে yes | — | Account.id | এক এন্ট্রি একবারই মেলে |
| amount | decimal(14,2) | no | no | — | — | মেলানোর সময়ের টাকা |
| matched_by | bigint | no | no | — | User.id | |

---

## Excel template ও field-এর মিল

| Template | লক্ষ্য entity |
|---|---|
| products.xlsx | Product, ProductUnit, Category, Brand |
| retailers.xlsx | Retailer, Area |
| suppliers.xlsx | Supplier |
| opening_stock.xlsx | StockLot, StockMovement(opening) |
| retailer_due.xlsx | Retailer.opening_due, opening_date |
| supplier_due.xlsx | Supplier.opening_due, opening_date |

## ইতিহাস

- v1 (2026-12-10): PRD Draft 1 থেকে প্রথম সংস্করণ, ৪০টি entity।
- v2 (2026-12-10): PriceTier, TierPrice ও SpecialPrice বাদ। দাম = default wholesale, staff বদলালে log। ৩৭টি entity।
- v3 (2026-12-10): স্থায়ী log ধাপ ১ যোগ: AuditLog-এর action তালিকা ও নতুন LoginLog। ৩৮টি entity।
- v4 (2026-12-10): Accounts যোগ: Account, AccountTransfer, ExpenseCategory, Expense, RecurringExpense, OtherIncome, OwnerTransaction, CashCount। Payment, SupplierPayment, SalaryPayment-এ `account_id`। বেতনের নিয়ম পরিষ্কার। ৪৬টি entity।
- v5 (2026-12-10): ২৮টি spec থেকে জমা বদল প্রয়োগ: `users.density`, `remember_token`, `must_change_password`; `login_logs.event`; `retailers.bin`; `stock_movements.type`-এ `purchase_void`; `print_count` (Invoice, Payment, CreditNote); void কলামের পরিবার সম্পূর্ণ (CreditNote, SupplierReturn, OtherIncome, OwnerTransaction, AccountTransfer, Expense, SupplierPayment, SalaryPayment); `damages.credit_note_id`, `voided_at`; `salary_payments.entry_no`; `deliveries.cancelled` ও `cancel_reason`; `import_logs.file_path`; নতুন NumberCounter; AuditLog action তালিকা সম্পূর্ণ; নতুন Setting key। ৪৭টি entity।
- v6 (2027-01-02): spec 029: নতুন WebsiteRequest ও WebsiteRequestItem, Setting key `website_enabled`।
- v7 (2027-01-02): spec 030: নতুন Quotation ও QuotationItem, WebsiteRequest-এ retailer_id, invoice_id, staff_note, handled_by, handled_at।
- v8 (2027-01-02): spec 031: নতুন CreditApproval, Setting key `credit_limit_mode`, permission `credit.approve`।
- v9 (2027-01-02): spec 032: নতুন DueReminder, Setting key `reminder_template` ও `sms_*` (`sms_params` encrypted), permission `reminder.send`।
- v10 (2027-01-02): spec 033: নতুন Cheque, Account.type-এ `mobile`, Payment ও SupplierPayment-এ `reference` varchar(40)। নতুন permission নেই।
- v11 (2027-01-02): spec 034: নতুন BankStatement, BankStatementLine ও BankMatch, Account.statement_format (json, কলামের সাজানো), permission `account.reconcile`।
