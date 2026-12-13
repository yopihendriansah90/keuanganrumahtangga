<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ledger;
use App\Support\Rupiah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RupiahTest extends TestCase
{
    use RefreshDatabase;

    public function test_parser_keeps_whole_rupiah_exact_and_rejects_ambiguous_values(): void
    {
        foreach (['1000000', '1.000.000', 'Rp 1.000.000', " Rp\u{00a0}1.000.000 ", 1000000, '0001000000'] as $value) {
            $this->assertSame('1000000', Rupiah::digits($value));
            $this->assertSame('1.000.000', Rupiah::input($value));
        }
        $this->assertSame('0', Rupiah::digits('000'));
        $this->assertSame('999999999999999', Rupiah::digits('999.999.999.999.999'));
        foreach ($this->invalidAmounts() as $value) {
            $this->assertNull(Rupiah::digits($value));
        }
        $this->assertSame('1,50', Rupiah::input('1,50'));
        $this->assertSame('', Rupiah::input(null));
    }

    public function test_plain_and_formatted_requests_have_identical_financial_results(): void
    {
        foreach (['integer', 'plain', 'grouped', 'prefixed'] as $style) {
            $money = fn (int $value) => match ($style) {
                'integer' => $value,
                'plain' => (string) $value,
                'grouped' => number_format($value, 0, ',', '.'),
                'prefixed' => 'Rp '.number_format($value, 0, ',', '.'),
            };
            $user = $this->account($style);
            $this->actingAs($user);
            $this->post('/dompet', ['name' => 'Kas', 'type' => 'tunai', 'owner' => 'bersama', 'opening' => $money(1000000)])
                ->assertRedirect('/dompet')->assertSessionHasNoErrors();
            $source = DB::table('wallets')->where('household_id', $user->household_id)->value('id');
            $destination = $this->wallet($user, 'Tujuan');
            $saving = $this->wallet($user, 'Tabungan');
            foreach (['income' => 100000, 'expense' => 50000] as $kind => $amount) {
                $category = DB::table('categories')->insertGetId(['household_id' => $user->household_id, 'name' => $kind, 'kind' => $kind]);
                $this->post('/catat', ['kind' => $kind, 'description' => $kind, 'wallet_id' => $source, 'category_id' => $category, 'amount' => $money($amount)])
                    ->assertRedirect('/buku-kas')->assertSessionHasNoErrors();
            }
            $this->post('/transfer', ['description' => 'Transfer', 'wallet_id' => $source, 'target_wallet_id' => $destination, 'amount' => $money(50000), 'fee' => $money(2500)])
                ->assertRedirect('/buku-kas')->assertSessionHasNoErrors();
            $this->assertDatabaseHas('wallets', ['id' => $source, 'balance' => 997500]);
            $this->assertDatabaseHas('wallets', ['id' => $destination, 'balance' => 50000]);
            $transfer = DB::table('entries')->where('household_id', $user->household_id)->where('kind', 'transfer')->value('id');
            $this->post("/buku-kas/$transfer/batalkan")->assertSessionHasNoErrors();
            $this->post('/tabungan', ['name' => 'Renovasi', 'wallet_id' => $saving, 'target' => $money(1000000)])
                ->assertSessionHasNoErrors();
            $goal = DB::table('goals')->where('wallet_id', $saving)->value('id');
            foreach (['deposit' => 200000, 'withdraw' => 50000] as $direction => $amount) {
                $this->post("/tabungan/$goal/mutasi", ['direction' => $direction, 'wallet_id' => $source, 'amount' => $money($amount)])
                    ->assertSessionHasNoErrors();
            }
            $this->assertDatabaseHas('wallets', ['id' => $source, 'balance' => 900000]);
            $this->assertDatabaseHas('wallets', ['id' => $saving, 'balance' => 150000]);
            $this->assertDatabaseHas('goals', ['id' => $goal, 'target' => 1000000]);
            $report = app(Ledger::class)->report($user, now()->format('Y-m'));
            $this->assertSame([100000, 50000, 1050000], [$report['income'], $report['expense'], $report['running']]);
            $this->get('/buku-kas')->assertOk()->assertSee('Rp 1.050.000');
        }
    }

    public function test_invalid_formats_are_rejected_by_every_money_endpoint_without_writes(): void
    {
        $user = $this->account('invalid');
        $this->actingAs($user);
        $source = $this->wallet($user, 'Kas', 1000000);
        $destination = $this->wallet($user, 'Tujuan');
        $saving = $this->wallet($user, 'Tabungan');
        $category = DB::table('categories')->insertGetId(['household_id' => $user->household_id, 'name' => 'Makan', 'kind' => 'expense']);
        $this->post('/tabungan', ['name' => 'Target', 'wallet_id' => $saving, 'target' => 1000000])->assertSessionHasNoErrors();
        $goal = DB::table('goals')->value('id');
        $routes = [
            ['/dompet', 'opening', 'tambah-dompet', ['name' => 'Baru', 'type' => 'tunai', 'owner' => 'bersama']],
            ['/catat', 'amount', 'default', ['kind' => 'expense', 'description' => 'Makan', 'wallet_id' => $source, 'category_id' => $category]],
            ['/transfer', 'amount', 'default', ['description' => 'Transfer', 'wallet_id' => $source, 'target_wallet_id' => $destination]],
            ['/transfer', 'fee', 'default', ['description' => 'Transfer', 'wallet_id' => $source, 'target_wallet_id' => $destination, 'amount' => 1]],
            ['/tabungan', 'target', 'buat-target', ['name' => 'Baru', 'wallet_id' => $destination]],
            ["/tabungan/$goal/mutasi", 'amount', "mutasi-tabungan-$goal", ['direction' => 'deposit', 'wallet_id' => $source]],
        ];
        foreach ($routes as [$url, $field, $bag, $data]) {
            foreach ([...$this->invalidAmounts(), '1000000000000000', '1.000.000.000.000.000'] as $value) {
                $this->post($url, $data + [$field => $value])->assertSessionHasErrorsIn($bag, $field);
            }
            if (in_array($field, ['amount', 'target'], true)) {
                foreach (['', null, '0'] as $value) {
                    $this->post($url, $data + [$field => $value])->assertSessionHasErrorsIn($bag, $field);
                }
            }
        }
        $this->assertDatabaseCount('entries', 1);
        $this->assertDatabaseCount('wallets', 3);
        $this->assertDatabaseCount('goals', 1);
        $this->assertDatabaseHas('wallets', ['id' => $source, 'balance' => 1000000]);
    }

    public function test_zero_optional_amounts_and_maximum_are_supported_and_account_numbers_are_untouched(): void
    {
        $user = $this->account('limits');
        $this->actingAs($user);
        foreach (['', null, '0', 'Rp 0'] as $index => $opening) {
            $this->post('/dompet', ['name' => "Kas $index", 'type' => 'tunai', 'owner' => 'bersama', 'opening' => $opening])
                ->assertSessionHasNoErrors();
        }
        $this->post('/dompet', ['name' => 'Bank', 'type' => 'bank', 'owner' => 'bersama', 'institution' => 'BCA', 'account_number' => '001.000', 'opening' => '999.999.999.999.999'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('wallets', ['name' => 'Bank', 'account_number' => '001.000', 'balance' => 999999999999999]);
        $source = DB::table('wallets')->where('name', 'Bank')->value('id');
        $destination = DB::table('wallets')->where('name', 'Kas 0')->value('id');
        foreach (['', null, '0', 'Rp 0'] as $fee) {
            $this->post('/transfer', ['description' => 'Tanpa biaya', 'wallet_id' => $source, 'target_wallet_id' => $destination, 'amount' => '1.000', 'fee' => $fee])
                ->assertSessionHasNoErrors();
        }
        $this->assertDatabaseHas('wallets', ['id' => $destination, 'balance' => 4000]);
        $this->assertSame(0, (int) DB::table('entries')->sum('fee'));
    }

    public function test_validation_restores_only_the_submitted_goal_form(): void
    {
        $user = $this->account('restore');
        $this->actingAs($user);
        $source = $this->wallet($user, 'Kas', 1000);
        $this->wallet($user, 'Cadangan');
        DB::table('categories')->insert(['household_id' => $user->household_id, 'name' => 'Makan', 'kind' => 'expense']);
        foreach (['Pertama', 'Kedua'] as $name) {
            $wallet = $this->wallet($user, $name);
            $this->post('/tabungan', ['name' => $name, 'wallet_id' => $wallet, 'target' => '1.000.000'])->assertSessionHasNoErrors();
        }
        [$first, $second] = DB::table('goals')->orderBy('id')->pluck('id')->all();
        $this->from('/tabungan')->post("/tabungan/$first/mutasi", ['wallet_id' => $source, 'direction' => 'deposit', 'amount' => 'Rp 2.000'])
            ->assertRedirect('/tabungan')->assertSessionHasErrorsIn("mutasi-tabungan-$first", 'amount')
            ->assertSessionHasInput('amount', '2000');
        $html = $this->withCookie(config('session.cookie'), session()->getId())
            ->get('/tabungan')->assertOk()->getContent();
        $this->assertInputValue($html, "mutasi-tabungan-$first-amount", '2.000');
        $this->assertInputValue($html, "mutasi-tabungan-$second-amount", '');
        $this->assertInputValue($html, 'buat-target-target', '');
        $this->assertInputValue($html, 'catat-kas-amount', '');

        $this->from('/tabungan')->post('/tabungan', ['name' => 'Nama tetap', 'wallet_id' => $source, 'target' => '1,50'])
            ->assertRedirect('/tabungan')->assertSessionHasErrorsIn('buat-target', 'target');
        $html = $this->withCookie(config('session.cookie'), session()->getId())
            ->get('/tabungan')->assertOk()->assertSee('value="Nama tetap"', false)->getContent();
        $this->assertInputValue($html, 'buat-target-target', '1,50');
        $this->assertInputValue($html, "mutasi-tabungan-$first-amount", '');
    }

    public function test_formatted_amounts_do_not_bypass_permissions_or_insufficient_funds(): void
    {
        $user = $this->account('arif');
        $other = $this->account('lain');
        $source = $this->wallet($user, 'Kas', 1000);
        $wife = User::factory()->create(['household_id' => $user->household_id, 'role' => 'istri']);
        $private = $this->wallet($wife, 'Pribadi istri', 1000, 'istri');
        $foreign = $this->wallet($other, 'Rahasia', 1000);
        $category = DB::table('categories')->insertGetId(['household_id' => $user->household_id, 'name' => 'Makan', 'kind' => 'expense']);
        $data = ['kind' => 'expense', 'description' => 'Makan', 'category_id' => $category, 'amount' => 'Rp 2.000'];
        $this->actingAs($user)->post('/catat', $data + ['wallet_id' => $source])->assertSessionHasErrors('amount');
        $this->post('/catat', $data + ['wallet_id' => $private])->assertSessionHasErrors('wallet_id');
        $this->post('/catat', $data + ['wallet_id' => $foreign])->assertNotFound();
        $this->get('/dompet')->assertDontSee('Rahasia');
        $this->assertDatabaseCount('entries', 3);
        $this->assertDatabaseHas('wallets', ['id' => $source, 'balance' => 1000]);
    }

    public function test_display_formats_zero_negative_and_long_amounts_and_pdf_uses_the_same_component(): void
    {
        foreach ([0 => 'Rp 0', -1000000 => '−Rp 1.000.000', 999999999999999 => 'Rp 999.999.999.999.999'] as $value => $expected) {
            $this->assertStringContainsString($expected, Blade::render('<x-amount :value="$value" />', compact('value')));
        }
        $user = $this->account('pdf');
        $this->wallet($user, 'Kas', 1000000);
        $this->actingAs($user)->get('/buku-kas')->assertOk()->assertSee('Rp 1.000.000');
        $this->get('/buku-kas/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    private function invalidAmounts(): array
    {
        return ['1.00', '1.0000', '1,000', '1.000,00', '1,50', '-1000', '−1.000', '+1000', '1e6', '50rb', 'abc1000', '1 000', 'Rp', '0.001', [], true, 1.5, 1000.0];
    }

    private function account(string $name): User
    {
        $household = DB::table('households')->insertGetId(['name' => $name]);

        return User::factory()->create(['household_id' => $household, 'role' => 'suami']);
    }

    private function wallet(User $user, string $name, int $balance = 0, string $owner = 'bersama'): int
    {
        app(Ledger::class)->createWallet($user, ['name' => $name, 'owner' => $owner, 'type' => 'tunai', 'opening' => $balance]);

        return DB::table('wallets')->where('household_id', $user->household_id)->where('name', $name)->value('id');
    }

    private function assertInputValue(string $html, string $id, string $expected): void
    {
        $this->assertSame(1, preg_match('/<input\b[^>]*id="'.preg_quote($id, '/').'"[^>]*>/', $html, $match));
        $this->assertStringContainsString('value="'.$expected.'"', $match[0]);
    }
}
