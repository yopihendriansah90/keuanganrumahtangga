<?php

namespace Tests\Feature;

use App\Models\HouseholdIntegration;
use App\Models\TelegramConnection;
use App\Models\User;
use App\Services\Ledger;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrentLedgerTest extends TestCase
{
    use DatabaseMigrations;

    public function test_concurrent_debits_and_member_creation_serialize_on_mysql(): void
    {
        $household = DB::table('households')->insertGetId(['name' => 'Keluarga Serentak']);
        $user = User::factory()->create(['household_id' => $household, 'role' => 'suami']);
        app(Ledger::class)->createWallet($user, ['name' => 'Kas', 'owner' => 'bersama', 'type' => 'tunai', 'opening' => 220000]);
        $wallet = DB::table('wallets')->where('household_id', $household)->value('id');
        $category = DB::table('categories')->insertGetId(['household_id' => $household, 'name' => 'Makan', 'kind' => 'expense']);

        $this->race($household, $user->id, 'debit', $wallet, $category);
        $this->assertDatabaseHas('wallets', ['id' => $wallet, 'balance' => 70000]);
        $this->assertSame(1, DB::table('entries')->where('kind', 'expense')->count());

        $this->race($household, $user->id, 'wife', $wallet, $category);
        $this->assertSame(1, User::where('household_id', $household)->where('role', 'istri')->count());
    }

    private function race(int $household, int $user, string $action, int $wallet, int $category): void
    {
        $script = <<<'PHP'
$app = require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$user = \App\Models\User::findOrFail((int) $argv[2]);
$ledger = $app->make(\App\Services\Ledger::class);
echo "ready\n";
try {
    if ($argv[1] === 'debit') {
        $ledger->record($user, [
            'description' => 'Belanja serentak', 'kind' => 'expense', 'amount' => 150000,
            'wallet_id' => (int) $argv[3], 'category_id' => (int) $argv[4],
        ]);
    } else {
        $request = \Illuminate\Http\Request::create('/keluarga/istri', 'POST', [
            'name' => 'Istri', 'email' => 'istri'.$argv[5].'@example.com', 'password' => 'kata-sandi-kuat',
        ]);
        $request->setUserResolver(fn () => $user);
        $app->make(\App\Http\Controllers\AccountController::class)->addWife($request, $ledger);
    }
    echo 'saved';
} catch (\Illuminate\Validation\ValidationException) {
    echo 'rejected';
}
PHP;
        $script = "require 'vendor/autoload.php';\n".$script;
        $processes = [];
        try {
            DB::transaction(function () use ($household, $user, $wallet, $category, $script, $action, &$processes) {
                DB::table('households')->where('id', $household)->lockForUpdate()->first();
                for ($index = 0; $index < 2; $index++) {
                    $process = new Process([PHP_BINARY, '-r', $script, $action, (string) $user, (string) $wallet, (string) $category, (string) $index], base_path(), [
                        'APP_ENV' => 'testing',
                        'BCRYPT_ROUNDS' => '4',
                        'DB_CONNECTION' => 'mysql',
                        'DB_DATABASE' => 'harmoni_kas_test',
                        'DB_URL' => '',
                    ], timeout: 30);
                    $processes[] = $process;
                    $process->start();
                    $this->assertTrue($process->waitUntil(fn ($type, $chunk) => str_contains($chunk, 'ready')), $process->getErrorOutput());
                }
            });
            $results = [];
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait(), $process->getErrorOutput());
                $results[] = trim(str_replace('ready', '', $process->getOutput()));
            }
            $this->assertEqualsCanonicalizing(['saved', 'rejected'], $results);
        } finally {
            foreach ($processes as $process) {
                $process->stop(0);
            }
        }
    }

    public function test_two_bot_confirmations_commit_one_financial_change(): void
    {
        $household = DB::table('households')->insertGetId(['name' => 'Telegram serentak']);
        $user = User::factory()->create(['household_id' => $household, 'role' => 'suami']);
        $wallet = app(Ledger::class)->createWallet($user, ['name' => 'Kas', 'owner' => 'bersama', 'type' => 'tunai', 'opening' => 200000]);
        $category = DB::table('categories')->insertGetId(['household_id' => $household, 'name' => 'Makan', 'kind' => 'expense']);
        $bot = TelegramConnection::create(['household_id' => $household, 'bot_id' => 123456, 'public_id' => (string) Str::uuid(), 'username' => 'race_bot', 'bot_token' => 'test-token', 'webhook_secret' => 'test-secret', 'status' => 'active']);
        HouseholdIntegration::create(['household_id' => $household, 'telegram_connection_id' => $bot->id]);
        $link = DB::table('telegram_links')->insertGetId(['user_id' => $user->id, 'telegram_connection_id' => $bot->id, 'telegram_id' => '101']);
        $draft = DB::table('telegram_drafts')->insertGetId(['telegram_link_id' => $link, 'telegram_connection_id' => $bot->id, 'update_id' => 1, 'action' => 'expense', 'state' => 'ready', 'version' => 1, 'expires_at' => now()->addMinutes(15), 'payload' => json_encode(['wallet_id' => $wallet, 'category_id' => $category, 'amount' => 50000, 'description' => 'Konfirmasi serentak'])]);
        foreach ([301, 302] as $update) {
            DB::table('telegram_bot_updates')->insert(['telegram_connection_id' => $bot->id, 'update_id' => $update]);
        }
        $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Illuminate\Support\Facades\Http::preventStrayRequests();
\Illuminate\Support\Facades\Http::fake(['https://api.telegram.org/*' => \Illuminate\Support\Facades\Http::response(['ok' => true, 'result' => true])]);
$job = new \App\Jobs\ProcessTelegramUpdate((int) $argv[1], '101', (int) $argv[2], null, null, 'd:'.$argv[3].':1:c', null, (int) $argv[4], 1);
echo "ready\n";
$job->handle($app->make(\App\Services\TelegramBot::class));
echo 'finished';
PHP;
        $processes = [];
        try {
            DB::transaction(function () use ($household, $link, $draft, $bot, $script, &$processes) {
                DB::table('households')->where('id', $household)->lockForUpdate()->first();
                foreach ([301, 302] as $update) {
                    $process = new Process([PHP_BINARY, '-r', $script, (string) $update, (string) $link, (string) $draft, (string) $bot->id], base_path(), ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'harmoni_kas_test', 'DB_URL' => ''], timeout: 60);
                    $processes[] = $process;
                    $process->start();
                    $this->assertTrue($process->waitUntil(fn ($type, $chunk) => str_contains($chunk, 'ready')), $process->getErrorOutput());
                }
            });
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait(), $process->getErrorOutput());
                $this->assertStringContainsString('finished', $process->getOutput());
            }
            $this->assertDatabaseHas('wallets', ['id' => $wallet, 'balance' => 150000]);
            $this->assertSame(1, DB::table('entries')->where('description', 'Konfirmasi serentak')->count());
            $this->assertDatabaseHas('telegram_drafts', ['id' => $draft, 'state' => 'completed']);
            $this->assertSame(2, DB::table('telegram_bot_updates')->whereNotNull('response')->count());
        } finally {
            foreach ($processes as $process) {
                $process->stop(0);
            }
        }
    }
}
