<?php

namespace App\Services;

use App\Models\User;
use App\Support\Rupiah;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class FinanceActions
{
    public const ACTIONS = ['income', 'expense', 'transfer', 'deposit', 'withdraw', 'wallet_create', 'wallet_edit', 'category_create', 'category_edit', 'goal_create', 'reverse'];

    public function __construct(private Ledger $ledger) {}

    public function execute(User $user, string $action, array $data): array
    {
        return $this->ledger->locked($user, function () use ($user, $action, $data) {
            $amount = 'required|integer|min:1|max:999999999999999';
            $zero = 'nullable|integer|min:0|max:999999999999999';
            $id = 'required|integer|min:1';
            $entry = ['wallet_id' => $id, 'amount' => $amount, 'description' => 'required|string|max:200'];
            $rules = match ($action) {
                'income', 'expense' => $entry + ['category_id' => $id],
                'transfer' => $entry + ['target_wallet_id' => $id.'|different:wallet_id', 'fee' => $zero],
                'deposit', 'withdraw' => ['wallet_id' => $id, 'goal_id' => $id, 'amount' => $amount],
                'wallet_create' => ['name' => 'required|string|max:100', 'type' => 'required|in:tunai,bank,ewallet', 'owner' => 'required|in:bersama,suami,istri', 'institution' => 'required_if:type,bank,ewallet|nullable|string|max:100', 'account_number' => 'required_if:type,bank,ewallet|nullable|string|max:64', 'opening' => $zero],
                'wallet_edit' => ['entity_id' => $id, 'name' => 'required|string|max:100', 'institution' => 'nullable|string|max:100', 'account_number' => 'nullable|string|max:64'],
                'category_create' => ['name' => 'required|string|max:80', 'kind' => 'required|in:income,expense'],
                'category_edit' => ['entity_id' => $id, 'name' => 'required|string|max:80'],
                'goal_create' => ['name' => 'required|string|max:120', 'wallet_id' => $id, 'target' => $amount],
                'reverse' => ['entity_id' => $id],
                default => throw ValidationException::withMessages(['action' => 'Kegiatan tidak tersedia.']),
            };
            foreach (['amount', 'target', 'opening', 'fee'] as $field) {
                if (! isset($data[$field]) || $data[$field] === '') {
                    continue;
                }
                $digits = Rupiah::digits($data[$field]);
                if ($digits === null) {
                    throw ValidationException::withMessages([$field => 'Gunakan nominal rupiah bulat yang valid.']);
                }
                $data[$field] = $digits;
            }
            $data = Validator::make($data, $rules)->validate();
            $type = 'entry';
            switch ($action) {
                case 'income': case 'expense':
                    $result = $this->ledger->record($user, $data + ['kind' => $action]);
                    break;
                case 'transfer':
                    $data['fee'] ??= 0;
                    $result = $this->ledger->transfer($user, $data);
                    break;
                case 'deposit': case 'withdraw':
                    $goal = $data['goal_id'];
                    unset($data['goal_id']);
                    $result = $this->ledger->moveGoal($user, $goal, $data + ['direction' => $action]);
                    break;
                case 'wallet_create':
                    $result = $this->ledger->createWallet($user, $data);
                    $type = 'wallet';
                    break;
                case 'wallet_edit':
                    $result = $data['entity_id'];
                    $current = $this->ledger->scope($user, 'wallets')->where('id', $result)->first() ?? abort(404);
                    abort_unless($this->ledger->canUse($user, $current), 403);
                    if ($current->type === 'tunai') {
                        $data = ['name' => $data['name']];
                    } else {
                        $data = Validator::make($data, ['name' => 'required|string|max:100', 'institution' => 'required|string|max:100', 'account_number' => 'required|string|max:64'])->validate();
                        $this->ledger->ensureWalletIdentityAvailable($user, $current->type, $data['institution'], $data['account_number'], $result);
                    }
                    $this->ledger->scope($user, 'wallets')->where('id', $result)->update($data);
                    $type = 'wallet';
                    break;
                case 'category_create': case 'category_edit':
                    $result = $data['entity_id'] ?? null;
                    $current = $result ? $this->ledger->scope($user, 'categories')->where('id', $result)->first() ?? abort(404) : null;
                    $kind = $current?->kind ?? $data['kind'];
                    $duplicates = $this->ledger->scope($user, 'categories')->where('kind', $kind)->where('name', $data['name']);
                    if ($result) {
                        $duplicates->where('id', '!=', $result);
                    }
                    if ($duplicates->exists()) {
                        throw ValidationException::withMessages(['name' => 'Kategori ini sudah tersedia.']);
                    }
                    if ($result) {
                        $this->ledger->scope($user, 'categories')->where('id', $result)->update(['name' => $data['name']]);
                    } else {
                        $result = DB::table('categories')->insertGetId(['household_id' => $user->household_id, 'kind' => $kind, 'name' => $data['name']]);
                    }
                    $type = 'category';
                    break;
                case 'goal_create':
                    $result = $this->ledger->createGoal($user, $data);
                    $type = 'goal';
                    break;
                case 'reverse':
                    $result = $this->ledger->reverse($user, $data['entity_id']);
            }

            return ['type' => $type, 'id' => (int) $result];
        });
    }
}
