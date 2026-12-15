<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class StockVerify extends Command
{
    protected $signature = 'stock:verify';

    protected $description = 'Compare lot totals with movement totals per product (reports only, never writes)';

    public function handle(): int
    {
        $lots = DB::table('stock_lots')->groupBy('product_id')->selectRaw('product_id, sum(quantity) as q')->pluck('q', 'product_id');
        $moves = DB::table('stock_movements')->groupBy('product_id')->selectRaw('product_id, sum(quantity) as q')->pluck('q', 'product_id');
        $bad = 0;
        foreach ($lots->keys()->merge($moves->keys())->unique() as $id) {
            $l = number_format((float) ($lots[$id] ?? 0), 3, '.', '');
            $m = number_format((float) ($moves[$id] ?? 0), 3, '.', '');
            if ($l !== $m) {
                $bad++;
                $this->error("product $id: lots $l, movements $m");
            }
        }
        $bad ? $this->error("$bad product(s) differ") : $this->info('Stock is consistent.');

        return $bad ? self::FAILURE : self::SUCCESS;
    }
}
