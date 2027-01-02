# Test report: 018 Supplier return and debit note

Spec: [018-supplier-return-debit-note.md](../specs/018-supplier-return-debit-note.md) · Date: 2027-01-01 · App: http://127.0.0.1:8791 (1366px ও 375px), আলাদা সাময়িক MySQL database (DemoSeeder), `manager@example.com` ও `sales@example.com` · automated: `tests/Feature/SupplierReturnsTest.php` ১৯টা, পুরো suite ৪৯৫টা pass

| # | case | steps | expected | result |
|---|---|---|---|---|
| 1 | ক্রয় থেকে ফেরত | `PUR-000008`-এ "পণ্য ফেরত" | ফর্মে ক্রয়টি আগে থেকে বাছা | pass |
| 2 | বেশি পরিমাণ | ৯৯৯৯৯ লিখে F2 | ওই সারির নিচে বাংলা error | pass |
| 3 | সেভ | ১ কার্টন, double click | একটাই `DN-000001` | pass |
| 4 | ক্রয় বাতিল আটকানো | সক্রিয় নোট থাকা ক্রয় বাতিল | বাতিল হয় না, কারণ দেখায় | pass |
| 5 | নোট বাতিল | কারণসহ | banner, কারণ ও নাম | pass |
| 6 | supplier দিয়ে বাছা | supplier, তারপর ক্রয় | পণ্যের তালিকা আসে | pass |
| 7 | অনুমতি | `sales` user, দুটি URL | 403 | pass |
| 8 | 375px | তালিকা, ফর্ম, detail | অনুভূমিক scroll নেই | pass |

## যা ঠিক করা হয়েছে
- পরিমাণ ঠিক করার পরও পুরনো error থেকে যেত। automated test দিয়ে প্রমাণিত, browser-এ আবার দেখা হয়নি।
- গড় খরচ নতুন করে হিসাবের সময় opening stock বাদ পড়ত (ক্রয় বাতিলেও)। এখন ধরা হয়।

## পরীক্ষা হয়নি
আসল parallel request (একসাথে ২০টা সেভ); dark mode।
