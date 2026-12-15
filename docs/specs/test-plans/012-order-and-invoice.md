# Test plan: 012 Order and invoice

Contract v1। Backend: `tests/Feature/InvoicesTest.php` (29)। UI: `tests/Feature/InvoicesUiTest.php` (নতুন, Livewire component)।

| # | criterion | level | layer | test |
|---|---|---|---|---|
| 1 | ইনভয়েস তৈরি, FEFO-তে stock কমে, বাকি = মোট − পরিশোধ | unit | backend | InvoicesTest |
| 2 | দুই লটে ভাগ হলে দুটি সারি | unit | backend | InvoicesTest |
| 3 | stock কম হলে কিছু সেভ হয় না, নম্বর খরচ হয় না, পণ্যের নাম ও মজুদ বলে | unit + component | backend+frontend | InvoicesTest + InvoicesUiTest (বার্তা, কাঁচা key নয়) |
| 4 | মেয়াদোত্তীর্ণ লট কখনো বিক্রি হয় না | unit | backend | InvoicesTest |
| 5 | গ্যাপহীন নম্বর, ব্যর্থ হলে খরচ হয় না, lock-এর অবস্থান | unit | backend | InvoicesTest (সত্যিকারের সমান্তরাল নয়) |
| 6 | দাম বদলাতে `invoice.change_price`; manual ও audit; জাল দাম reject | unit + component | backend+frontend | InvoicesTest + InvoicesUiTest (অনুমতি ছাড়া দাম ঘর বদলায় না) |
| 7 | credit limit পার হলে নিশ্চিতকরণ, ব্লক নয়, snapshot | unit + component | backend+frontend | InvoicesTest + InvoicesUiTest (dialog, নিশ্চিত করে সেভ) |
| 8 | discount (line ও মোট, amount ও percent); below-cost শুধু cost-অধিকারীর | unit + component | backend+frontend | InvoicesTest + InvoicesUiTest (সতর্কতা শুধু অধিকারীর) |
| 9 | `cost_at_sale` অধিকার ছাড়া HTML ও Livewire state-এ নেই | unit + component | backend+frontend | InvoicesTest + InvoicesUiTest (HTML ও public property) |
| 10 | `paid_amount > 0` হলে recorder একবার; paid > মোট reject | unit | backend | InvoicesTest |
| 11, 11b | void: আগের লটে ফেরে, payment reverse, নম্বর থাকে, audit; credit note/delivery থাকলে reject | unit + component | backend+frontend | InvoicesTest + InvoicesUiTest (কারণ ছাড়া বাংলা error) |
| 12 | edit/delete নেই | unit + API | backend | InvoicesTest (route স্ক্যান) |
| 13 | যেকোনো ব্যর্থতায় পুরো rollback | unit | backend | InvoicesTest |
| 14 | দুবার সেভ চাপলে একটি ইনভয়েস | unit + component | backend+frontend | InvoicesTest + InvoicesUiTest |
| 15 | নিষ্ক্রিয় retailer/পণ্য offer বা accept হয় না | unit | backend | InvoicesTest |
| 16 | অনুমতি ছাড়া 403, menu ও বোতাম নেই | API + component | backend+frontend | InvoicesTest + InvoicesUiTest (nav, Void/New order বোতাম) |
| — | Index, Form, Show render (সারি, badge, over-limit flag সহ) | component | frontend | InvoicesUiTest |
| — | "এখন পরিশোধ" ঘর `PaymentRecorder::isAvailable()` মিথ্যা হলে লুকানো, সত্য হলে দেখায় | component | frontend | InvoicesUiTest |
| — | `?retailer=` দিয়ে retailer আগে থেকে বাছা | component | frontend | InvoicesUiTest |
| — | `invoices.*` কাঁচা key দেখায় না (bn ও en) | component | frontend | InvoicesUiTest |

## Not tested
- Keyboard grid (Enter, F2, Esc প্রম্পট), responsive ও visual (শুধু `manual-test`)।
- আসল payment গ্রহণ (spec 013), credit note (014), print (015), delivery (019) ও VAT-এর fiscal year (024)।
