<?php

namespace App\Services;

use App\Jobs\ProcessTelegramUpdate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use stdClass;
use Throwable;

class TelegramBot
{
    public function __construct(private Ledger $ledger, private DraftExtractor $extractor) {}

    public function process(ProcessTelegramUpdate $update): void
    {
        if ($update->callback !== null) {
            $this->call('answerCallbackQuery', ['callback_query_id' => $update->callback], required: false);
        }
        if (preg_match('/^\/tautkan\s+([A-Z0-9]{12})$/i', trim($update->text ?? ''), $code)) {
            $this->reply($update->sender, $this->pair($update->sender, strtoupper($code[1])));

            return;
        }
        $link = $this->link($update);
        if (! $link) {
            $this->reply($update->sender, 'Tautkan akun dari halaman Integrasi Telegram di Harmoni Kas.');

            return;
        }
        $user = User::findOrFail($link->user_id);
        if ($update->action || str_starts_with($update->text ?? '', '/koreksi ')) {
            $this->review($update, $user);
        } elseif ($update->file || filled($update->text)) {
            $this->draft($update, $user);
        }
    }

    private function pair(string $sender, string $code): string
    {
        $digest = hash('sha256', $code);
        $candidate = DB::table('telegram_codes')->where('digest', $digest)->first();
        $user = $candidate ? User::find($candidate->user_id) : null;
        if (! $user || $user->must_change_password) {
            return 'Kode tidak berlaku. Buat kode baru di Harmoni Kas.';
        }

        return $this->ledger->locked($user, function () use ($sender, $digest, $user) {
            $valid = DB::table('telegram_codes')->where('user_id', $user->id)->where('digest', $digest)
                ->where('expires_at', '>', now())->exists();
            if (! $valid) {
                return 'Kode tidak berlaku. Buat kode baru di Harmoni Kas.';
            }
            $created = DB::table('telegram_links')->insertOrIgnore(['user_id' => $user->id, 'telegram_id' => $sender]);
            if (! $created) {
                return 'Akun ini sudah memiliki tautan. Putuskan tautan yang ada untuk melanjutkan.';
            }
            DB::table('telegram_codes')->where('user_id', $user->id)->delete();

            return 'Akun tertaut. Kirim catatan seperti “beli makan 50rb” atau foto nota.';
        });
    }

    private function draft(ProcessTelegramUpdate $update, User $user): void
    {
        $draft = DB::table('telegram_drafts')->where('update_id', $update->update)->first();
        if (! $draft) {
            try {
                $data = $this->extractor->extract($update->text, $update->file ? $this->photo($update->file) : null);
            } catch (Throwable) {
                $this->reply($update->sender, $update->file
                    ? 'Total nota belum dapat dibaca. Foto ulang dengan pencahayaan yang baik atau kirim rincian melalui teks.'
                    : 'Jenis transaksi atau nominal belum jelas, atau layanan sedang tidak tersedia. Kirim ulang pesan seperti “beli makan 50rb” atau “terima gaji 2.000.000”.');

                return;
            }
            $draft = DB::transaction(function () use ($update, $user, $data) {
                if (! $this->link($update, lock: true)) {
                    return null;
                }
                $category = $this->categories($user, $data['kind'])->first(
                    fn ($option) => strcasecmp($option->name, $data['category'] ?? '') === 0
                );
                $data['category_id'] = $category?->id;
                $data['wallet_id'] = null;
                DB::table('telegram_drafts')->insertOrIgnore([
                    'telegram_link_id' => $update->link, 'update_id' => $update->update,
                    'payload' => json_encode($data, JSON_THROW_ON_ERROR), 'expires_at' => now()->addMinutes(15),
                ]);

                return DB::table('telegram_drafts')->where('update_id', $update->update)->first();
            }, 3);
        }
        if ($draft && $this->link($update)) {
            $this->show($update->sender, $user, $draft);
        }
    }

    private function review(ProcessTelegramUpdate $update, User $user): void
    {
        $correction = preg_match('/^\/koreksi\s+(\d+)\s+(\S+)\s+(.+)$/su', $update->text ?? '', $matches);
        $action = preg_match('/^(wallet|category|confirm|wallets|categories|menu):(\d+)(?::(\d+))?$/', $update->action ?? '', $parts);
        if (! $correction && ! $action) {
            $this->reply($update->sender, 'Gunakan /koreksi ID NOMINAL KETERANGAN atau tombol pada draf.');

            return;
        }
        $id = (int) ($correction ? $matches[1] : $parts[2]);
        try {
            $result = DB::transaction(function () use ($update, $user, $id, $correction, $matches, $parts) {
                $link = $this->link($update, lock: true);
                $draft = $link ? DB::table('telegram_drafts')->where(['id' => $id, 'telegram_link_id' => $link->id])->lockForUpdate()->first() : null;
                if (! $draft) {
                    return 'Draf tidak tersedia untuk akun ini.';
                }
                if ($draft->entry_id) {
                    return 'Catatan sudah tersimpan.';
                }
                if ($draft->expires_at <= now()->toDateTimeString()) {
                    return 'Draf kedaluwarsa. Kirim ulang pesan atau foto.';
                }
                $data = json_decode($draft->payload, true, flags: JSON_THROW_ON_ERROR);
                if ($correction) {
                    $amount = $this->extractor->rupiah($matches[2]);
                    $description = trim($matches[3]);
                    if (! $amount || $description === '' || mb_strlen($description) > 200) {
                        return 'Masukkan nominal rupiah positif dan keterangan hingga 200 karakter.';
                    }
                    $data['amount'] = $amount;
                    $data['description'] = $description;
                } elseif (in_array($parts[1], ['wallets', 'categories', 'menu'], true)) {
                    return [$draft, $parts[1], (int) ($parts[3] ?? 1)];
                } elseif ($parts[1] === 'confirm') {
                    if (! $data['wallet_id'] || ! $data['category_id']) {
                        return 'Pilih dompet dan kategori sebelum konfirmasi.';
                    }
                    $entry = $this->ledger->record($user, array_intersect_key($data, array_flip(['wallet_id', 'category_id', 'kind', 'amount', 'description'])));
                    DB::table('telegram_drafts')->where('id', $id)->update(['entry_id' => $entry]);

                    return 'Catatan tersimpan di buku kas keluarga.';
                } elseif ($parts[1] === 'wallet' && $this->ledger->available($user)->where('id', $parts[3] ?? 0)->exists()) {
                    $data['wallet_id'] = (int) $parts[3];
                } elseif ($parts[1] === 'category' && $this->categories($user, $data['kind'])->contains('id', (int) ($parts[3] ?? 0))) {
                    $data['category_id'] = (int) $parts[3];
                } else {
                    return 'Pilihan sudah tidak tersedia. Pilih dompet atau kategori rumah tangga yang diizinkan.';
                }
                $draft->payload = json_encode($data, JSON_THROW_ON_ERROR);
                DB::table('telegram_drafts')->where('id', $id)->update(['payload' => $draft->payload]);

                return $draft;
            }, 3);
        } catch (ValidationException $error) {
            $result = $error->validator ? $error->validator->errors()->first() : 'Catatan belum tersimpan.';
        }
        if (is_string($result)) {
            $this->reply($update->sender, $result);
        } elseif (is_array($result)) {
            $this->show($update->sender, $user, ...$result);
        } else {
            $this->show($update->sender, $user, $result);
        }
    }

    private function show(string $sender, User $user, stdClass $draft, string $view = 'menu', int $page = 1): void
    {
        if ($draft->entry_id) {
            $this->reply($sender, 'Catatan sudah tersimpan.');

            return;
        }
        if ($draft->expires_at <= now()->toDateTimeString()) {
            $this->reply($sender, 'Draf kedaluwarsa. Kirim ulang pesan atau foto.');

            return;
        }
        $data = json_decode($draft->payload, true, flags: JSON_THROW_ON_ERROR);
        $wallets = $this->ledger->available($user)->orderBy('name')->get();
        $categories = $this->categories($user, $data['kind']);
        $wallet = $wallets->firstWhere('id', $data['wallet_id']);
        $category = $categories->firstWhere('id', $data['category_id']);
        $amount = number_format($data['amount'], 0, ',', '.');
        $kind = $data['kind'] === 'income' ? 'Pemasukan' : 'Pengeluaran';
        $message = "Draf #{$draft->id} · {$kind}\n{$data['description']}\nTotal akhir: Rp {$amount}";
        if (! empty($data['store'])) {
            $message .= "\nToko: ".$data['store'];
        }
        if (! empty($data['receipt_date'])) {
            $message .= "\nTanggal nota (referensi): ".$data['receipt_date'];
        }
        $message .= "\nDompet: ".($wallet ? $this->walletLabel($wallet) : 'Pilih dompet');
        $message .= "\nKategori: ".($category->name ?? 'Pilih kategori');
        $message .= "\nKoreksi: /koreksi {$draft->id} NOMINAL KETERANGAN";
        if ($view === 'menu') {
            $buttons = [];
            if ($wallets->isNotEmpty()) {
                $buttons[] = [$this->button('Pilih dompet', "wallets:{$draft->id}")];
            }
            if ($categories->isNotEmpty()) {
                $buttons[] = [$this->button('Pilih kategori', "categories:{$draft->id}")];
            }
            if ($wallet && $category) {
                $buttons[] = [$this->button('Konfirmasi catatan', "confirm:{$draft->id}")];
            }
        } else {
            $isWallet = $view === 'wallets';
            $options = $isWallet ? $wallets : $categories;
            $pages = max(1, (int) ceil($options->count() / 8));
            $page = max(1, min($page, $pages));
            $selection = $isWallet ? 'wallet' : 'category';
            $buttons = $options->forPage($page, 8)->map(fn ($option) => [
                $this->button($isWallet ? $this->walletLabel($option) : $option->name, "{$selection}:{$draft->id}:{$option->id}"),
            ])->values()->all();
            $navigation = [];
            if ($page > 1) {
                $navigation[] = $this->button('Sebelumnya', "{$view}:{$draft->id}:".($page - 1));
            }
            if ($page < $pages) {
                $navigation[] = $this->button('Berikutnya', "{$view}:{$draft->id}:".($page + 1));
            }
            if ($navigation) {
                $buttons[] = $navigation;
            }
            $buttons[] = [$this->button('Kembali ke draf', "menu:{$draft->id}")];
        }
        if ($wallets->isEmpty() || $categories->isEmpty()) {
            $message .= "\nTambahkan dompet atau kategori yang sesuai dari web, lalu kirim ulang.";
        }
        $this->reply($sender, $message, $buttons);
    }

    private function link(ProcessTelegramUpdate $update, bool $lock = false): ?stdClass
    {
        if (! $update->link) {
            return null;
        }
        $query = DB::table('telegram_links')->where(['id' => $update->link, 'telegram_id' => $update->sender]);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    private function categories(User $user, string $kind)
    {
        return $this->ledger->scope($user, 'categories')->where('kind', $kind)->orderBy('name')->get();
    }

    private function walletLabel(stdClass $wallet): string
    {
        $identity = $wallet->account_number ? "{$wallet->institution} {$wallet->account_number} · " : '';

        return $identity.$wallet->name.' ('.ucfirst($wallet->owner).')';
    }

    private function button(string $label, string $action): array
    {
        return ['text' => mb_substr($label, 0, 64), 'callback_data' => $action];
    }

    private function reply(string $sender, string $text, array $buttons = []): void
    {
        $data = ['chat_id' => $sender, 'text' => $text];
        if ($buttons) {
            $data['reply_markup'] = ['inline_keyboard' => $buttons];
        }
        $this->call('sendMessage', $data);
    }

    private function photo(string $file): string
    {
        $path = data_get($this->call('getFile', ['file_id' => $file]), 'result.file_path');
        if (! is_string($path) || ! preg_match('~^photos/[a-zA-Z0-9_.-]+$~', $path)) {
            throw new RuntimeException('Lokasi foto Telegram tidak tersedia.');
        }
        $token = config('services.telegram.token');
        $response = Http::timeout(15)->withOptions(['allow_redirects' => false])->get("https://api.telegram.org/file/bot{$token}/{$path}");
        if (! $response->successful() || strlen($response->body()) > 4_000_000 || ! str_starts_with($response->body(), "\xFF\xD8\xFF")) {
            throw new RuntimeException('Foto Telegram tidak dapat diproses.');
        }

        return $response->body();
    }

    private function call(string $method, array $data, bool $required = true): array
    {
        try {
            $token = config('services.telegram.token');
            if ($token) {
                $response = Http::timeout(12)->withOptions(['allow_redirects' => false])->post("https://api.telegram.org/bot{$token}/{$method}", $data);
                $result = $response->json();
                if ($response->successful() && ($result['ok'] ?? false)) {
                    return $result;
                }
            }
        } catch (Throwable) {
            // Provider exceptions can contain the request URL, including the bot token.
        }
        if ($required) {
            throw new RuntimeException('Permintaan ke Telegram gagal.');
        }

        return [];
    }
}
