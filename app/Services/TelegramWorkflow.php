<?php

namespace App\Services;

use App\Models\User;
use App\Support\Rupiah;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TelegramWorkflow
{
    public function __construct(private Ledger $ledger) {}

    public function title(string $action): string
    {
        return ['income' => 'Pemasukan', 'expense' => 'Pengeluaran', 'transfer' => 'Transfer', 'deposit' => 'Setoran tabungan', 'withdraw' => 'Penarikan tabungan', 'wallet_create' => 'Tambah dompet', 'wallet_edit' => 'Edit dompet', 'category_create' => 'Tambah kategori', 'category_edit' => 'Edit kategori', 'goal_create' => 'Buat target', 'reverse' => 'Pembatalan transaksi'][$action];
    }

    public function fields(User $user, string $action, array $data): array
    {
        $fields = match ($action) {
            'income', 'expense' => ['amount' => 'Nominal', 'wallet_id' => 'Dompet', 'category_id' => 'Kategori', 'description' => 'Keterangan'],
            'transfer' => ['wallet_id' => 'Dompet asal', 'target_wallet_id' => 'Dompet tujuan', 'amount' => 'Nominal', 'fee' => 'Biaya admin', 'description' => 'Keterangan'],
            'deposit', 'withdraw' => ['goal_id' => 'Target tabungan', 'wallet_id' => 'Dompet operasional', 'amount' => 'Nominal'],
            'wallet_create' => ['name' => 'Nama dompet', 'type' => 'Tipe dompet', 'owner' => 'Kepemilikan', 'opening' => 'Saldo awal'],
            'wallet_edit' => ['entity_id' => 'Dompet yang diedit', 'name' => 'Nama dompet baru'],
            'category_create' => ['kind' => 'Jenis kategori', 'name' => 'Nama kategori'],
            'category_edit' => ['entity_id' => 'Kategori yang diedit', 'name' => 'Nama kategori baru'],
            'goal_create' => ['name' => 'Nama target', 'target' => 'Nominal target', 'wallet_id' => 'Dompet khusus bersaldo nol'],
            'reverse' => ['entity_id' => 'Transaksi yang dibatalkan'],
        };
        $bank = $action === 'wallet_create' && in_array($data['type'] ?? '', ['bank', 'ewallet'], true);
        if ($action === 'wallet_edit' && isset($data['entity_id'])) {
            $bank = $this->ledger->scope($user, 'wallets')->where('id', $data['entity_id'])->where('type', '!=', 'tunai')->exists();
        }
        if ($bank) {
            $fields += ['institution' => 'Bank atau penyedia', 'account_number' => 'Nomor rekening atau akun'];
        }

        return $fields;
    }

    public function options(User $user, string $action, string $field, array $data): ?Collection
    {
        if ($field === 'kind') {
            return collect(['expense' => 'Pengeluaran', 'income' => 'Pemasukan']);
        }
        if ($field === 'type') {
            return collect(['tunai' => 'Tunai', 'bank' => 'Bank', 'ewallet' => 'E-wallet']);
        }
        if ($field === 'owner') {
            return collect(['bersama' => 'Bersama', 'suami' => 'Suami', 'istri' => 'Istri']);
        }
        $query = null;
        $kind = 'wallet';
        if ($field === 'wallet_id' || $field === 'target_wallet_id') {
            $query = $field === 'target_wallet_id' || $action === 'withdraw' ? $this->ledger->ordinaryWallets($user) : $this->ledger->available($user);
            if ($action === 'goal_create') {
                $query->where('balance', 0);
            }
            if ($field === 'target_wallet_id' && isset($data['wallet_id'])) {
                $query->where('id', '!=', $data['wallet_id']);
            }
        } elseif ($field === 'category_id') {
            $query = $this->ledger->scope($user, 'categories')->where('kind', $action);
            $kind = 'category';
        } elseif ($field === 'goal_id') {
            $query = $this->ledger->goals($user);
            if ($action === 'withdraw') {
                $query->whereIn('wallets.owner', ['bersama', $user->role]);
            }
            $kind = 'goal';
        } elseif ($field === 'entity_id') {
            if ($action === 'wallet_edit') {
                $query = $this->ledger->scope($user, 'wallets')->whereIn('owner', ['bersama', $user->role]);
            } elseif ($action === 'category_edit') {
                $query = $this->ledger->scope($user, 'categories');
                $kind = 'category';
            } elseif ($action === 'reverse') {
                $query = $this->ledger->scope($user, 'entries')->where('user_id', $user->id)->whereNull('reverses_id')->where('kind', '!=', 'opening')
                    ->whereNotIn('id', DB::table('entries')->whereNotNull('reverses_id')->select('reverses_id'));
                $kind = 'entry';
            }
        }
        if (! $query) {
            return null;
        }
        $rows = $query->orderBy($kind === 'goal' ? 'goals.id' : 'id')->get();

        return $rows->mapWithKeys(function ($row) use ($kind) {
            $label = match ($kind) {
                'wallet' => $row->name.' · '.ucfirst($row->owner).($row->account_number ? ' · '.$row->institution.' '.$row->account_number : ''),
                'category' => $row->name.' · '.($row->kind === 'income' ? 'Pemasukan' : 'Pengeluaran'),
                'entry' => '#'.$row->id.' '.$row->description.' · Rp '.number_format($row->amount, 0, ',', '.'),
                default => $row->name,
            };

            return [(string) $row->id => $label];
        });
    }

    public function normalize(User $user, string $action, array $raw): array
    {
        $data = array_intersect_key($raw, array_flip(['name', 'type', 'owner', 'opening', 'fee', 'target', 'amount', 'description', 'institution', 'account_number', 'kind', 'store', 'receipt_date']));
        if ($action === 'transfer') {
            $data['fee'] ??= '0';
        }
        if ($action === 'wallet_create') {
            $data['opening'] ??= '0';
        }
        foreach (['wallet' => 'wallet_id', 'target_wallet' => 'target_wallet_id', 'category' => 'category_id', 'goal' => 'goal_id', 'entity' => 'entity_id'] as $name => $field) {
            if (! isset($raw[$name]) || ! is_scalar($raw[$name])) {
                continue;
            }
            $options = $this->options($user, $action, $field, $data);
            if ($options === null) {
                continue;
            }
            $needle = mb_strtolower(trim((string) $raw[$name]));
            $matches = $options->filter(fn ($label, $key) => mb_strtolower($label) === $needle || mb_strtolower(explode(' · ', $label)[0]) === $needle || ($action === 'reverse' && (string) $key === ltrim($needle, '#')));
            if ($matches->count() === 1) {
                $data[$field] = (string) $matches->keys()->first();
            }
        }
        foreach ($data as $field => $value) {
            try {
                $data[$field] = $this->value($user, $action, $field, $value, $data);
            } catch (ValidationException) {
                unset($data[$field]);
            }
        }

        return $data;
    }

    public function value(User $user, string $action, string $field, mixed $value, array $data): string
    {
        if (! is_string($value) && ! is_int($value)) {
            throw ValidationException::withMessages([$field => 'Masukkan nilai yang valid.']);
        }
        $value = trim((string) $value);
        if ($field === 'receipt_date') {
            Validator::make([$field => $value], [$field => 'required|date_format:Y-m-d'])->validate();

            return $value;
        }
        if ($options = $this->options($user, $action, $field, $data)) {
            if ($options->has($value)) {
                return $value;
            }
            $matches = $options->filter(fn ($label) => strcasecmp($label, $value) === 0 || strcasecmp(explode(' · ', $label)[0], $value) === 0);
            if ($matches->count() === 1) {
                return (string) $matches->keys()->first();
            }
            throw ValidationException::withMessages([$field => 'Pilih salah satu opsi yang tersedia. Nama yang sama perlu diperjelas.']);
        }
        if (in_array($field, ['amount', 'target', 'opening', 'fee'], true)) {
            if (preg_match('/\A(.+?)\s*(rb|ribu|k)\z/i', $value, $parts)) {
                $digits = Rupiah::digits($parts[1]);
                $digits = $digits === null ? null : (ltrim($digits.'000', '0') ?: '0');
            } else {
                $digits = Rupiah::digits($value);
            }
            if ($digits === null || strlen($digits) > 15 || ($digits === '0' && ! in_array($field, ['opening', 'fee'], true))) {
                throw ValidationException::withMessages([$field => 'Gunakan rupiah bulat yang sah hingga Rp 999.999.999.999.999.']);
            }

            return $digits;
        }
        $limit = match ($field) {
            'description' => 200, 'account_number' => 64, 'name' => $action === 'goal_create' ? 120 : (str_starts_with($action, 'category_') ? 80 : 100), default => 100
        };
        Validator::make([$field => $value], [$field => "required|string|max:$limit"])->validate();

        return $value;
    }

    public function missing(User $user, string $action, array $data): ?string
    {
        foreach ($this->fields($user, $action, $data) as $field => $label) {
            if (! isset($data[$field]) || $data[$field] === '') {
                return $field;
            }
        }

        return null;
    }
}
