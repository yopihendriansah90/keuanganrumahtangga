<?php

namespace Tests\Feature;

use App\Models\HouseholdIntegration;
use App\Models\TelegramConnection;
use App\Models\User;
use App\Services\DraftExtractor;
use App\Services\Ledger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class HarmoniKasTest extends TestCase
{
    use RefreshDatabase;

    private ?TelegramConnection $telegramBot = null;

    public function test_accounts_and_first_login_are_scoped_to_the_household(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get('/daftar')->assertOk();
        $this->post('/daftar', [
            'household' => 'Keluarga Test', 'name' => 'Arif', 'email' => 'arif@example.com',
            'password' => 'password-kuat', 'password_confirmation' => 'password-kuat',
        ])->assertRedirect('/');
        $this->get('/keluarga')->assertOk()->assertSee('Langganan Gratis');
        $this->post('/keluarga/istri', ['name' => 'Nisa', 'email' => 'nisa@example.com', 'password' => 'sementara-kuat'])->assertSessionHasNoErrors();
        $this->post('/keluarga/istri', ['name' => 'Istri kedua', 'email' => 'kedua@example.com', 'password' => 'sementara-kuat'])->assertSessionHasErrors('email');
        $this->post('/keluar');
        $this->post('/masuk', ['email' => 'nisa@example.com', 'password' => 'sementara-kuat'])->assertRedirect('/');
        $this->get('/dompet')->assertRedirect('/kata-sandi');
        $this->post('/kata-sandi', [
            'current_password' => 'sementara-kuat', 'password' => 'pengganti-kuat', 'password_confirmation' => 'pengganti-kuat',
        ])->assertRedirect('/');
        $this->get('/keluarga')->assertOk()->assertSee('Keluarga Test')->assertSee('Arif');
        $this->post('/keluarga/istri')->assertForbidden();
    }

    public function test_wallet_permissions_transfers_and_corrections_match_the_monthly_report(): void
    {
        $this->travelTo(now()->setDate(2026, 1, 15));
        $arif = $this->account('arif');
        $nisa = $this->account('nisa', 'istri', $arif->household_id);
        $other = $this->account('other');
        $this->actingAs($arif);
        $source = $this->wallet($arif, 'Operasional', 'bersama', 200000);
        $destination = $this->wallet($nisa, 'Rekening Nisa', 'istri', 10000);
        $foreign = $this->wallet($other, 'Dompet Rahasia', 'bersama', 21000);
        $expense = $this->category($arif, 'expense');
        $income = $this->category($arif, 'income');
        $this->get('/dompet')->assertOk()->assertSee('Rekening Nisa')->assertDontSee('Dompet Rahasia');
        $this->get('/catat')->assertOk()->assertDontSee('Rekening Nisa');
        $this->get('/catat?jenis=transfer')->assertOk()->assertSee('Rekening Nisa');

        $data = ['description' => 'Belanja harian', 'amount' => 30000, 'kind' => 'expense', 'category_id' => $expense];
        $this->post('/catat', $data + ['wallet_id' => $destination])->assertSessionHasErrors('wallet_id');
        $this->post('/catat', $data + ['wallet_id' => $foreign])->assertNotFound();
        $this->post('/catat', $data + ['wallet_id' => $source])->assertRedirect('/buku-kas');
        $this->post('/catat', ['description' => 'Gaji', 'amount' => 50000, 'kind' => 'income', 'category_id' => $income, 'wallet_id' => $source])->assertRedirect('/buku-kas');
        $this->assertDatabaseHas('wallets', ['id' => $source, 'balance' => 220000]);
        $this->post('/transfer', ['description' => 'Transfer keluarga', 'amount' => 50000, 'fee' => 2500, 'wallet_id' => $source, 'target_wallet_id' => $destination])->assertRedirect('/buku-kas');
        $transfer = DB::table('entries')->where('kind', 'transfer')->first();
        $this->assertDatabaseHas('wallets', ['id' => $source, 'balance' => 167500]);
        $this->assertDatabaseHas('wallets', ['id' => $destination, 'balance' => 60000]);
        $january = app(Ledger::class)->report($arif, '2026-01');
        $this->assertSame([50000, 32500, 227500], [$january['income'], $january['expense'], $january['running']]);

        $this->travelTo(now()->setDate(2026, 2, 15));
        $this->actingAs($nisa)->post("/buku-kas/{$transfer->id}/batalkan")->assertForbidden();
        $this->actingAs($arif)->post("/buku-kas/{$transfer->id}/batalkan")->assertSessionHasNoErrors();
        $this->post("/buku-kas/{$transfer->id}/batalkan")->assertSessionHasErrors('entry');
        $this->assertDatabaseHas('wallets', ['id' => $source, 'balance' => 220000]);
        $this->assertDatabaseHas('wallets', ['id' => $destination, 'balance' => 10000]);
        $february = app(Ledger::class)->report($arif, '2026-02');
        $this->assertSame([227500, -2500, 230000], [$february['opening'], $february['expense'], $february['running']]);
        $this->get('/buku-kas?bulan=2026-02')->assertOk()->assertSee('Pratinjau Laporan Keuangan Keluarga')->assertSee('Rp 230.000');
        $this->get('/buku-kas/pdf?bulan=2026-02')->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertDownload('buku-kas-2026-02.pdf');
        $march = app(Ledger::class)->report($arif, '2026-03');
        $this->assertSame([230000, 230000, 0], [$march['opening'], $march['running'], $march['rows']->count()]);
        $this->actingAs($other)->get('/buku-kas?bulan=2026-02')->assertOk()->assertDontSee('Transfer keluarga');
    }

    public function test_cash_entry_modal_returns_to_the_open_page_after_saving_or_validation(): void
    {
        $user = $this->account('arif');
        $wallet = $this->wallet($user, 'Kas Keluarga', 'bersama', 50000);
        $expense = $this->category($user, 'expense');
        $income = $this->category($user, 'income');
        $path = '/buku-kas?bulan='.now()->format('Y-m');
        $action = '/catat?from=ledger&bulan='.now()->format('Y-m');

        $this->actingAs($user)->get($path)->assertSee('id="catat-kas"', false)
            ->assertSee('from=ledger&amp;bulan=', false);
        $this->post($action, [
            'kind' => 'expense', 'description' => 'Bubur', 'amount' => 60000,
            'wallet_id' => $wallet, 'category_id' => $expense,
        ])->assertRedirect($path)->assertSessionHasErrorsIn('catat-kas', 'amount');
        $this->assertDatabaseHas('wallets', ['id' => $wallet, 'balance' => 50000]);
        $this->assertDatabaseCount('entries', 1);
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get($path)->assertSee('data-reopen-dialog', false)->assertSee('value="Bubur"', false);

        $this->post($action, [
            'kind' => 'expense', 'description' => 'Bubur', 'amount' => 10000,
            'wallet_id' => $wallet, 'category_id' => $expense,
        ])->assertRedirect($path)->assertSessionHas('status', 'Catatan kas tersimpan.');
        $this->post('/catat?from=dashboard', [
            'kind' => 'income', 'description' => 'Gaji', 'amount' => 20000,
            'wallet_id' => $wallet, 'category_id' => $income,
        ])->assertRedirect('/')->assertSessionHas('status', 'Catatan kas tersimpan.');
        $this->assertDatabaseHas('wallets', ['id' => $wallet, 'balance' => 60000]);
        $this->post('/catat?from=https%3A%2F%2Fexample.com', [
            'kind' => 'income', 'description' => 'Bonus', 'amount' => 5000,
            'wallet_id' => $wallet, 'category_id' => $income,
        ])->assertRedirect('/buku-kas');
    }

    public function test_wallet_management_edits_only_permitted_details(): void
    {
        $arif = $this->account('arif');
        $nisa = $this->account('nisa', 'istri', $arif->household_id);
        $other = $this->account('other');
        $private = $this->wallet($nisa, 'Kas Nisa', 'istri', 30000);
        $foreign = $this->wallet($other, 'Kas Rahasia', 'bersama', 0);
        $bank = ['type' => 'bank', 'owner' => 'bersama', 'institution' => 'BCA'];

        $this->actingAs($arif);
        $this->post('/dompet', $bank + ['name' => 'Rekening Utama', 'account_number' => '001', 'opening' => 50000])->assertRedirect('/dompet');
        $this->post('/dompet', $bank + ['name' => 'Rekening Cadangan', 'account_number' => '002'])->assertRedirect('/dompet');
        $wallet = DB::table('wallets')->where('name', 'Rekening Utama')->value('id');
        $this->get('/dompet')->assertOk()->assertSee('Kas Nisa')->assertDontSee('Kas Rahasia')
            ->assertDontSee('edit-dompet-'.$private)->assertSee('edit-dompet-'.$wallet);
        $this->patch("/dompet/$private", ['name' => 'Dilarang'])->assertForbidden();
        $this->patch("/dompet/$foreign", ['name' => 'Dilarang'])->assertNotFound();
        $this->patch("/dompet/$wallet", ['name' => 'Rekening Baru', 'institution' => 'BCA', 'account_number' => '002'])
            ->assertRedirect('/dompet')->assertSessionHasErrorsIn("edit-dompet-$wallet", 'account_number');
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get('/dompet')->assertSee('data-reopen-dialog', false)->assertSee('value="Rekening Baru"', false);

        $this->actingAs($nisa)->patch("/dompet/$wallet", [
            'name' => 'Rekening Operasional', 'institution' => 'BCA', 'account_number' => '003',
            'owner' => 'istri', 'type' => 'tunai', 'balance' => 0, 'opening' => 2000,
        ])->assertRedirect('/dompet');
        $this->patch("/dompet/$private", ['name' => 'Kas Pribadi Nisa'])->assertRedirect('/dompet');
        $this->assertDatabaseHas('wallets', $bank + [
            'id' => $wallet, 'name' => 'Rekening Operasional', 'account_number' => '003', 'balance' => 50000,
        ]);
        $this->assertDatabaseHas('entries', ['wallet_id' => $wallet, 'kind' => 'opening', 'amount' => 50000]);
        $this->assertDatabaseCount('entries', 2);
        $this->get('/buku-kas')->assertOk()->assertSee('Rekening Operasional');
    }

    public function test_categories_are_managed_separately_and_keep_their_transaction_kind(): void
    {
        $arif = $this->account('arif');
        $nisa = $this->account('nisa', 'istri', $arif->household_id);
        $other = $this->account('other');
        $expense = $this->category($arif, 'expense');
        $income = $this->category($arif, 'income');
        $foreign = $this->category($other, 'expense');
        DB::table('categories')->where('id', $foreign)->update(['name' => 'Kategori Rahasia']);
        $wallet = $this->wallet($arif, 'Kas', 'bersama', 50000);

        $this->get('/kategori')->assertRedirect(route('login'));
        $this->actingAs($arif)->get('/kategori')->assertOk()->assertSee('Makan')->assertDontSee('Kategori Rahasia');
        $this->get('/dompet')->assertDontSee('tambah-kategori');
        $this->post('/kategori', ['name' => 'Belanja', 'kind' => 'expense'])->assertRedirect('/kategori');
        $this->post('/kategori', ['name' => 'Belanja', 'kind' => 'expense'])
            ->assertRedirect('/kategori')->assertSessionHasErrorsIn('tambah-kategori', 'name');
        $this->post('/catat', [
            'wallet_id' => $wallet, 'category_id' => $expense, 'kind' => 'expense', 'amount' => 10000,
            'description' => 'Bubur',
        ])->assertRedirect('/buku-kas');

        $this->actingAs($nisa)->patch("/kategori/$foreign", ['name' => 'Dilarang'])->assertNotFound();
        $this->patch("/kategori/$expense", ['name' => 'Belanja'])
            ->assertRedirect('/kategori')->assertSessionHasErrorsIn("edit-kategori-$expense", 'name');
        $this->patch("/kategori/$expense", ['name' => 'Gaji', 'kind' => 'income'])->assertRedirect('/kategori');
        $this->assertDatabaseHas('categories', ['id' => $expense, 'name' => 'Gaji', 'kind' => 'expense']);
        $this->assertDatabaseHas('categories', ['id' => $income, 'name' => 'Gaji', 'kind' => 'income']);
        $this->assertDatabaseHas('entries', ['category_id' => $expense, 'kind' => 'expense', 'amount' => 10000]);
        $this->get('/buku-kas')->assertOk()->assertSee('Gaji')->assertSee('Bubur');
    }

    public function test_transfer_without_fees_is_neutral_and_cannot_be_partially_reversed(): void
    {
        $arif = $this->account('arif');
        $nisa = $this->account('nisa', 'istri', $arif->household_id);
        $source = $this->wallet($arif, 'Kas', 'bersama', 200000);
        $destination = $this->wallet($nisa, 'Rekening Nisa', 'istri', 10000);
        $expense = $this->category($arif, 'expense');
        $transfer = ['wallet_id' => $source, 'target_wallet_id' => $destination, 'amount' => 200000, 'description' => 'Transfer'];
        $this->actingAs($arif)->post('/transfer', $transfer + ['fee' => 2500])->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('entries', 2);
        $this->post('/transfer', $transfer)->assertRedirect('/buku-kas');
        $entry = DB::table('entries')->where('kind', 'transfer')->value('id');
        $this->actingAs($nisa)->post('/catat', [
            'wallet_id' => $destination, 'category_id' => $expense, 'kind' => 'expense', 'description' => 'Belanja', 'amount' => 20000,
        ])->assertRedirect('/buku-kas');
        $this->actingAs($arif)->post("/buku-kas/{$entry}/batalkan")->assertSessionHasErrors('amount');
        $this->assertDatabaseHas('wallets', ['id' => $source, 'balance' => 0]);
        $this->assertDatabaseHas('wallets', ['id' => $destination, 'balance' => 190000]);
        $this->assertDatabaseCount('entries', 4);
        $report = app(Ledger::class)->report($arif, now()->format('Y-m'));
        $this->assertSame([0, 20000, 190000], [$report['income'], $report['expense'], $report['running']]);
    }

    public function test_goal_progress_uses_the_dedicated_wallet_and_failed_debits_leave_no_entries(): void
    {
        $user = $this->account('arif');
        $this->actingAs($user);
        $source = $this->wallet($user, 'Kas', 'bersama', 2500000);
        $target = $this->wallet($user, 'Khusus', 'bersama', 0);
        $category = $this->category($user, 'expense');
        $this->post('/tabungan', ['name' => 'Renovasi', 'target' => 100000000, 'wallet_id' => $target])->assertSessionHasNoErrors();
        $this->post('/tabungan', ['name' => 'Target lain', 'target' => 1000000, 'wallet_id' => $target])->assertSessionHasErrorsIn('buat-target', 'wallet_id');
        $goal = DB::table('goals')->where('wallet_id', $target)->value('id');
        $url = "/tabungan/{$goal}/mutasi";
        $this->post($url, ['direction' => 'deposit', 'amount' => 2000000, 'wallet_id' => $source])->assertSessionHasNoErrors();
        $this->post($url, ['direction' => 'withdraw', 'amount' => 500000, 'wallet_id' => $source])->assertSessionHasNoErrors();
        $this->get('/tabungan')->assertOk()->assertSee('1,5% tercapai');
        $this->post('/catat', ['kind' => 'expense', 'description' => 'Gagal', 'amount' => 1, 'wallet_id' => $target, 'category_id' => $category])->assertSessionHasErrors('wallet_id');
        $this->post('/catat', ['kind' => 'expense', 'description' => 'Gagal', 'amount' => 1000001, 'wallet_id' => $source, 'category_id' => $category])->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('entries', 3);
        $this->assertDatabaseHas('wallets', ['id' => $target, 'balance' => 1500000]);
    }

    public function test_telegram_pairing_receipt_review_replays_and_unlink(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.telegram.org/bottest/getFile' => Http::response(['ok' => true, 'result' => ['file_path' => 'photos/receipt.jpg']]),
            'https://api.telegram.org/file/bottest/photos/receipt.jpg' => Http::response("\xFF\xD8\xFF"),
            'https://api.telegram.org/bottest/*' => Http::response(['ok' => true]),
        ]);
        $this->partialMock(DraftExtractor::class)->shouldReceive('extract')->with(null, "\xFF\xD8\xFF", \Mockery::any())->twice()->andReturn([
            'kind' => 'expense', 'amount' => 95000, 'description' => 'Belanja nota', 'category' => 'Makan',
        ]);
        $user = $this->account('arif');
        $this->telegramBot = TelegramConnection::create(['household_id' => $user->household_id, 'bot_id' => 100001, 'username' => 'test_bot', 'public_id' => (string) Str::uuid(), 'bot_token' => 'test', 'webhook_secret' => 'test-secret', 'status' => 'active']);
        HouseholdIntegration::create(['household_id' => $user->household_id, 'telegram_connection_id' => $this->telegramBot->id, 'groq_key' => 'tenant-key']);
        $wallet = $this->wallet($user, 'Kas', 'bersama', 200000);
        $this->category($user, 'expense');
        $this->actingAs($user)->post('/telegram/kode')->assertSessionHas('pair_code');
        $code = session('pair_code');
        $this->travel(11)->minutes();
        $this->message(12, ['text' => '/tautkan '.$code]);
        $this->assertDatabaseCount('telegram_links', 0);
        $this->actingAs($user)->post('/telegram/kode')->assertSessionHas('pair_code');
        $code = session('pair_code');
        $this->postJson('/webhooks/telegram', [])->assertForbidden();
        $this->message(1, ['text' => '/tautkan '.$code], type: 'group');
        $this->assertDatabaseCount('telegram_links', 0);
        $this->message(2, ['text' => '/tautkan '.$code]);
        $this->assertDatabaseHas('telegram_links', ['user_id' => $user->id, 'telegram_id' => '101']);
        $this->assertDatabaseCount('telegram_codes', 0);
        $this->message(13, ['text' => '/tautkan '.$code], sender: 102);
        $this->assertDatabaseCount('telegram_links', 1);
        $photo = ['photo' => [['file_id' => 'receipt']]];
        $this->message(3, $photo);
        $this->message(3, $photo);
        $this->assertDatabaseCount('telegram_drafts', 1);
        $this->assertDatabaseCount('entries', 1);
        $draft = DB::table('telegram_drafts')->first();
        $this->telegramCallback(4, "d:{$draft->id}:1:p:1:{$wallet}", 102);
        $this->telegramCallback(5, "d:{$draft->id}:".DB::table('telegram_drafts')->where('id', $draft->id)->value('version').':c', 102);
        $this->assertDatabaseCount('entries', 1);
        $this->telegramCallback(6, "d:{$draft->id}:1:p:1:{$wallet}");
        $this->message(7, ['text' => "/koreksi {$draft->id} 90rb Belanja ditinjau"]);
        $this->telegramCallback(8, "d:{$draft->id}:".DB::table('telegram_drafts')->where('id', $draft->id)->value('version').':c');
        $this->telegramCallback(9, "d:{$draft->id}:".DB::table('telegram_drafts')->where('id', $draft->id)->value('version').':c');
        $this->assertDatabaseHas('entries', ['amount' => 90000, 'description' => 'Belanja ditinjau']);
        $this->assertDatabaseHas('wallets', ['id' => $wallet, 'balance' => 110000]);
        $this->get('/buku-kas')->assertOk()->assertSee('Belanja ditinjau');
        $this->message(10, $photo);
        $second = DB::table('telegram_drafts')->where('update_id', 10)->value('id');
        $this->post('/telegram/putus')->assertSessionHasNoErrors();
        $this->telegramCallback(11, "d:{$second}:1:c");
        $this->assertDatabaseCount('telegram_drafts', 0);
        $this->assertDatabaseCount('entries', 2);
    }

    private function account(string $name, string $role = 'suami', ?int $household = null): User
    {
        $household ??= DB::table('households')->insertGetId(['name' => 'Keluarga '.$name]);

        return User::factory()->create(['name' => $name, 'household_id' => $household, 'role' => $role]);
    }

    private function wallet(User $user, string $name, string $owner, int $balance): int
    {
        app(Ledger::class)->createWallet($user, ['name' => $name, 'owner' => $owner, 'type' => 'tunai', 'opening' => $balance]);

        return DB::table('wallets')->where('household_id', $user->household_id)->where('name', $name)->value('id');
    }

    private function category(User $user, string $kind): int
    {
        return DB::table('categories')->insertGetId(['household_id' => $user->household_id, 'kind' => $kind, 'name' => $kind === 'expense' ? 'Makan' : 'Gaji']);
    }

    private function message(int $id, array $fields, int $sender = 101, string $type = 'private'): void
    {
        $this->webhook($id, ['message' => $fields + ['chat' => ['id' => $sender, 'type' => $type], 'from' => ['id' => $sender]]]);
    }

    private function telegramCallback(int $id, string $data, int $sender = 101): void
    {
        $this->webhook($id, ['callback_query' => ['id' => (string) $id, 'from' => ['id' => $sender], 'data' => $data, 'message' => ['chat' => ['id' => $sender, 'type' => 'private']]]]);
    }

    private function webhook(int $id, array $fields): void
    {
        $this->postJson('/webhooks/telegram/'.$this->telegramBot->public_id, ['update_id' => $id] + $fields, ['X-Telegram-Bot-Api-Secret-Token' => 'test-secret'])->assertNoContent();
    }
}
