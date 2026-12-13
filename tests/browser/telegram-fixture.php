<?php

use App\Models\User;
use App\Services\TenantIntegrations;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

// CLI-only fixture tooling. Never accepts the application's development database.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.mysql.database') !== 'harmoni_kas_browser_test' || ! app()->environment('testing')) {
    exit(1);
}

if (($argv[1] ?? '') === 'init') {
    $config = config('database.connections.mysql');
    $pdo = new PDO('mysql:host='.$config['host'].';port='.$config['port'].';charset=utf8mb4', $config['username'], $config['password']);
    $pdo->exec('CREATE DATABASE IF NOT EXISTS harmoni_kas_browser_test CHARACTER SET utf8mb4');
    Artisan::call('migrate', ['--force' => true]);
    $suffix = preg_replace('/[^a-z0-9]/i', '', $argv[2] ?? 'test');
    $accounts = [];
    foreach (['a', 'b'] as $tenant) {
        $household = DB::table('households')->insertGetId(['name' => 'QA Telegram '.$tenant]);
        foreach ($tenant === 'a' ? ['suami', 'istri'] : ['suami'] as $role) {
            $email = 'qa-telegram-'.$suffix.'-'.$tenant.'-'.$role.'@example.com';
            User::factory()->create(['household_id' => $household, 'role' => $role, 'email' => $email, 'name' => ucfirst($role).' '.strtoupper($tenant), 'password' => Hash::make('uji-telegram-kuat'), 'must_change_password' => false]);
            $accounts[$tenant.'_'.$role] = $email;
        }
    }
    echo json_encode($accounts), PHP_EOL;
} elseif (($argv[1] ?? '') === 'inspect') {
    $email = $argv[2] ?? '';
    if (! str_starts_with($email, 'qa-telegram-')) {
        exit(1);
    }
    $user = User::where('email', $email)->firstOrFail();
    $bot = app(TenantIntegrations::class)->active($user);
    echo json_encode(['public_id' => $bot?->public_id, 'secret' => $bot?->webhook_secret, 'links' => $bot ? DB::table('telegram_links')->where('telegram_connection_id', $bot->id)->pluck('user_id')->all() : [], 'user_id' => $user->id]), PHP_EOL;
}
