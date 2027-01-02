<?php

namespace Tests\Feature;

use App\Domain\Invoices\NumberAllocator;
use App\Domain\Purchases\PurchaseNumbers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * SQLite cannot show a MySQL deadlock, so this guards its cause: INSERT IGNORE takes a shared lock on a counter another user
 * has just created, and 18 of 20 parallel first saves then failed. Checked by hand on MySQL 8.4, see test report 021.
 */
class NumberCountersTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_first_number_is_taken_without_insert_ignore(): void
    {
        DB::enableQueryLog();
        $numbers = DB::transaction(fn () => [NumberAllocator::next('first'), NumberAllocator::next('first'), NumberAllocator::next('first', '2027')]);
        $purchases = DB::transaction(fn () => [PurchaseNumbers::next('first', 'P'), PurchaseNumbers::next('first', 'P')]);

        $this->assertSame([1, 2, 1], $numbers);
        $this->assertStringEndsWith('1', $purchases[0]);
        $this->assertStringEndsWith('2', $purchases[1]);
        foreach (DB::getQueryLog() as $query) {
            $this->assertStringNotContainsStringIgnoringCase('ignore', $query['query']);
        }
    }

    public function test_no_service_creates_a_counter_with_insert_ignore(): void
    {
        foreach (glob(app_path('Domain/*/*.php')) as $file) {
            $this->assertDoesNotMatchRegularExpression("/counters'\)->insertOrIgnore/", file_get_contents($file), $file);
        }
    }
}
