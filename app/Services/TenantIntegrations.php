<?php

namespace App\Services;

use App\Models\HouseholdIntegration;
use App\Models\TelegramConnection;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class TenantIntegrations
{
    public function active(User $user): ?TelegramConnection
    {
        $id = HouseholdIntegration::where('household_id', $user->household_id)->value('telegram_connection_id');

        return $id ? TelegramConnection::where('household_id', $user->household_id)->find($id) : null;
    }

    public function saveBot(User $user, string $token): TelegramConnection
    {
        abort_unless($user->role === 'suami', 403);

        return Cache::lock('telegram-config-'.$user->household_id, 90)->block(10, function () use ($user, $token) {
            $previous = $this->active($user);
            if ($token === '') {
                $bot = $this->active($user);
                if (! $bot) {
                    throw ValidationException::withMessages(['bot_token' => 'Masukkan token bot dari BotFather.']);
                }
                if ($bot->status === 'disabled') {
                    $bot->update(['status' => 'pending']);
                }
            } else {
                $candidate = new TelegramConnection(['bot_token' => $token]);
                try {
                    $identity = (new TelegramClient($candidate))->call('getMe');
                } catch (Throwable) {
                    throw ValidationException::withMessages(['bot_token' => 'Token bot tidak dapat diverifikasi.']);
                }
                if (! is_int($identity['id'] ?? null) || $identity['id'] < 1 || ($identity['is_bot'] ?? false) !== true || ! preg_match('/\A[a-zA-Z0-9_]{5,100}\z/', $identity['username'] ?? '')) {
                    throw ValidationException::withMessages(['bot_token' => 'Identitas bot Telegram tidak valid.']);
                }
                $bot = app(Ledger::class)->locked($user, function () use ($user, $token, $identity) {
                    $bot = TelegramConnection::where('bot_id', $identity['id'])->lockForUpdate()->first();
                    if ($bot && (int) $bot->household_id !== (int) $user->household_id) {
                        throw ValidationException::withMessages(['bot_token' => 'Bot ini sudah terdaftar pada tenant lain.']);
                    }
                    $current = $this->active($user);
                    if ($current && $current->id !== $bot?->id) {
                        $this->invalidate($current, true);
                    }
                    if ($bot) {
                        $this->invalidate($bot, false);
                    }
                    $bot ??= new TelegramConnection(['household_id' => $user->household_id, 'bot_id' => $identity['id'], 'public_id' => (string) Str::uuid()]);
                    $bot->fill(['username' => $identity['username'], 'bot_token' => $token, 'webhook_secret' => Str::random(48), 'status' => 'pending', 'last_error' => null]);
                    $bot->save();
                    HouseholdIntegration::updateOrCreate(['household_id' => $user->household_id], ['telegram_connection_id' => $bot->id]);

                    return $bot;
                });
            }
            if ($previous && $previous->id !== $bot->id && $previous->status !== 'disabled') {
                $this->removeWebhook($previous);
            }
            $this->register($bot);

            return $bot->refresh();
        });
    }

    public function sync(TelegramConnection $bot): void
    {
        Cache::lock('telegram-config-'.$bot->household_id, 90)->block(10, function () use ($bot) {
            $current = $bot->fresh();
            if (! $current || $current->status === 'disabled' || ! HouseholdIntegration::where('household_id', $current->household_id)->where('telegram_connection_id', $current->id)->exists()) {
                return;
            }
            $this->register($current);
        });
    }

    private function register(TelegramConnection $bot): void
    {
        $base = rtrim((string) config('services.telegram.webhook_base_url'), '/');
        if (! str_starts_with($base, 'https://')) {
            $bot->update(['status' => 'pending', 'last_error' => 'URL webhook HTTPS belum diatur oleh pengelola aplikasi.']);

            return;
        }
        $version = $bot->version;
        try {
            $client = new TelegramClient($bot);
            $client->call('setWebhook', ['url' => $base.'/webhooks/telegram/'.$bot->public_id, 'secret_token' => $bot->webhook_secret, 'allowed_updates' => ['message', 'callback_query']]);
            $commands = collect(['start' => 'Mulai dan bantuan', 'menu' => 'Semua kegiatan', 'catat' => 'Pemasukan atau pengeluaran', 'transfer' => 'Transfer antar dompet', 'tabungan' => 'Target dan mutasi tabungan', 'dompet' => 'Kelola dompet', 'kategori' => 'Kelola kategori', 'saldo' => 'Lihat saldo', 'riwayat' => 'Transaksi terakhir', 'ringkasan' => 'Ringkasan bulanan', 'laporan' => 'Laporan PDF', 'batalkan' => 'Balikkan transaksi', 'batal' => 'Batalkan draf', 'bantuan' => 'Cara memakai bot'])
                ->map(fn ($description, $command) => compact('command', 'description'))->values()->all();
            $client->call('setMyCommands', ['commands' => $commands]);
            TelegramConnection::whereKey($bot->id)->where('version', $version)->where('status', '!=', 'disabled')->update(['status' => 'active', 'last_error' => null]);
        } catch (Throwable) {
            TelegramConnection::whereKey($bot->id)->where('version', $version)->where('status', '!=', 'disabled')->update(['status' => 'pending', 'last_error' => 'Registrasi webhook/menu gagal. Coba hubungkan ulang.']);
        }
    }

    public function disable(User $user): void
    {
        abort_unless($user->role === 'suami', 403);
        Cache::lock('telegram-config-'.$user->household_id, 90)->block(10, function () use ($user) {
            $bot = $this->active($user);
            app(Ledger::class)->locked($user, function () use ($user) {
                if ($bot = $this->active($user)) {
                    $this->invalidate($bot, true);
                }
            });
            if ($bot) {
                $this->removeWebhook($bot);
            }
        });
    }

    private function removeWebhook(TelegramConnection $bot): void
    {
        try {
            (new TelegramClient($bot))->call('deleteWebhook');
        } catch (Throwable) {
            $bot->update(['last_error' => 'Bot nonaktif di aplikasi. Webhook Telegram lama belum dapat dilepas.']);
        }
    }

    private function invalidate(TelegramConnection $bot, bool $unlink): void
    {
        DB::table('telegram_drafts')->where('telegram_connection_id', $bot->id)->whereIn('state', ['collecting', 'ready'])->update(['state' => 'cancelled']);
        DB::table('telegram_codes')->where('telegram_connection_id', $bot->id)->delete();
        if ($unlink) {
            DB::table('telegram_links')->where('telegram_connection_id', $bot->id)->delete();
        }
        $bot->version++;
        $bot->status = 'disabled';
        $bot->save();
    }

    public function saveAi(User $user, string $key): void
    {
        abort_unless($user->role === 'suami', 403);
        if ($key === '' && ! HouseholdIntegration::where('household_id', $user->household_id)->first()?->groq_key) {
            throw ValidationException::withMessages(['groq_key' => 'Masukkan kunci Groq tenant.']);
        }
        if ($key !== '') {
            HouseholdIntegration::updateOrCreate(['household_id' => $user->household_id], ['groq_key' => $key, 'ai_status' => 'unchecked']);
        }
    }

    public function testAi(User $user): bool
    {
        abort_unless($user->role === 'suami', 403);
        $integration = HouseholdIntegration::where('household_id', $user->household_id)->first();
        if (! $integration?->groq_key) {
            return false;
        }
        try {
            $response = Http::timeout(10)->withToken($integration->groq_key)->withOptions(['allow_redirects' => false])->get('https://api.groq.com/openai/v1/models');
            $ok = $response->successful() && is_array($response->json('data'));
        } catch (Throwable) {
            $ok = false;
        }
        $updated = HouseholdIntegration::whereKey($integration->id)->where('groq_key', $integration->getRawOriginal('groq_key'))->update(['ai_status' => $ok ? 'verified' : 'failed']);

        return $ok && (bool) $updated;
    }
}
