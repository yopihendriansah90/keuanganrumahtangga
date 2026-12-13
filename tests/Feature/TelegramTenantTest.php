<?php

namespace Tests\Feature;

use App\Jobs\ProcessTelegramUpdate;
use App\Models\HouseholdIntegration;
use App\Models\TelegramConnection;
use App\Models\User;
use App\Services\Ledger;
use App\Services\TelegramBot;
use App\Services\TelegramIntentExtractor;
use App\Services\TelegramWorkflow;
use App\Services\TenantAi;
use App\Services\TenantIntegrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\AiManager;
use Laravel\Ai\AnonymousAgent;
use Laravel\Ai\Events\PromptingAgent;
use RuntimeException;
use Tests\TestCase;

class TelegramTenantTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 100;

    private bool $invalidBot = false;

    private bool $failNextSend = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.webhook_base_url' => 'https://harmoni.example.test']);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.telegram.org/*' => function (Request $request) {
                if ($this->failNextSend && str_ends_with($request->url(), '/sendMessage')) {
                    $this->failNextSend = false;

                    return Http::response(['ok' => false], 503);
                }
                if (str_contains($request->url(), '/getMe')) {
                    if ($this->invalidBot) {
                        return Http::response(['ok' => false], 401);
                    }
                    preg_match('~/bot(\d+):~', $request->url(), $match);

                    return Http::response(['ok' => true, 'result' => ['id' => (int) ($match[1] ?? 0), 'is_bot' => true, 'username' => 'family_'.($match[1] ?? '0').'_bot']]);
                }

                return Http::response(['ok' => true, 'result' => true]);
            },
            'https://api.groq.com/openai/v1/models' => Http::response(['data' => [['id' => 'vision-test']]]),
        ]);
    }

    public function test_settings_encrypt_credentials_and_restrict_configuration_to_husband(): void
    {
        $user = $this->account('A');
        $bot = $this->configure($user, 111);
        $this->actingAs($user)->put('/telegram/ai', ['groq_key' => 'gsk_tenant_A'])->assertSessionHasNoErrors();
        $integration = HouseholdIntegration::where('household_id', $user->household_id)->first();
        $this->assertSame('gsk_tenant_A', $integration->groq_key);
        $this->assertNotSame('gsk_tenant_A', DB::table('household_integrations')->value('groq_key'));
        $this->assertNotSame('111:token', DB::table('telegram_connections')->value('bot_token'));
        $this->assertArrayNotHasKey('bot_token', $bot->toArray());
        $this->assertArrayNotHasKey('groq_key', $integration->toArray());
        $this->get('/telegram')->assertOk()->assertSee('@family_111_bot')->assertDontSee('111:token')->assertDontSee('gsk_tenant_A');
        $this->post('/telegram/ai/uji')->assertSessionHasNoErrors();
        $this->assertSame('verified', $integration->refresh()->ai_status);
        $wife = $this->account('Istri', 'istri', $user->household_id);
        $this->actingAs($wife)->get('/telegram')->assertOk()->assertDontSee('name="bot_token"', false)->assertDontSee('name="groq_key"', false);
        $this->post('/telegram/bot', ['bot_token' => '222:token'])->assertForbidden();
        $this->put('/telegram/ai', ['groq_key' => 'forbidden'])->assertForbidden();
        $this->post('/telegram/ai/uji')->assertForbidden();
        $this->delete('/telegram/bot')->assertForbidden();
        $other = $this->account('B');
        $this->actingAs($other)->from('/telegram')->post('/telegram/bot', ['bot_token' => '111:token'])
            ->assertSessionHasErrors('bot_token')->assertSessionMissing('_old_input.bot_token');
        $this->assertSame(1, TelegramConnection::count());
    }

    public function test_invalid_configuration_pending_webhook_and_secret_flash_are_safe(): void
    {
        $user = $this->account('A');
        $this->invalidBot = true;
        $this->actingAs($user)->from('/telegram')->post('/telegram/bot', ['bot_token' => 'secret-invalid'])
            ->assertSessionHasErrors('bot_token')->assertSessionMissing('_old_input.bot_token');
        $this->assertSame(0, TelegramConnection::count());
        $this->put('/telegram/ai', ['groq_key' => str_repeat('s', 513)])->assertSessionHasErrors('groq_key')->assertSessionMissing('_old_input.groq_key');
        $this->post('/telegram/kode')->assertStatus(409);
        $this->invalidBot = false;
        config(['services.telegram.webhook_base_url' => null]);
        $this->post('/telegram/bot', ['bot_token' => '333:token'])->assertSessionHasNoErrors();
        $this->assertSame('pending', TelegramConnection::first()->status);
        $this->post('/telegram/kode')->assertStatus(409);
    }

    public function test_pairing_codes_and_identical_update_ids_are_scoped_per_bot(): void
    {
        $a = $this->account('A');
        $b = $this->account('B');
        $botA = $this->configure($a, 111);
        $botB = $this->configure($b, 222);
        $codeA = $this->code($a);
        $this->message($botB, '/tautkan '.$codeA, 101, 1);
        $this->assertDatabaseHas('telegram_codes', ['user_id' => $a->id, 'digest' => hash('sha256', $codeA)]);
        $this->message($botA, '/tautkan '.$codeA, 101, 1);
        $this->message($botB, '/tautkan '.$this->code($b), 101, 2);
        $this->assertDatabaseCount('telegram_links', 2);
        $this->assertDatabaseHas('telegram_links', ['telegram_connection_id' => $botA->id, 'user_id' => $a->id, 'telegram_id' => '101']);
        $this->assertDatabaseHas('telegram_links', ['telegram_connection_id' => $botB->id, 'user_id' => $b->id, 'telegram_id' => '101']);
        $this->message($botA, '/menu', 101, 9);
        $this->message($botB, '/menu', 101, 9);
        $this->message($botA, '/menu', 101, 9);
        $this->assertSame(2, DB::table('telegram_bot_updates')->where('update_id', 9)->count());
        $this->postJson('/webhooks/telegram', [])->assertForbidden();
        $this->postJson('/webhooks/telegram/'.$botA->public_id, [], ['X-Telegram-Bot-Api-Secret-Token' => $botB->webhook_secret])->assertForbidden();
    }

    public function test_members_pair_independently_and_unlinking_one_does_not_affect_the_other(): void
    {
        $user = $this->account('A');
        $wife = $this->account('Istri', 'istri', $user->household_id);
        $bot = $this->configure($user, 111);
        $code = $this->code($user);
        $this->travel(11)->minutes();
        $this->message($bot, '/tautkan '.$code);
        $this->assertDatabaseCount('telegram_links', 0);
        $this->pair($bot, $user, 101);
        $this->pair($bot, $wife, 102);
        $this->cb($bot, 'new:category_create', 101);
        $this->cb($bot, 'new:category_create', 102);
        $this->assertDatabaseCount('telegram_drafts', 2);
        $this->actingAs($wife)->post('/telegram/putus')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('telegram_links', 1);
        $this->assertDatabaseCount('telegram_drafts', 1);
        $this->assertDatabaseHas('telegram_links', ['user_id' => $user->id]);
    }

    public function test_rotation_and_replacement_invalidate_old_work_without_touching_other_tenants(): void
    {
        $a = $this->account('A');
        $b = $this->account('B');
        $bot = $this->configure($a, 111);
        $other = $this->configure($b, 222);
        $this->pair($bot, $a);
        $this->pair($other, $b);
        $this->cb($bot, 'new:category_create');
        $draft = DB::table('telegram_drafts')->where('telegram_connection_id', $bot->id)->first();
        $oldVersion = $bot->version;
        $link = DB::table('telegram_links')->where('telegram_connection_id', $bot->id)->value('id');
        $oldSecret = $bot->webhook_secret;
        $this->actingAs($a)->post('/telegram/bot', ['bot_token' => '111:rotated'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('telegram_links', ['id' => $link]);
        $this->assertDatabaseHas('telegram_drafts', ['id' => $draft->id, 'state' => 'cancelled']);
        $this->postJson('/webhooks/telegram/'.$bot->public_id, [], ['X-Telegram-Bot-Api-Secret-Token' => $oldSecret])->assertForbidden();
        $job = new ProcessTelegramUpdate(999, '101', $link, null, null, 'new:category_create', null, $bot->id, $oldVersion);
        $job->handle(app(TelegramBot::class));
        $this->assertDatabaseCount('telegram_drafts', 1);
        $this->post('/telegram/bot', ['bot_token' => '333:new'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('telegram_links', ['telegram_connection_id' => $bot->id]);
        $this->assertDatabaseHas('telegram_links', ['telegram_connection_id' => $other->id]);
        $this->assertSame('disabled', $bot->refresh()->status);
        $this->assertSame('active', $other->refresh()->status);
        $this->postJson('/webhooks/telegram/'.$bot->public_id, [], ['X-Telegram-Bot-Api-Secret-Token' => $bot->webhook_secret])->assertForbidden();
    }

    public function test_menu_collects_fields_without_ai_and_protects_active_drafts_and_old_buttons(): void
    {
        $user = $this->account('A');
        $bot = $this->configure($user, 111);
        $this->pair($bot, $user);
        HouseholdIntegration::where('household_id', $user->household_id)->first()->update(['groq_key' => null]);
        $this->mock(TelegramIntentExtractor::class)->shouldNotReceive('extract');
        $this->message($bot, '/menu');
        $this->cb($bot, 'new:wallet_create');
        $draft = DB::table('telegram_drafts')->first();
        $this->message($bot, 'Kas baru');
        $this->pick($bot, $user, $draft->id, 'tunai');
        $this->pick($bot, $user, $draft->id, 'bersama');
        $draft = DB::table('telegram_drafts')->find($draft->id);
        $this->assertSame('ready', $draft->state);
        $this->cb($bot, 'new:category_create');
        $this->assertDatabaseCount('telegram_drafts', 1);
        $this->cb($bot, 'd:'.$draft->id.':1:c');
        $this->assertDatabaseCount('wallets', 0);
        $this->confirm($bot, $draft->id);
        $this->confirm($bot, $draft->id);
        $this->assertDatabaseHas('wallets', ['name' => 'Kas baru', 'balance' => 0]);
        $this->assertDatabaseCount('wallets', 1);
        $this->cb($bot, 'new:category_create');
        $this->travel(16)->minutes();
        $expired = DB::table('telegram_drafts')->orderByDesc('id')->first();
        $this->confirm($bot, $expired->id);
        $this->assertDatabaseCount('categories', 0);
        $this->message($bot, '/batal');
    }

    public function test_all_financial_activities_and_queries_match_the_shared_ledger(): void
    {
        $user = $this->account('A');
        $wife = $this->account('Istri', 'istri', $user->household_id);
        $bot = $this->configure($user, 111);
        $this->pair($bot, $user);
        $source = $this->wallet($user, 'Kas', 200000);
        $destination = $this->wallet($wife, 'Rekening', 0, 'istri');
        $saving = $this->wallet($user, 'Khusus');
        foreach (['income' => 'Gaji', 'expense' => 'Makan'] as $kind => $name) {
            DB::table('categories')->insert(['household_id' => $user->household_id, 'name' => $name, 'kind' => $kind]);
        }
        foreach ([
            ['income', ['amount' => 50000, 'wallet' => 'Kas', 'category' => 'Gaji', 'description' => 'Gaji']],
            ['expense', ['amount' => 30000, 'wallet' => 'Kas', 'category' => 'Makan', 'description' => 'Bubur']],
            ['transfer', ['amount' => 50000, 'fee' => 2500, 'wallet' => 'Kas', 'target_wallet' => 'Rekening', 'description' => 'Transfer']],
            ['goal_create', ['name' => 'Renovasi', 'target' => 1000000, 'wallet' => 'Khusus']],
            ['deposit', ['amount' => 20000, 'goal' => 'Renovasi', 'wallet' => 'Kas']],
            ['withdraw', ['amount' => 5000, 'goal' => 'Renovasi', 'wallet' => 'Kas']],
        ] as [$action, $data]) {
            $id = $this->natural($bot, $action, $data);
            $this->assertSame('ready', DB::table('telegram_drafts')->where('id', $id)->value('state'), $action);
            $this->confirm($bot, $id);
            $this->assertDatabaseHas('telegram_drafts', ['id' => $id, 'state' => 'completed']);
        }
        $transfer = DB::table('entries')->where('kind', 'transfer')->value('id');
        $this->confirm($bot, $this->natural($bot, 'reverse', ['entity' => (string) $transfer]));
        $this->assertDatabaseHas('wallets', ['id' => $source, 'balance' => 205000]);
        $this->assertDatabaseHas('wallets', ['id' => $destination, 'balance' => 0]);
        $this->assertDatabaseHas('wallets', ['id' => $saving, 'balance' => 15000]);
        $report = app(Ledger::class)->report($user, now()->format('Y-m'));
        $this->assertSame([50000, 30000, 220000], [$report['income'], $report['expense'], $report['running']]);
        foreach (['/saldo', '/riwayat', '/ringkasan', '/laporan', '/laporan invalid', '/tabungan'] as $command) {
            $this->message($bot, $command);
        }
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/sendDocument') && str_contains($request->url(), 'bot111:token/') && str_contains($request->body(), 'name="chat_id"') && str_contains($request->body(), '%PDF-'));
        $this->actingAs($user)->get('/buku-kas')->assertOk()->assertSee('Rp 220.000');
    }

    public function test_bot_management_preserves_protected_fields_and_rejects_duplicate_categories(): void
    {
        $user = $this->account('A');
        $bot = $this->configure($user, 111);
        $this->pair($bot, $user);
        $id = $this->natural($bot, 'wallet_create', ['name' => 'BCA', 'type' => 'bank', 'owner' => 'bersama', 'institution' => 'BCA', 'account_number' => '001000', 'opening' => '20rb']);
        $this->confirm($bot, $id);
        $this->assertDatabaseHas('wallets', ['name' => 'BCA', 'balance' => 20000, 'account_number' => '001000']);
        $id = $this->natural($bot, 'wallet_edit', ['entity' => 'BCA', 'name' => 'Rekening baru', 'institution' => 'BCA', 'account_number' => '002000', 'opening' => 999, 'owner' => 'istri']);
        $this->confirm($bot, $id);
        $this->assertDatabaseHas('wallets', ['name' => 'Rekening baru', 'balance' => 20000, 'account_number' => '002000', 'owner' => 'bersama', 'type' => 'bank']);
        $this->confirm($bot, $this->natural($bot, 'category_create', ['name' => 'Transport', 'kind' => 'expense']));
        $this->confirm($bot, $this->natural($bot, 'category_edit', ['entity' => 'Transport', 'name' => 'Ongkos', 'kind' => 'income']));
        $this->assertDatabaseHas('categories', ['name' => 'Ongkos', 'kind' => 'expense']);
        $this->confirm($bot, $this->natural($bot, 'category_create', ['name' => 'Ongkos', 'kind' => 'expense']));
        $this->assertDatabaseCount('categories', 1);
    }

    public function test_retry_after_send_failure_does_not_repeat_committed_work(): void
    {
        $user = $this->account('A');
        $bot = $this->configure($user, 111);
        $this->pair($bot, $user);
        $draft = $this->natural($bot, 'category_create', ['name' => 'Makan', 'kind' => 'expense']);
        Queue::fake([ProcessTelegramUpdate::class]);
        $this->confirm($bot, $draft);
        $job = Queue::pushed(ProcessTelegramUpdate::class)->last();
        $this->failNextSend = true;
        try {
            $job->handle(app(TelegramBot::class));
            $this->fail('Balasan pertama semestinya gagal.');
        } catch (RuntimeException $error) {
            $this->assertStringNotContainsString('111:token', $error->getMessage());
        }
        $this->assertDatabaseHas('telegram_drafts', ['id' => $draft, 'state' => 'completed']);
        $job->handle(app(TelegramBot::class));
        $this->assertDatabaseCount('categories', 1);
    }

    public function test_ai_credentials_are_isolated_in_a_b_a_sequence_and_no_global_fallback_exists(): void
    {
        $a = $this->account('A');
        $b = $this->account('B');
        $this->configure($a, 111);
        $this->configure($b, 222);
        HouseholdIntegration::where('household_id', $a->household_id)->first()->update(['groq_key' => 'key-A']);
        HouseholdIntegration::where('household_id', $b->household_id)->first()->update(['groq_key' => 'key-B']);
        AnonymousAgent::fake(fn () => '{"status":"ok","action":"saldo","data":{}}');
        $keys = [];
        Event::listen(PromptingAgent::class, function ($event) use (&$keys) {
            $keys[] = $event->prompt->provider->providerCredentials()['key'];
        });
        foreach ([$a, $b, $a] as $user) {
            app(TelegramIntentExtractor::class)->extract($user, 'cek saldo');
        }
        $this->assertSame(['key-A', 'key-B', 'key-A'], $keys);
        $this->assertArrayNotHasKey('key', app(AiManager::class)->getInstanceConfig('tenant_'.$a->household_id));
        config(['ai.providers.groq.key' => 'forbidden-global']);
        HouseholdIntegration::where('household_id', $b->household_id)->first()->update(['groq_key' => null]);
        $this->expectException(RuntimeException::class);
        app(TenantAi::class)->run($b, fn () => $this->fail('Tidak boleh memakai fallback global.'));
    }

    public function test_foreign_drafts_wallets_and_ambiguous_names_cannot_bypass_choices(): void
    {
        $a = $this->account('A');
        $b = $this->account('B');
        $wife = $this->account('Istri', 'istri', $a->household_id);
        $botA = $this->configure($a, 111);
        $botB = $this->configure($b, 222);
        $this->pair($botA, $a);
        $this->pair($botA, $wife, 102);
        $this->pair($botB, $b);
        $private = $this->wallet($wife, 'Pribadi istri', 200000, 'istri');
        $foreign = $this->wallet($b, 'Pribadi B', 200000);
        $one = $this->wallet($a, 'Kas sama', 100000);
        $this->wallet($a, 'Kas sama', 100000, 'suami');
        for ($i = 0; $i < 8; $i++) {
            $this->wallet($a, 'Kas '.$i);
        }
        DB::table('categories')->insert(['household_id' => $a->household_id, 'name' => 'Makan', 'kind' => 'expense']);
        $draft = $this->natural($botA, 'expense', ['wallet' => 'Kas sama', 'wallet_id' => $foreign, 'amount' => '50rb', 'category' => 'Makan', 'description' => 'Makan']);
        $this->assertDatabaseHas('telegram_drafts', ['id' => $draft, 'awaiting' => 'wallet_id', 'version' => 1]);
        $this->cb($botA, 'd:'.$draft.':1:c', 102);
        $this->confirm($botB, $draft);
        $this->pick($botA, $a, $draft, (string) $foreign);
        $this->pick($botA, $a, $draft, (string) $private);
        $this->assertDatabaseHas('telegram_drafts', ['id' => $draft, 'awaiting' => 'wallet_id', 'version' => 1]);
        $this->cb($botA, 'd:'.$draft.':1:page:1:2');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/sendMessage') && str_contains(json_encode($request['reply_markup'] ?? []), 'Sebelumnya'));
        $this->pick($botA, $a, $draft, (string) $one);
        $this->confirm($botA, $draft);
        $this->assertDatabaseHas('wallets', ['id' => $one, 'balance' => 50000]);
        $this->assertDatabaseHas('wallets', ['id' => $foreign, 'balance' => 200000]);
        $this->assertDatabaseHas('wallets', ['id' => $private, 'balance' => 200000]);
    }

    public function test_retry_of_a_field_answer_does_not_consume_the_next_field(): void
    {
        $user = $this->account('A');
        $bot = $this->configure($user, 111);
        $this->pair($bot, $user);
        $this->cb($bot, 'new:wallet_create');
        $draft = DB::table('telegram_drafts')->first();
        Queue::fake([ProcessTelegramUpdate::class]);
        $this->message($bot, 'Kas retry');
        $job = Queue::pushed(ProcessTelegramUpdate::class)->last();
        $this->failNextSend = true;
        try {
            $job->handle(app(TelegramBot::class));
            $this->fail('Pengiriman semestinya gagal.');
        } catch (RuntimeException) {
        }
        $job->handle(app(TelegramBot::class));
        $stored = DB::table('telegram_drafts')->find($draft->id);
        $this->assertSame('type', $stored->awaiting);
        $this->assertSame(2, $stored->version);
        $this->assertEquals(['opening' => '0', 'name' => 'Kas retry'], json_decode($stored->payload, true));
        $this->assertDatabaseCount('wallets', 0);
    }

    public function test_unreadable_or_broken_ai_output_never_changes_the_ledger(): void
    {
        $user = $this->account('A');
        $bot = $this->configure($user, 111);
        $this->pair($bot, $user);
        foreach (['{"status":"unreadable"}', 'invalid JSON'] as $response) {
            AnonymousAgent::fake(fn () => $response);
            $this->message($bot, 'dua kegiatan ambigu');
        }
        $this->assertDatabaseCount('telegram_drafts', 0);
        $this->assertDatabaseCount('entries', 0);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/sendMessage') && str_contains((string) ($request['text'] ?? ''), 'Kegiatan belum jelas'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/sendMessage') && str_contains((string) ($request['text'] ?? ''), 'AI tenant belum dapat'));
    }

    public function test_operational_commands_scope_sync_and_never_print_credentials(): void
    {
        $a = $this->account('A');
        $b = $this->account('B');
        $botA = $this->configure($a, 111);
        $botB = $this->configure($b, 222);
        $botA->update(['status' => 'pending']);
        $this->artisan('telegram:check', ['--tenant' => $a->household_id])
            ->expectsOutputToContain('@family_111_bot')->doesntExpectOutputToContain('@family_222_bot')
            ->doesntExpectOutputToContain('111:token')->doesntExpectOutputToContain('tenant-key-')->assertSuccessful();
        $this->artisan('telegram:sync-webhooks')->assertFailed();
        $this->artisan('telegram:sync-webhooks', ['--tenant' => $a->household_id])->assertSuccessful();
        $this->assertSame('active', $botA->refresh()->status);
        app(TenantIntegrations::class)->disable($b);
        $this->artisan('telegram:sync-webhooks', ['--all' => true])->assertSuccessful();
        $this->assertSame('disabled', $botB->refresh()->status);
    }

    public function test_history_pagination_and_month_validation_use_only_the_requesting_tenant(): void
    {
        $a = $this->account('A');
        $b = $this->account('B');
        $botA = $this->configure($a, 111);
        $this->pair($botA, $a);
        $wallet = $this->wallet($a, 'Kas A');
        $this->wallet($b, 'Rahasia keluarga B', 999999);
        $category = DB::table('categories')->insertGetId(['household_id' => $a->household_id, 'name' => 'Gaji', 'kind' => 'income']);
        for ($i = 1; $i <= 12; $i++) {
            app(Ledger::class)->record($a, ['kind' => 'income', 'wallet_id' => $wallet, 'category_id' => $category, 'amount' => 1000, 'description' => 'Pemasukan urutan '.$i]);
        }
        $this->message($botA, '/riwayat');
        Http::assertSent(fn (Request $request) => str_contains((string) ($request['text'] ?? ''), 'halaman 1') && str_contains(json_encode($request['reply_markup'] ?? []), 'q:riwayat:2'));
        $this->cb($botA, 'q:riwayat:2');
        Http::assertSent(fn (Request $request) => str_contains((string) ($request['text'] ?? ''), 'halaman 2') && str_contains((string) ($request['text'] ?? ''), 'Pemasukan urutan 1') && ! str_contains((string) ($request['text'] ?? ''), 'Pemasukan urutan 12'));
        $this->message($botA, '/laporan 2026-13');
        Http::assertSent(fn (Request $request) => str_contains((string) ($request['text'] ?? ''), 'Gunakan periode YYYY-MM'));
        $this->message($botA, '/saldo');
        Http::assertSent(fn (Request $request) => str_contains((string) ($request['text'] ?? ''), 'Saldo keluarga: Rp 12.000'));
        Http::assertNotSent(fn (Request $request) => str_contains((string) ($request['text'] ?? ''), 'Rahasia keluarga B'));
    }

    private function account(string $name, string $role = 'suami', ?int $household = null): User
    {
        $household ??= DB::table('households')->insertGetId(['name' => $name]);

        return User::factory()->create(['name' => $name, 'role' => $role, 'household_id' => $household]);
    }

    private function configure(User $user, int $botId): TelegramConnection
    {
        $this->actingAs($user)->from('/telegram')->post('/telegram/bot', ['bot_token' => $botId.':token'])->assertSessionHasNoErrors();
        $bot = app(TenantIntegrations::class)->active($user);
        $this->assertSame('active', $bot->status);
        HouseholdIntegration::where('household_id', $user->household_id)->first()->update(['groq_key' => 'tenant-key-'.$user->household_id]);

        return $bot;
    }

    private function code(User $user): string
    {
        $this->actingAs($user)->post('/telegram/kode')->assertSessionHasNoErrors();

        return session('pair_code');
    }

    private function pair(TelegramConnection $bot, User $user, int $sender = 101): void
    {
        $this->message($bot, '/tautkan '.$this->code($user), $sender);
        $this->assertDatabaseHas('telegram_links', ['telegram_connection_id' => $bot->id, 'user_id' => $user->id, 'telegram_id' => (string) $sender]);
    }

    private function webhook(TelegramConnection $bot, array $fields, ?int $id = null): void
    {
        $this->postJson('/webhooks/telegram/'.$bot->public_id, ['update_id' => $id ?? ++$this->sequence] + $fields, ['X-Telegram-Bot-Api-Secret-Token' => $bot->webhook_secret])->assertNoContent();
    }

    private function message(TelegramConnection $bot, string $text, int $sender = 101, ?int $id = null): void
    {
        $this->webhook($bot, ['message' => ['text' => $text, 'from' => ['id' => $sender], 'chat' => ['id' => $sender, 'type' => 'private']]], $id);
    }

    private function cb(TelegramConnection $bot, string $data, int $sender = 101): void
    {
        $this->webhook($bot, ['callback_query' => ['id' => (string) ++$this->sequence, 'data' => $data, 'from' => ['id' => $sender], 'message' => ['chat' => ['id' => $sender, 'type' => 'private']]]]);
    }

    private function pick(TelegramConnection $bot, User $user, int $id, string $value): void
    {
        $draft = DB::table('telegram_drafts')->find($id);
        $index = array_search($draft->awaiting, array_keys(app(TelegramWorkflow::class)->fields($user, $draft->action, json_decode($draft->payload, true))), true);
        $this->cb($bot, 'd:'.$id.':'.$draft->version.':p:'.$index.':'.$value);
    }

    private function confirm(TelegramConnection $bot, int $id): void
    {
        $this->cb($bot, 'd:'.$id.':'.DB::table('telegram_drafts')->where('id', $id)->value('version').':c');
    }

    private function natural(TelegramConnection $bot, string $action, array $data): int
    {
        AnonymousAgent::fake(fn () => json_encode(['status' => 'ok', 'action' => $action, 'data' => $data]));
        $this->message($bot, 'Kegiatan keuangan yang diminta');

        return DB::table('telegram_drafts')->where('telegram_connection_id', $bot->id)->orderByDesc('id')->value('id');
    }

    private function wallet(User $user, string $name, int $opening = 0, string $owner = 'bersama'): int
    {
        return app(Ledger::class)->createWallet($user, ['name' => $name, 'type' => 'tunai', 'owner' => $owner, 'opening' => $opening]);
    }
}
