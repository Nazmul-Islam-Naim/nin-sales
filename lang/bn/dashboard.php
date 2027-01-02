<?php

// spec: 028-dashboard

return [
    'period' => ['label' => 'সময়', 'today' => 'আজ', 'week' => 'এই সপ্তাহ', 'month' => 'এই মাস'],
    'updated_at' => 'হালনাগাদ: :time', 'refresh' => 'নতুন করে আনুন', 'see' => 'সব দেখুন', 'retry' => 'আবার চেষ্টা করুন', 'lakh' => ' লাখ', 'thousand' => ' হা.',
    'failed' => '":name" আনা যায়নি।',
    'backup_failed' => 'শেষ ব্যাকআপ ব্যর্থ হয়েছে।',
    'actions' => ['order' => 'নতুন অর্ডার', 'pos' => 'পিওএস', 'payment' => 'টাকা আদায়', 'expense' => 'নতুন খরচ'],
    'sections' => [
        'sales' => 'নিট বিক্রি', 'collection' => 'টাকা আদায়', 'profit' => 'নিট লাভ', 'expense' => 'খরচ', 'retailer_due' => 'রিটেইলারের কাছে পাওনা', 'supplier_due' => 'সরবরাহকারীর কাছে দেনা', 'cash' => 'ক্যাশ ও ব্যাংক',
        'chart' => 'দিনের নিট বিক্রি', 'top_products' => 'সেরা পণ্য', 'top_retailers' => 'সেরা রিটেইলার', 'low_stock' => 'কম স্টক', 'expiring' => 'মেয়াদ শেষের পথে', 'over_limit' => 'ক্রেডিট লিমিট পার',
        'oldest_dues' => 'সবচেয়ে পুরোনো বাকি', 'deliveries' => 'ডেলিভারি', 'my_trips' => 'আমার ডেলিভারি', 'recurring' => 'নিয়মিত খরচ বাকি', 'backup' => 'ব্যাকআপ',
    ],
    'notes' => [
        'invoices' => ':nটি ইনভয়েস', 'returns' => 'ফেরত :amount', 'payments' => ':nটি পেমেন্ট', 'shops' => ':nটি দোকান', 'suppliers' => ':nটি সরবরাহকারী', 'profit' => 'কস্ট, খরচ ও বেতন বাদে',
        'qty' => 'পরিমাণ :n', 'deliveries' => ':pendingটি অপেক্ষায়, :wayটি পথে', 'expiring' => ':expiredটি মেয়াদ পার, :soonটি শেষের পথে', 'out' => 'স্টক শেষ', 'left' => ':n আছে', 'min' => 'সর্বনিম্ন :n',
        'expired' => 'মেয়াদ পার', 'expires_today' => 'আজ মেয়াদ শেষ', 'expires_in' => ':n দিন বাকি', 'excess' => ':amount বেশি', 'due_limit' => 'বাকি :due, লিমিট :limit', 'since' => ':date থেকে (:n দিন)',
        'overdue' => ':n দিন দেরি', 'due_today' => 'আজ দিতে হবে',
    ],
    'chart' => ['total' => 'মোট :amount', 'best' => 'সেরা দিন :date, :amount', 'table' => 'টেবিলে দেখুন', 'date' => 'তারিখ', 'net' => 'নিট বিক্রি'],
    'empty' => [
        'products' => 'এখনো কোনো পণ্য নেই।', 'products_text' => 'বিক্রি শুরু করতে একটি পণ্য যোগ করুন।', 'add_product' => 'প্রথম পণ্য যোগ করুন',
        'sales' => 'এখনো বিক্রি নেই।', 'sales_link' => 'প্রথম অর্ডার করুন', 'profit' => 'প্রথম বিক্রির পরে দেখা যাবে।', 'retailer_due' => 'এখনো রিটেইলার নেই।', 'retailer_due_link' => 'রিটেইলার যোগ করুন', 'supplier_due' => 'এখনো সরবরাহকারী নেই।', 'supplier_due_link' => 'সরবরাহকারী যোগ করুন',
        'top' => 'এই সময়ে বিক্রি নেই।', 'low_stock' => 'সব পণ্য সর্বনিম্নের উপরে আছে।', 'expiring' => 'মেয়াদ শেষের পথে কিছু নেই।', 'over_limit' => 'কোনো দোকান লিমিট পার করেনি।', 'oldest_dues' => 'কারও কাছে পাওনা নেই।',
        'deliveries' => 'খোলা ডেলিভারি নেই।', 'my_trips' => 'এখন আপনার কোনো ডেলিভারি নেই।', 'recurring' => 'এই মাসের সব দেওয়া হয়েছে।',
    ],
    'no_access' => ['title' => 'আপনার এখনো কোনো অনুমতি নেই', 'text' => 'অ্যাডমিনকে বলুন আপনার অ্যাকাউন্টে একটি রোল দিতে।'],
];
