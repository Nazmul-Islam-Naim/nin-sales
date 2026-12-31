<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ExpenseCategorySeeder extends Seeder
{
    /** Only fills an empty table, so renamed or deleted categories never come back. */
    public function run(): void
    {
        if (DB::table('expense_categories')->exists()) {
            return;
        }

        $rows = [
            ['Shop rent', 'দোকান ভাড়া', false],
            ['Electricity', 'বিদ্যুৎ', false],
            ['Vehicle and fuel', 'গাড়ি ও জ্বালানি', false],
            ['Courier', 'কুরিয়ার', true],
            ['Tea and snacks', 'চা-নাস্তা', false],
            ['Repairs', 'মেরামত', false],
        ];

        DB::table('expense_categories')->insert(array_map(fn (array $r) => [
            'name_en' => $r[0], 'name_bn' => $r[1], 'is_system' => $r[2], 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ], $rows));
    }
}
