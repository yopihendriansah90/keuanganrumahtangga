<?php

use App\Models\HouseholdIntegration;
use App\Models\TelegramConnection;
use App\Services\TenantIntegrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('telegram:check {--tenant= : ID rumah tangga}', function () {
    $query = HouseholdIntegration::query();
    if ($id = $this->option('tenant')) {
        $query->where('household_id', $id);
    }
    $rows = $query->get()->map(function ($integration) {
        $bot = TelegramConnection::where('household_id', $integration->household_id)->find($integration->telegram_connection_id);

        return [$integration->household_id, $bot ? '@'.$bot->username : 'belum diatur', $bot?->status ?? 'missing', $integration->ai_status];
    });
    $this->table(['Tenant', 'Bot', 'Webhook', 'AI'], $rows);
    $this->line('Base webhook HTTPS: '.(str_starts_with((string) config('services.telegram.webhook_base_url'), 'https://') ? 'tersedia' : 'belum diatur'));
    $this->line('Kesiapan riil memerlukan worker aktif dan uji chat/foto. Kredensial tidak ditampilkan.');
})->purpose('Periksa kesiapan integrasi per tenant tanpa mencetak rahasia');

Artisan::command('telegram:sync-webhooks {--tenant= : ID rumah tangga} {--all : Seluruh tenant dengan bot aktif}', function () {
    if (! $this->option('tenant') && ! $this->option('all')) {
        $this->error('Pilih --tenant=ID atau --all.');

        return 1;
    }
    $query = HouseholdIntegration::query();
    if ($id = $this->option('tenant')) {
        $query->where('household_id', $id);
    }
    foreach ($query->get() as $integration) {
        $bot = TelegramConnection::where('household_id', $integration->household_id)->where('status', '!=', 'disabled')->find($integration->telegram_connection_id);
        if (! $bot) {
            continue;
        }
        app(TenantIntegrations::class)->sync($bot);
        $this->line('Tenant '.$integration->household_id.': '.$bot->refresh()->status);
    }
})->purpose('Sinkronkan webhook dan menu setelah URL HTTPS berubah');

Schedule::call(function () {
    DB::table('telegram_codes')->where('expires_at', '<=', now())->delete();
    DB::table('telegram_drafts')->where('expires_at', '<=', now())->delete();
})->name('telegram:hapus-draf-kedaluwarsa')->everyFifteenMinutes()->withoutOverlapping();
