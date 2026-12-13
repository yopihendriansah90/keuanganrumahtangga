<?php

namespace App\Services;

use App\Jobs\ProcessTelegramUpdate;
use App\Models\HouseholdIntegration;
use App\Models\TelegramConnection;
use App\Models\User;
use App\Support\Rupiah;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class TelegramBot
{
    public function __construct(private Ledger $ledger, private FinanceActions $actions, private TelegramWorkflow $flow, private TelegramQueries $queries, private TelegramIntentExtractor $extractor) {}

    public function process(ProcessTelegramUpdate $update): void
    {
        if (! $update->botConnectionId || ! $update->botVersion) {
            return;
        }
        $bot = TelegramConnection::find($update->botConnectionId);
        if (! $this->current($bot, $update)) {
            return;
        }
        $client = new TelegramClient($bot);
        if ($update->callback) {
            try {
                $client->call('answerCallbackQuery', ['callback_query_id' => $update->callback]);
            } catch (RuntimeException) {
            }
        }
        $cached = DB::table('telegram_bot_updates')->where('telegram_connection_id', $bot->id)->where('update_id', $update->update)->value('response');
        $link = $update->link ? DB::table('telegram_links')->where('id', $update->link)->where('telegram_connection_id', $bot->id)->where('telegram_id', $update->sender)->first() : null;
        $user = $link ? User::where('household_id', $bot->household_id)->where('must_change_password', false)->find($link->user_id) : null;
        if ($cached) {
            $response = json_decode($cached, true, flags: JSON_THROW_ON_ERROR);
            if ($user || $response['kind'] === 'text') {
                $this->deliver($bot, $client, $update, $user, $response);
            }

            return;
        }
        if (preg_match('/\A\/tautkan\s+([A-Z0-9]{12})\z/i', trim($update->text ?? ''), $code)) {
            $this->pair($bot, $client, $update, strtoupper($code[1]));

            return;
        }
        if (! $user || ! $link) {
            $client->reply($update->sender, 'Buka Integrasi Telegram pada akun Harmoni Kas Anda, buat kode, lalu kirim /tautkan KODE ke bot keluarga ini.');

            return;
        }
        try {
            $intent = null;
            $text = trim($update->text ?? '');
            if (! $update->action && ! str_starts_with($text, '/') && ! $this->active($link->id)) {
                $intent = $this->extractor->extract($user, $text, $update->file ? $client->photo($update->file) : null);
            }
            $response = $this->ledger->locked($user, function () use ($bot, $user, $link, $update, $intent) {
                $current = TelegramConnection::whereKey($bot->id)->lockForUpdate()->first();
                if (! $this->current($current, $update) || ! DB::table('telegram_links')->where('id', $link->id)->where('user_id', $user->id)->where('telegram_connection_id', $bot->id)->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages(['telegram' => 'Koneksi atau pairing berubah. Tautkan ulang dari pengaturan.']);
                }
                $record = DB::table('telegram_bot_updates')->where('telegram_connection_id', $bot->id)->where('update_id', $update->update)->lockForUpdate()->first();
                if ($record?->response) {
                    return json_decode($record->response, true, flags: JSON_THROW_ON_ERROR);
                }
                $response = $this->handle($user, $bot, $link, $update, $intent);
                $this->remember($bot, $update, $response);

                return $response;
            });
        } catch (ValidationException $error) {
            $response = ['kind' => 'text', 'text' => collect($error->errors())->flatten()->first() ?? 'Periksa isian draf.'];
        } catch (HttpExceptionInterface) {
            $response = ['kind' => 'text', 'text' => 'Pilihan tidak tersedia atau Anda tidak memiliki izin. Gunakan /menu.'];
        } catch (RuntimeException $error) {
            $response = ['kind' => 'text', 'text' => $error->getMessage()];
        }
        $this->deliver($bot, $client, $update, $user, $response);
    }

    private function current(?TelegramConnection $bot, ProcessTelegramUpdate $update): bool
    {
        return $bot && $bot->status === 'active' && $bot->version === $update->botVersion
            && HouseholdIntegration::where('household_id', $bot->household_id)->where('telegram_connection_id', $bot->id)->exists();
    }

    private function remember(TelegramConnection $bot, ProcessTelegramUpdate $update, array $response): void
    {
        DB::table('telegram_bot_updates')->where('telegram_connection_id', $bot->id)->where('update_id', $update->update)->update(['response' => json_encode($response, JSON_THROW_ON_ERROR)]);
    }

    private function pair(TelegramConnection $bot, TelegramClient $client, ProcessTelegramUpdate $update, string $code): void
    {
        $candidate = DB::table('telegram_codes')->where('telegram_connection_id', $bot->id)->where('digest', hash('sha256', $code))->first();
        $user = $candidate ? User::where('household_id', $bot->household_id)->where('must_change_password', false)->find($candidate->user_id) : null;
        if (! $user) {
            $client->reply($update->sender, 'Kode tidak berlaku pada bot ini. Buat kode dari akun Anda dan gunakan bot keluarga yang ditampilkan.');

            return;
        }
        $response = $this->ledger->locked($user, function () use ($user, $bot, $update, $code) {
            $current = TelegramConnection::whereKey($bot->id)->lockForUpdate()->first();
            $record = DB::table('telegram_bot_updates')->where('telegram_connection_id', $bot->id)->where('update_id', $update->update)->lockForUpdate()->first();
            if ($record?->response) {
                return json_decode($record->response, true, flags: JSON_THROW_ON_ERROR);
            }
            $valid = $this->current($current, $update) && DB::table('telegram_codes')->where('user_id', $user->id)->where('telegram_connection_id', $bot->id)->where('digest', hash('sha256', $code))->where('expires_at', '>', now())->lockForUpdate()->exists();
            $text = 'Kode tidak berlaku. Buat kode baru di Harmoni Kas.';
            if ($valid) {
                $created = DB::table('telegram_links')->insertOrIgnore(['user_id' => $user->id, 'telegram_id' => $update->sender, 'telegram_connection_id' => $bot->id]);
                if ($created) {
                    DB::table('telegram_codes')->where('user_id', $user->id)->delete();
                    $text = 'Akun tertaut ke bot keluarga. Gunakan /menu, kirim catatan seperti “beli makan 50rb”, atau foto nota.';
                } else {
                    $text = 'Akun web atau Telegram ini sudah tertaut pada bot keluarga. Putuskan pairing pribadi untuk menggantinya.';
                }
            }
            $response = ['kind' => 'text', 'text' => $text];
            $this->remember($bot, $update, $response);

            return $response;
        });
        $this->deliver($bot, $client, $update, $user, $response);
    }

    private function active(int $link): ?stdClass
    {
        return DB::table('telegram_drafts')->where('telegram_link_id', $link)->whereIn('state', ['collecting', 'ready'])->where('expires_at', '>', now())->orderByDesc('id')->first();
    }

    private function handle(User $user, TelegramConnection $bot, stdClass $link, ProcessTelegramUpdate $update, ?array $intent): array
    {
        $text = trim($update->text ?? '');
        if ($update->action) {
            if (preg_match('/\Anew:([a-z_]+)\z/', $update->action, $m) && in_array($m[1], FinanceActions::ACTIONS, true)) {
                return $this->start($user, $bot, $link, $update, $m[1], []);
            }
            if (preg_match('/\Aq:(saldo|tabungan|riwayat|ringkasan|laporan)(?::([0-9-]+))?\z/', $update->action, $m)) {
                return ['kind' => 'query', 'action' => $m[1], 'argument' => $m[2] ?? null];
            }
            if (preg_match('/\Amenu:(main|catat|dompet|kategori|tabungan)\z/', $update->action, $m)) {
                return ['kind' => 'menu', 'section' => $m[1]];
            }
            if (preg_match('/\Ad:(\d+):(\d+):(c|x|edit|field|p|page)(?::(\d+))?(?::([a-z0-9_]+))?\z/', $update->action, $m)) {
                return $this->callback($user, $link, $m);
            }

            return ['kind' => 'text', 'text' => 'Tombol tidak berlaku. Gunakan /menu untuk memulai.'];
        }
        if (preg_match('/\A\/koreksi\s+(\d+)\s+(\S+)\s+(.+)\z/su', $text, $m)) {
            $draft = $this->draft($link, (int) $m[1]);
            if (! in_array($draft->state, ['collecting', 'ready'], true) || $draft->expires_at <= now()->toDateTimeString()) {
                return ['kind' => 'text', 'text' => 'Draf tidak berlaku lagi.'];
            }
            if (! in_array($draft->action, ['income', 'expense'], true)) {
                return ['kind' => 'draft', 'id' => $draft->id, 'edit' => true];
            }
            $data = json_decode($draft->payload, true);
            $data['amount'] = $this->flow->value($user, $draft->action, 'amount', $m[2], $data);
            $data['description'] = $this->flow->value($user, $draft->action, 'description', $m[3], $data);
            $this->save($user, $draft, $data);

            return ['kind' => 'draft', 'id' => $draft->id];
        }
        if (preg_match('/\A\/([a-z]+)(?:\s+(.+))?\z/isu', $text, $m)) {
            $command = strtolower($m[1]);
            if (in_array($command, ['start', 'menu', 'bantuan'], true)) {
                return ['kind' => 'menu', 'section' => 'main'];
            }
            if (in_array($command, ['catat', 'dompet', 'kategori', 'tabungan'], true)) {
                return ['kind' => 'menu', 'section' => $command];
            }
            if (in_array($command, ['saldo', 'riwayat', 'ringkasan', 'laporan'], true)) {
                return ['kind' => 'query', 'action' => $command, 'argument' => $m[2] ?? null];
            }
            if ($command === 'batal') {
                if ($active = $this->active($link->id)) {
                    DB::table('telegram_drafts')->where('id', $active->id)->update(['state' => 'cancelled', 'version' => $active->version + 1]);
                }

                return ['kind' => 'menu', 'section' => 'main', 'notice' => 'Draf dibatalkan.'];
            }
            if ($command === 'transfer') {
                return $this->start($user, $bot, $link, $update, 'transfer', []);
            }
            if ($command === 'batalkan') {
                return $this->start($user, $bot, $link, $update, 'reverse', isset($m[2]) ? ['entity' => $m[2]] : []);
            }

            return ['kind' => 'text', 'text' => 'Perintah belum dikenali. Gunakan /menu atau /bantuan.'];
        }
        if ($draft = $this->active($link->id)) {
            if ($draft->state === 'ready' || $update->file || preg_match('/\A(?:transfer|beli|terima|setor|tarik|buat|batalkan)\b/iu', $text)) {
                return ['kind' => 'draft', 'id' => $draft->id, 'notice' => 'Masih ada draf aktif. Lanjutkan, ubah, atau batalkan sebelum kegiatan baru.'];
            }
            $data = json_decode($draft->payload, true, flags: JSON_THROW_ON_ERROR);
            $field = $draft->awaiting ?? $this->flow->missing($user, $draft->action, $data);
            if (! $field) {
                return ['kind' => 'draft', 'id' => $draft->id];
            }
            $this->setField($data, $field, $this->flow->value($user, $draft->action, $field, $text, $data));
            $this->save($user, $draft, $data);

            return ['kind' => 'draft', 'id' => $draft->id];
        }
        if ($intent) {
            if (in_array($intent['action'], ['saldo', 'riwayat', 'ringkasan', 'laporan'], true)) {
                return ['kind' => 'query', 'action' => $intent['action'], 'argument' => $intent['data']['month'] ?? null];
            }

            return $this->start($user, $bot, $link, $update, $intent['action'], $intent['data']);
        }

        return ['kind' => 'text', 'text' => 'Gunakan /menu untuk memilih kegiatan, lalu isi satu per satu.'];
    }

    private function start(User $user, TelegramConnection $bot, stdClass $link, ProcessTelegramUpdate $update, string $action, array $raw): array
    {
        if ($active = $this->active($link->id)) {
            return ['kind' => 'draft', 'id' => $active->id, 'notice' => 'Selesaikan atau batalkan draf aktif, lalu pilih kegiatan baru.'];
        }
        $data = $this->flow->normalize($user, $action, $raw);
        $awaiting = $this->flow->missing($user, $action, $data);
        $id = DB::table('telegram_drafts')->insertGetId(['telegram_link_id' => $link->id, 'telegram_connection_id' => $bot->id, 'update_id' => $update->update, 'action' => $action, 'state' => $awaiting ? 'collecting' : 'ready', 'awaiting' => $awaiting, 'version' => 1, 'payload' => json_encode($data, JSON_THROW_ON_ERROR), 'expires_at' => now()->addMinutes(15)]);

        return ['kind' => 'draft', 'id' => $id];
    }

    private function draft(stdClass $link, int $id): stdClass
    {
        $draft = DB::table('telegram_drafts')->where('id', $id)->where('telegram_link_id', $link->id)->where('telegram_connection_id', $link->telegram_connection_id)->lockForUpdate()->first();
        if (! $draft) {
            throw ValidationException::withMessages(['draft' => 'Draf tidak tersedia untuk akun ini.']);
        }

        return $draft;
    }

    private function callback(User $user, stdClass $link, array $parts): array
    {
        $draft = $this->draft($link, (int) $parts[1]);
        if ($draft->state === 'completed') {
            return ['kind' => 'text', 'text' => 'Kegiatan sudah tersimpan. Gunakan /riwayat atau /saldo untuk memeriksa.'];
        }
        if ($draft->expires_at <= now()->toDateTimeString() || ! in_array($draft->state, ['collecting', 'ready'], true)) {
            return ['kind' => 'text', 'text' => 'Draf kedaluwarsa atau sudah dibatalkan. Gunakan /menu.'];
        }
        if ((int) $parts[2] !== (int) $draft->version) {
            return ['kind' => 'draft', 'id' => $draft->id, 'notice' => 'Tombol lama tidak berlaku. Gunakan versi draf terbaru di bawah.'];
        }
        $data = json_decode($draft->payload, true, flags: JSON_THROW_ON_ERROR);
        $operation = $parts[3];
        if ($operation === 'x') {
            DB::table('telegram_drafts')->where('id', $draft->id)->update(['state' => 'cancelled', 'version' => $draft->version + 1]);

            return ['kind' => 'menu', 'section' => 'main', 'notice' => 'Draf dibatalkan.'];
        }
        if ($operation === 'edit') {
            return ['kind' => 'draft', 'id' => $draft->id, 'edit' => true];
        }
        if ($operation === 'c') {
            if ($draft->state !== 'ready' || $this->flow->missing($user, $draft->action, $data)) {
                return ['kind' => 'draft', 'id' => $draft->id];
            }
            $result = $this->actions->execute($user, $draft->action, $data);
            DB::table('telegram_drafts')->where('id', $draft->id)->update(['state' => 'completed', 'version' => $draft->version + 1, 'result' => json_encode($result, JSON_THROW_ON_ERROR), 'entry_id' => $result['type'] === 'entry' ? $result['id'] : null]);

            return ['kind' => 'text', 'text' => $this->flow->title($draft->action).' tersimpan. Referensi #'.$result['id'].'. Gunakan /saldo, /riwayat, atau /menu.'];
        }
        $fields = array_keys($this->flow->fields($user, $draft->action, $data));
        $field = $fields[(int) ($parts[4] ?? -1)] ?? null;
        if (! $field) {
            throw ValidationException::withMessages(['draft' => 'Isian tidak tersedia.']);
        }
        if ($operation === 'page') {
            return ['kind' => 'draft', 'id' => $draft->id, 'page' => max(1, (int) ($parts[5] ?? 1))];
        }
        if ($operation === 'field') {
            $this->save($user, $draft, $data, $field);
        } elseif ($operation === 'p') {
            if ($field !== $draft->awaiting) {
                throw ValidationException::withMessages(['draft' => 'Pilihan bukan untuk isian yang sedang diminta.']);
            }
            $this->setField($data, $field, $this->flow->value($user, $draft->action, $field, $parts[5] ?? '', $data));
            $this->save($user, $draft, $data);
        }

        return ['kind' => 'draft', 'id' => $draft->id];
    }

    private function setField(array &$data, string $field, string $value): void
    {
        if ($field === 'entity_id') {
            unset($data['name'], $data['institution'], $data['account_number']);
        }
        if ($field === 'wallet_id') {
            unset($data['target_wallet_id']);
        }
        if ($field === 'type') {
            unset($data['institution'], $data['account_number']);
        }
        $data[$field] = $value;
    }

    private function save(User $user, stdClass $draft, array $data, ?string $awaiting = null): void
    {
        $awaiting ??= $this->flow->missing($user, $draft->action, $data);
        DB::table('telegram_drafts')->where('id', $draft->id)->update(['payload' => json_encode($data, JSON_THROW_ON_ERROR), 'awaiting' => $awaiting, 'state' => $awaiting ? 'collecting' : 'ready', 'version' => $draft->version + 1]);
    }

    private function deliver(TelegramConnection $bot, TelegramClient $client, ProcessTelegramUpdate $update, ?User $user, array $response): void
    {
        if (! $this->current($bot->fresh(), $update)) {
            return;
        }
        if ($user && ! DB::table('telegram_links')->where('id', $update->link)->where('telegram_connection_id', $bot->id)->where('user_id', $user->id)->exists() && $response['kind'] !== 'text') {
            return;
        }
        $sender = $update->sender;
        if ($response['kind'] === 'text') {
            $client->reply($sender, $response['text']);

            return;
        }
        if (! $user) {
            return;
        }
        if ($response['kind'] === 'query') {
            try {
                $this->queries->run($client, $sender, $user, $response['action'], $response['argument'] ?? null);
            } catch (ValidationException) {
                $client->reply($sender, 'Gunakan periode YYYY-MM yang sah, misalnya /laporan '.now('Asia/Jakarta')->format('Y-m').'.');
            }

            return;
        }
        if ($response['kind'] === 'menu') {
            $this->menu($client, $sender, $response['section'], $response['notice'] ?? '');

            return;
        }
        $draft = DB::table('telegram_drafts')->where('id', $response['id'])->where('telegram_connection_id', $bot->id)->where('telegram_link_id', $update->link)->first();
        if (! $draft) {
            return;
        }
        if ($draft->state === 'completed') {
            $client->reply($sender, 'Kegiatan sudah tersimpan. Gunakan /riwayat.');

            return;
        }
        if (! in_array($draft->state, ['collecting', 'ready'], true) || $draft->expires_at <= now()->toDateTimeString()) {
            $client->reply($sender, 'Draf tidak berlaku lagi. Gunakan /menu.');

            return;
        }
        $data = json_decode($draft->payload, true);
        $fields = $this->flow->fields($user, $draft->action, $data);
        $prefix = 'd:'.$draft->id.':'.$draft->version.':';
        $buttons = [];
        $lines = array_filter([$response['notice'] ?? '', 'Draf #'.$draft->id.' · '.$this->flow->title($draft->action)]);
        if (isset($data['store'])) {
            $lines[] = 'Toko: '.$data['store'];
        }
        if (isset($data['receipt_date'])) {
            $lines[] = 'Tanggal nota (referensi): '.$data['receipt_date'];
        }
        foreach ($fields as $field => $label) {
            if (! isset($data[$field])) {
                continue;
            }
            $options = $this->flow->options($user, $draft->action, $field, $data);
            $value = $options?->get($data[$field]) ?? (in_array($field, ['amount', 'fee', 'opening', 'target'], true) ? 'Rp '.Rupiah::input($data[$field]) : $data[$field]);
            $lines[] = $label.': '.$value;
        }
        if ($draft->action === 'transfer' && isset($data['amount'], $data['fee'])) {
            $lines[] = 'Total debit asal: Rp '.Rupiah::input((int) $data['amount'] + (int) $data['fee']);
        }
        if ($draft->action === 'reverse' && isset($data['entity_id'])) {
            $entry = $this->ledger->scope($user, 'entries')->where('id', $data['entity_id'])->first();
            if ($entry) {
                $lines[] = 'Efek transaksi asli akan dibalik, termasuk biaya admin Rp '.Rupiah::input($entry->fee).'.';
            }
        }
        if ($response['edit'] ?? false) {
            $lines[] = 'Pilih isian yang ingin diubah.';
            foreach (array_keys($fields) as $index => $field) {
                $buttons[] = [['text' => $fields[$field], 'callback_data' => $prefix.'field:'.$index]];
            }
        } elseif ($draft->awaiting) {
            $field = $draft->awaiting;
            $lines[] = 'Isi '.$fields[$field].'.';
            $options = $this->flow->options($user, $draft->action, $field, $data);
            if ($options !== null) {
                if ($options->isEmpty()) {
                    $lines[] = 'Belum ada pilihan yang sesuai. Batalkan draf dan siapkan dompet/kategori/target melalui /menu.';
                }
                $page = min(max(1, (int) ($response['page'] ?? 1)), max(1, (int) ceil($options->count() / 8)));
                $index = array_search($field, array_keys($fields), true);
                foreach ($options->slice(($page - 1) * 8, 8) as $key => $label) {
                    $buttons[] = [['text' => mb_substr($label, 0, 64), 'callback_data' => $prefix.'p:'.$index.':'.$key]];
                }
                $navigation = [];
                if ($page > 1) {
                    $navigation[] = ['text' => 'Sebelumnya', 'callback_data' => $prefix.'page:'.$index.':'.($page - 1)];
                }
                if ($page * 8 < $options->count()) {
                    $navigation[] = ['text' => 'Berikutnya', 'callback_data' => $prefix.'page:'.$index.':'.($page + 1)];
                }
                if ($navigation) {
                    $buttons[] = $navigation;
                }
            } else {
                $lines[] = in_array($field, ['amount', 'target', 'fee', 'opening'], true) ? 'Contoh: 50.000 atau 50rb. Gunakan 0 untuk biaya/saldo awal kosong.' : 'Kirim nilai isian ini sebagai pesan berikutnya.';
            }
        } else {
            $lines[] = 'Periksa seluruh isian sebelum menyimpan.';
            $buttons[] = [['text' => 'Konfirmasi', 'callback_data' => $prefix.'c']];
        }
        $buttons[] = [['text' => 'Ubah', 'callback_data' => $prefix.'edit'], ['text' => 'Batal', 'callback_data' => $prefix.'x']];
        $client->reply($sender, implode("\n", $lines), $buttons);
    }

    private function menu(TelegramClient $client, string $sender, string $section, string $notice): void
    {
        $items = match ($section) {
            'catat' => ['income' => 'Pemasukan', 'expense' => 'Pengeluaran'],
            'dompet' => ['wallet_create' => 'Tambah dompet', 'wallet_edit' => 'Edit dompet'],
            'kategori' => ['category_create' => 'Tambah kategori', 'category_edit' => 'Edit kategori'],
            'tabungan' => ['goal_create' => 'Buat target', 'deposit' => 'Setor tabungan', 'withdraw' => 'Tarik tabungan'],
            default => ['income' => 'Pemasukan', 'expense' => 'Pengeluaran', 'transfer' => 'Transfer', 'deposit' => 'Setor tabungan', 'withdraw' => 'Tarik tabungan', 'wallet_create' => 'Tambah dompet', 'wallet_edit' => 'Edit dompet', 'category_create' => 'Tambah kategori', 'category_edit' => 'Edit kategori', 'goal_create' => 'Buat target', 'reverse' => 'Batalkan transaksi'],
        };
        $buttons = [];
        foreach ($items as $action => $label) {
            $buttons[] = [['text' => $label, 'callback_data' => 'new:'.$action]];
        }
        if ($section === 'main') {
            foreach (['saldo' => 'Saldo', 'riwayat' => 'Riwayat', 'ringkasan' => 'Ringkasan', 'laporan' => 'Laporan PDF'] as $action => $label) {
                $buttons[] = [['text' => $label, 'callback_data' => 'q:'.$action]];
            }
        }
        if ($section === 'tabungan') {
            $buttons[] = [['text' => 'Lihat progres', 'callback_data' => 'q:tabungan']];
        }
        if ($section !== 'main') {
            $buttons[] = [['text' => 'Menu utama', 'callback_data' => 'menu:main']];
        }
        $client->reply($sender, ($notice ? $notice."\n" : '').'Pilih kegiatan. Anda juga dapat menulis satu kegiatan, misalnya “transfer 500rb dari BCA ke tunai, biaya 2.500”, atau mengirim foto nota. Setiap perubahan perlu konfirmasi.', $buttons);
    }
}
