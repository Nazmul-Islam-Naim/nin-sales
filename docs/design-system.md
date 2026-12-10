# Design System (চূড়ান্ত)

**সিদ্ধান্ত:** হালকা, classic, নীল মূল রং। Sidebar সাদা। একটাই accent (amber)। Reference নকশা: [design/design-final-candidate.html](design/design-final-candidate.html) (সব স্ক্রিন এর মতো দেখাবে)।

## ১. মূলনীতি
- **একটাই মূল রং (নীল)**, একটাই accent (amber, শুধু active মেনুর রেখা, সতর্কতা ও ছোট জোর দিতে)। বাকি সব ধূসর-সাদা।
- **রং শুধু অর্থ বহন করে না।** প্রতিটা status-এ আইকন ও লেখা আছে।
- **কম ছায়া, পাতলা রেখা।** গ্রেডিয়েন্ট নেই, emoji নেই। সব আইকন একই সরু line-icon সেট (Lucide/Feather ধরনের)।
- **Spacing:** ৪px ভিত্তি (4, 8, 12, 16, 20, 24, 32)। **Radius:** ৮px (ছোট জিনিসে ৬px)।
- **সংখ্যা** সবসময় ডানে সারিবদ্ধ ও সমান-প্রস্থ (`tabular-nums`)।
- প্রতিটা পাতায় **একটাই মূল বোতাম (primary)**।
- **Motion:** ১৫০ms, `prefers-reduced-motion` মানা।

## ২. রং (হালকা mode)

| token | মান | ব্যবহার |
|---|---|---|
| --bg | #f7f9fc | পাতার পটভূমি |
| --surface | #ffffff | card, table, sidebar |
| --surface-2 | #f3f6fb | table header, input-এর ধূসর অংশ, hover |
| --line | #e8edf4 | পাতলা বিভাজক |
| --line-strong | #d5dde9 | input-এর border |
| --text | #1b2538 | মূল লেখা |
| --text-2 | #4a5870 | দ্বিতীয় লেখা |
| --muted | #72809a | সহায়ক লেখা |
| --primary | #2f5bd6 | মূল বোতাম, লিংক, চার্ট |
| --primary-hover | #2749b3 | |
| --primary-soft | #e9effd | চলতি মেনু, নির্বাচিত চিপ |
| --primary-ink | #2447b8 | soft পটভূমির উপর লেখা |
| --accent | #e08a1e | active মেনুর রেখা, logo |
| --accent-soft / ink | #fdf1dc / #8a5410 | "দাম বদল" চিহ্ন, বারবার খরচের সতর্কতা |
| --ok / soft | #1f8a4c / #e5f6ec | সফল, পৌঁছেছে |
| --warn / soft | #b7791f / #fdf3dc | সতর্কতা, পথে |
| --bad / soft | #c53030 / #fdeaea | ত্রুটি, সীমা ছাড়ানো |

**গাঢ় mode:** একই token-নাম, আলাদা মান (reference ফাইলে `[data-mode=dark]`)। প্রথম সংস্করণে ঐচ্ছিক।

## ৩. Typography
- **Font:** `Fira Sans` (ইংরেজি ও সংখ্যা) + `Noto Sans Bengali` (বাংলা)। Fallback: Segoe UI।
- **মাপ:** ১২ (লেবেল), ১৩, ১৪.৫ (table), ১৫ (মূল), ১৭, ২২–২৪ (পাতার শিরোনাম), ২৮ (KPI সংখ্যা)।
- **ওজন:** ৪০০ মূল, ৫০০ লেবেল, ৬০০ শিরোনাম ও সংখ্যা। Line-height ১.৫৫।
- বাংলা লেখা কখনো ১৪px-এর নিচে নয়।

## ৪. Component নিয়ম

| Component | নিয়ম |
|---|---|
| Sidebar | সাদা, ২৪৮px, চলতি মেনু হালকা নীল পটভূমি + নীল লেখা + বামে amber রেখা। গ্রুপ লেবেল ছোট ধূসর |
| Topbar | ৬৪px, সাদা, breadcrumb, global search (`/`), ভাষা (বাংলা/EN), নোটিফিকেশন, user |
| Page head | বামে শিরোনাম ও উপশিরোনাম, ডানে কাজের বোতাম (শেষটা primary) |
| Card | সাদা, ১px রেখা, ৮px radius, প্রায় ছায়াহীন। শিরোনাম বারে ডানে ছোট লিংক |
| KPI card | ছোট আইকন-বক্স, লেবেল, বড় সংখ্যা, পরিবর্তনের চিপ (তীর + শতাংশ) |
| Table | Header ধূসর, ছোট বড়-হাতের অক্ষরের মতো; সারি hover; সংখ্যা ডানে; sticky header; ছোট স্ক্রিনে আড়াআড়ি scroll |
| Chip/Status | ছোট, গোল, আইকন + লেখা, নরম পটভূমি |
| Input | ৪২px উচ্চতা, ১px রেখা, focus-এ নীল ring; লেবেল সবসময় উপরে, ত্রুটি ঘরের নিচে |
| Button | ৪০px+ উচ্চতা। Primary (নীল ভরা), Secondary (সাদা + রেখা)। Order-এর সংরক্ষণ বোতাম বড় (৪৬px) ও শর্টকাট চিহ্নসহ |
| Banner | credit সীমা ইত্যাদি warning: নরম লাল পটভূমি, আইকন, শিরোনাম + বর্ণনা |
| Progress (credit) | ৬px, নীল; ৮০%+ amber; ১০০%+ লাল |
| Toast | নিচে ডানে, ৪ সেকেন্ডে আপনি-আপনি বন্ধ |
| Empty state | আইকন + এক লাইনের বর্ণনা + একটা বোতাম |
| Loading | skeleton (টাকার সংখ্যা ও table সারির আকার ধরে) |

## ৫. ঘনত্ব
দুটো ঘনত্ব, ব্যবহারকারীর পছন্দ localStorage-এ থাকে:
- **আরামদায়ক** (ডিফল্ট): table সারি পাশ ১২px, card পাশ ২০px।
- **ঘন (compact):** সারি ৭px, card ১৪px। বেশি তথ্য এক পর্দায়।

## ৬. কীবোর্ড (Order ও POS)
`/` খোঁজা · `F2` সংরক্ষণ · `F9` print · `Esc` বাতিল · `Enter` product যোগ · `Tab` পরের ঘর। সব শর্টকাট স্ক্রিনে দেখানো।

## ৭. Responsive
- ≥ ১১০০px: পূর্ণ লেআউট। 
- < ১১০০px: sidebar লুকানো (hamburger), কার্ড ২ কলাম/১ কলাম, table আড়াআড়ি scroll।
- POS ও Order প্রধানত desktop ও ট্যাবলেটের জন্য। মোবাইলে দেখা যাবে, তবে কাজের জন্য নয়।

## ৮. Accessibility
Contrast ≥ ৪.৫:১ (লেখা), ≥ ৩:১ (আইকন, রেখা)। সব interactive অংশে দৃশ্যমান focus ring। আইকন-একা বোতামে `aria-label`। Table-এ `th scope`। ত্রুটি `role="alert"`।

## ৯. Tailwind/Laravel-এ বাস্তবায়ন
- এই token গুলো CSS variable (`:root` ও `[data-mode=dark]`), আর `tailwind.config` এগুলোকে রঙের নাম হিসেবে ব্যবহার করবে (`bg-surface`, `text-muted`, `border-line` ইত্যাদি)। কোনো component-এ raw hex নয়।
- Blade component: `<x-button>`, `<x-card>`, `<x-table>`, `<x-chip>`, `<x-input>`, `<x-kpi>`, `<x-banner>`, `<x-page-head>`।
- আইকন: Blade Icons (Lucide সেট) বা inline SVG।
