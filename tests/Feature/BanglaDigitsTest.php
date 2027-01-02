<?php

namespace Tests\Feature;

use App\Domain\Imports\RowCheck;
use App\Livewire\Roles\Index as RolesIndex;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** In Bangla every number inside a message uses Bangla digits; in English nothing changes. */
class BanglaDigitsTest extends TestCase
{
    use RefreshDatabase;

    public static function rules(): array
    {
        return [
            'max' => ['max:150', str_repeat('x', 151), '১৫০', '150'],
            'min' => ['min:12', 'x', '১২', '12'],
            'between' => ['numeric|between:3,10', '50', '১০', '10'],
            'digits_between' => ['digits_between:9,13', '12', '১৩', '13'],
            'gt' => ['numeric|gt:0', '0', '০', '0'],
        ];
    }

    #[DataProvider('rules')]
    public function test_validation_limits_follow_the_language(string $rule, string $value, string $bn, string $en): void
    {
        $message = fn (): string => Validator::make(['name' => $value], ['name' => $rule])->errors()->first('name');

        app()->setLocale('bn');
        $this->assertStringContainsString($bn, $message());
        $this->assertDoesNotMatchRegularExpression('/[0-9]|:(min|max|value)/', $message());

        app()->setLocale('en');
        $this->assertStringContainsString($en, $message());
    }

    public function test_import_row_errors(): void
    {
        app()->setLocale('bn');
        $check = new RowCheck(7, ['name' => 'abcdef', 'price' => '1.23456']);
        $check->text('name', 5);
        $check->number('price', 12, 2);
        $check->fail('sku', 'repeated', ['row' => 12]);
        $text = implode(' ', $check->errors);
        foreach (['৫', '২', '১২'] as $digits) {
            $this->assertStringContainsString($digits, $text);
        }
        $this->assertDoesNotMatchRegularExpression('/[0-9]/', $text);
    }

    public function test_role_counts(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('name', 'Admin')->value('id'));
        app()->setLocale('bn');

        $html = Livewire::actingAs($user)->test(RolesIndex::class)->html();
        $this->assertMatchesRegularExpression('/[০-৯]+ টি অনুমতি/u', $html);
        $this->assertDoesNotMatchRegularExpression('/[0-9] (টি অনুমতি|জন ব্যবহারকারী)/u', $html);
    }
}
