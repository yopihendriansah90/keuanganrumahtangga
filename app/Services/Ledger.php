<?php

namespace App\Services;

use App\Models\User;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class Ledger
{
    public function scope(User $user, string $table): Builder
    {
        return DB::table($table)->where($table.'.household_id', $user->household_id);
    }

    public function locked(User $user, Closure $operation): mixed
    {
        return DB::transaction(function () use ($user, $operation) {
            DB::table('households')->where('id', $user->household_id)->lockForUpdate()->first();

            return $operation();
        }, 3);
    }

    public function canUse(User $user, stdClass $wallet): bool
    {
        return $wallet->owner === 'bersama' || $wallet->owner === $user->role;
    }

    public function available(User $user): Builder
    {
        return $this->ordinaryWallets($user)->whereIn('owner', ['bersama', $user->role]);
    }

    public function ordinaryWallets(User $user): Builder
    {
        return $this->scope($user, 'wallets')->whereNotIn('id', DB::table('goals')->select('wallet_id'));
    }

    public function createWallet(User $user, array $data): int
    {
        return $this->locked($user, function () use ($user, $data) {
            $opening = (int) ($data['opening'] ?? 0);
            unset($data['opening']);
            if ($data['type'] === 'tunai') {
                $data['institution'] = $data['account_number'] = null;
            } else {
                $this->ensureWalletIdentityAvailable($user, $data['type'], $data['institution'], $data['account_number']);
            }
            if ($opening && ! in_array($data['owner'], ['bersama', $user->role], true)) {
                throw ValidationException::withMessages(['opening' => 'Saldo awal hanya dapat diisi untuk dompet Anda atau dompet bersama.']);
            }
            $wallet = $this->scope($user, 'wallets')->insertGetId($data + ['household_id' => $user->household_id, 'balance' => $opening]);
            if ($opening) {
                $this->insert($user, ['kind' => 'opening', 'wallet_id' => $wallet, 'amount' => $opening, 'description' => 'Saldo awal']);
            }

            return $wallet;
        });
    }

    public function ensureWalletIdentityAvailable(User $user, string $type, string $institution, string $accountNumber, ?int $except = null): void
    {
        $query = $this->scope($user, 'wallets')->where([
            'type' => $type, 'institution' => $institution, 'account_number' => $accountNumber,
        ]);
        if ($except !== null) {
            $query->where('id', '!=', $except);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages(['account_number' => 'Nomor ini sudah terdaftar di penyedia tersebut.']);
        }
    }

    public function record(User $user, array $data): int
    {
        return $this->locked($user, function () use ($user, $data) {
            $wallet = $this->wallet($user, $data['wallet_id']);
            $this->assertUse($user, $wallet);
            $this->assertOrdinary($wallet);
            $category = $this->scope($user, 'categories')->where('id', $data['category_id'])->where('kind', $data['kind'])->exists();
            if (! $category) {
                throw ValidationException::withMessages(['category_id' => 'Pilih kategori rumah tangga yang sesuai.']);
            }
            $this->adjust($wallet, $data['kind'] === 'income' ? $data['amount'] : -$data['amount']);

            return $this->insert($user, $data);
        });
    }

    public function transfer(User $user, array $data): int
    {
        return $this->locked($user, function () use ($user, $data) {
            $source = $this->wallet($user, $data['wallet_id']);
            $destination = $this->wallet($user, $data['target_wallet_id']);
            $this->assertOrdinary($source);
            $this->assertOrdinary($destination);

            return $this->move($user, $source, $destination, $data + ['kind' => 'transfer']);
        });
    }

    public function createGoal(User $user, array $data): int
    {
        return $this->locked($user, function () use ($user, $data) {
            $wallet = $this->wallet($user, $data['wallet_id']);
            $this->assertUse($user, $wallet);
            $this->assertOrdinary($wallet);
            if ((int) $wallet->balance !== 0) {
                throw ValidationException::withMessages(['wallet_id' => 'Dompet khusus harus memiliki saldo nol.']);
            }

            return DB::table('goals')->insertGetId($data);
        });
    }

    public function moveGoal(User $user, int $goalId, array $data): int
    {
        return $this->locked($user, function () use ($user, $goalId, $data) {
            $goal = $this->goals($user)->where('goals.id', $goalId)->first() ?? abort(404);
            $savings = $this->wallet($user, $goal->wallet_id);
            $daily = $this->wallet($user, $data['wallet_id']);
            $this->assertOrdinary($daily);
            [$source, $destination] = $data['direction'] === 'deposit' ? [$daily, $savings] : [$savings, $daily];

            return $this->move($user, $source, $destination, [
                'kind' => 'saving',
                'amount' => $data['amount'],
                'description' => ($data['direction'] === 'deposit' ? 'Setoran ' : 'Penarikan ').$goal->name,
            ]);
        });
    }

    public function reverse(User $user, int $id): int
    {
        return $this->locked($user, function () use ($user, $id) {
            $entry = $this->scope($user, 'entries')->where('id', $id)->first() ?? abort(404);
            abort_unless((int) $entry->user_id === (int) $user->id, 403);
            $source = $this->wallet($user, $entry->wallet_id);
            $this->assertUse($user, $source);
            if ($entry->kind === 'opening' || $entry->reverses_id || $this->scope($user, 'entries')->where('reverses_id', $id)->exists()) {
                throw ValidationException::withMessages(['entry' => 'Catatan ini tidak dapat dibatalkan.']);
            }
            if ($entry->target_wallet_id) {
                $this->adjust($this->wallet($user, $entry->target_wallet_id), -$entry->amount);
                $this->adjust($source, $entry->amount + $entry->fee);
            } else {
                $this->adjust($source, $entry->kind === 'income' ? -$entry->amount : $entry->amount);
            }

            return $this->insert($user, [
                'kind' => $entry->kind,
                'wallet_id' => $entry->wallet_id,
                'target_wallet_id' => $entry->target_wallet_id,
                'category_id' => $entry->category_id,
                'amount' => $entry->amount,
                'fee' => $entry->fee,
                'reverses_id' => $entry->id,
                'description' => 'Pembatalan: '.mb_substr($entry->description, 0, 240),
            ]);
        });
    }

    public function goals(User $user): Builder
    {
        return $this->scope($user, 'wallets')->join('goals', 'wallets.id', '=', 'goals.wallet_id')
            ->select('goals.*', 'wallets.balance', 'wallets.name as wallet_name', 'wallets.owner');
    }

    public function report(User $user, string $month): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month, 'Asia/Jakarta');
        $end = $start->copy()->addMonth();
        $entries = $this->scope($user, 'entries')
            ->leftJoin('wallets as source', 'entries.wallet_id', '=', 'source.id')
            ->leftJoin('wallets as target', 'entries.target_wallet_id', '=', 'target.id')
            ->leftJoin('categories', 'entries.category_id', '=', 'categories.id')
            ->join('users', 'entries.user_id', '=', 'users.id')
            ->leftJoin('entries as reversal', 'reversal.reverses_id', '=', 'entries.id')
            ->where('entries.recorded_at', '<', $end)
            ->select('entries.*', 'source.name as wallet_name', 'target.name as target_name', 'source.owner', 'categories.name as category', 'users.name as recorder', 'reversal.id as reversal_id')
            ->orderBy('entries.recorded_at')->orderBy('entries.id')->get();

        $opening = $running = $income = $expense = $initial = 0;
        $rows = collect();
        foreach ($entries as $entry) {
            $sign = $entry->reverses_id ? -1 : 1;
            $in = $entry->kind === 'income' ? $sign * $entry->amount : 0;
            $out = $entry->kind === 'expense' ? $sign * $entry->amount : $sign * $entry->fee;
            $seed = $entry->kind === 'opening' ? $entry->amount : 0;
            $entry->change = $in - $out + $seed;
            $running += $entry->change;
            if ($entry->recorded_at < $start->toDateTimeString()) {
                $opening = $running;

                continue;
            }
            $income += $in;
            $expense += $out;
            $initial += $seed;
            $entry->running = $running;
            $rows->push($entry);
        }

        return compact('month', 'opening', 'income', 'expense', 'initial', 'running', 'rows');
    }

    private function wallet(User $user, int $id): stdClass
    {
        return $this->scope($user, 'wallets')->where('id', $id)->first() ?? abort(404);
    }

    private function assertUse(User $user, stdClass $wallet): void
    {
        if (! $this->canUse($user, $wallet)) {
            throw ValidationException::withMessages(['wallet_id' => 'Gunakan dompet pribadi Anda atau dompet bersama.']);
        }
    }

    private function assertOrdinary(stdClass $wallet): void
    {
        if (DB::table('goals')->where('wallet_id', $wallet->id)->exists()) {
            throw ValidationException::withMessages(['wallet_id' => 'Dompet khusus hanya dapat dipakai melalui Tabungan Impian.']);
        }
    }

    private function move(User $user, stdClass $source, stdClass $destination, array $data): int
    {
        $this->assertUse($user, $source);
        if ($source->id === $destination->id) {
            throw ValidationException::withMessages(['target_wallet_id' => 'Pilih dompet tujuan yang berbeda.']);
        }
        $this->adjust($source, -($data['amount'] + ($data['fee'] ?? 0)));
        $this->adjust($destination, $data['amount']);

        return $this->insert($user, array_replace($data, ['wallet_id' => $source->id, 'target_wallet_id' => $destination->id]));
    }

    private function adjust(stdClass $wallet, int $change): void
    {
        $balance = $wallet->balance + $change;
        if ($balance < 0) {
            throw ValidationException::withMessages(['amount' => 'Saldo dompet tidak mencukupi.']);
        }
        DB::table('wallets')->where('id', $wallet->id)->update(['balance' => $balance]);
    }

    private function insert(User $user, array $data): int
    {
        return DB::table('entries')->insertGetId($data + [
            'household_id' => $user->household_id,
            'user_id' => $user->id,
            'recorded_at' => now('Asia/Jakarta'),
        ]);
    }
}
