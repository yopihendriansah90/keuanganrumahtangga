<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ledger;
use Barryvdh\DomPDF\Facade\Pdf;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceController extends Controller
{
    private const AMOUNT = 'required|integer|min:1|max:999999999999999';

    public function __construct(private Ledger $ledger) {}

    public function dashboard(Request $request)
    {
        $user = $request->user();
        $report = $this->ledger->report($user, now()->format('Y-m'));
        $wallets = $this->ledger->scope($user, 'wallets')->orderBy('name')->get();
        $goals = $this->ledger->goals($user)->orderBy('goals.id')->get();

        return view('dashboard', compact('report', 'wallets', 'goals'));
    }

    public function wallets(Request $request)
    {
        $wallets = $this->ledger->scope($request->user(), 'wallets')
            ->leftJoin('goals', 'wallets.id', '=', 'goals.wallet_id')
            ->select('wallets.*', 'goals.id as goal_id')->orderBy('wallets.name')->get();
        return view('wallets', compact('wallets'));
    }

    public function categories(Request $request)
    {
        $categories = $this->ledger->scope($request->user(), 'categories')->orderBy('name')->get()->groupBy('kind');

        return view('categories', compact('categories'));
    }

    public function createWallet(Request $request)
    {
        return $this->saveManagementForm('tambah-dompet', 'wallets', 'Dompet ditambahkan.', function () use ($request) {
            $data = $request->validate([
                'name' => 'required|string|max:100',
                'type' => 'required|in:tunai,ewallet,bank',
                'owner' => 'required|in:suami,istri,bersama',
                'institution' => 'required_if:type,ewallet,bank|nullable|string|max:100',
                'account_number' => 'required_if:type,ewallet,bank|nullable|string|max:64',
                'opening' => 'nullable|integer|min:0|max:999999999999999',
            ]);
            $this->ledger->createWallet($request->user(), $data);
        });
    }

    public function updateWallet(Request $request, int $wallet)
    {
        return $this->saveManagementForm("edit-dompet-$wallet", 'wallets', 'Dompet diperbarui.', function () use ($request, $wallet) {
            $user = $request->user();
            $this->ledger->locked($user, function () use ($request, $user, $wallet) {
                $query = $this->ledger->scope($user, 'wallets')->where('id', $wallet);
                $current = $query->first() ?? abort(404);
                abort_unless($this->ledger->canUse($user, $current), 403);

                $rules = ['name' => 'required|string|max:100'];
                if ($current->type !== 'tunai') {
                    $rules['institution'] = 'required|string|max:100';
                    $rules['account_number'] = 'required|string|max:64';
                }
                $data = $request->validate($rules);
                if ($current->type !== 'tunai') {
                    $this->ledger->ensureWalletIdentityAvailable($user, $current->type, $data['institution'], $data['account_number'], $wallet);
                }

                $query->update($data);
            });
        });
    }

    public function createCategory(Request $request)
    {
        return $this->saveManagementForm('tambah-kategori', 'categories', 'Kategori ditambahkan.', function () use ($request) {
            $user = $request->user();
            $data = $request->validate(['name' => 'required|string|max:80', 'kind' => 'required|in:income,expense']);
            $this->ledger->locked($user, function () use ($data, $user) {
                $this->ensureCategoryNameAvailable($user, $data['kind'], $data['name']);
                DB::table('categories')->insert($data + ['household_id' => $user->household_id]);
            });
        });
    }

    public function updateCategory(Request $request, int $category)
    {
        return $this->saveManagementForm("edit-kategori-$category", 'categories', 'Kategori diperbarui.', function () use ($request, $category) {
            $user = $request->user();
            $this->ledger->locked($user, function () use ($request, $user, $category) {
                $query = $this->ledger->scope($user, 'categories')->where('id', $category);
                $current = $query->first() ?? abort(404);
                $data = $request->validate(['name' => 'required|string|max:80']);
                $this->ensureCategoryNameAvailable($user, $current->kind, $data['name'], $category);
                $query->update($data);
            });
        });
    }

    private function ensureCategoryNameAvailable(User $user, string $kind, string $name, ?int $except = null): void
    {
        $query = $this->ledger->scope($user, 'categories')->where(['kind' => $kind, 'name' => $name]);
        if ($except !== null) {
            $query->where('id', '!=', $except);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages(['name' => 'Kategori ini sudah tersedia.']);
        }
    }

    private function saveManagementForm(string $dialog, string $route, string $status, Closure $save): RedirectResponse
    {
        try {
            $save();
        } catch (ValidationException $exception) {
            throw $exception->errorBag($dialog)->redirectTo(route($route));
        }

        return to_route($route)->with('status', $status);
    }

    public function transactionForm(Request $request)
    {
        if ($request->query('jenis') !== 'transfer') {
            return view('cash-entry-page');
        }

        $user = $request->user();
        $wallets = $this->ledger->available($user)->orderBy('name')->get();
        $destinations = $this->ledger->ordinaryWallets($user)->orderBy('name')->get();

        return view('transaction', compact('wallets', 'destinations'));
    }

    public function createEntry(Request $request)
    {
        $returnUrl = $this->cashEntryReturnUrl($request);
        try {
            $data = $request->validate([
                'kind' => 'required|in:income,expense',
                'description' => 'required|string|max:200',
                'amount' => self::AMOUNT,
                'wallet_id' => 'required|integer|min:1',
                'category_id' => 'required|integer|min:1',
            ]);
            $this->ledger->record($request->user(), $data);
        } catch (ValidationException $exception) {
            if ($returnUrl !== null) {
                $exception->errorBag('catat-kas')->redirectTo($returnUrl);
            }

            throw $exception;
        }

        return redirect($returnUrl ?? route('ledger'))->with('status', 'Catatan kas tersimpan.');
    }

    private function cashEntryReturnUrl(Request $request): ?string
    {
        $page = $request->query('from');
        $month = $request->query('bulan');
        $source = filter_var($request->query('asal'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return match ($page) {
            'dashboard', 'wallets', 'categories', 'goals', 'telegram', 'profile' => route($page),
            'ledger' => route('ledger', is_string($month) && preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $month)
                ? ['bulan' => $month] : []),
            'transactions' => route('transactions', ['jenis' => 'transfer', 'asal' => $source ?: null]),
            default => null,
        };
    }

    public function transfer(Request $request)
    {
        $data = $request->validate([
            'description' => 'required|string|max:200',
            'amount' => self::AMOUNT,
            'fee' => 'nullable|integer|min:0|max:999999999999999',
            'wallet_id' => 'required|integer|min:1',
            'target_wallet_id' => 'required|integer|min:1|different:wallet_id',
        ]);
        $data['fee'] ??= 0;
        $this->ledger->transfer($request->user(), $data);

        return redirect()->route('ledger')->with('status', 'Transfer tersimpan.');
    }

    public function reverse(Request $request, int $entry)
    {
        $this->ledger->reverse($request->user(), $entry);

        return back()->with('status', 'Pembatalan tercatat dan saldo telah disesuaikan.');
    }

    public function goals(Request $request)
    {
        $user = $request->user();
        $goals = $this->ledger->goals($user)->orderBy('goals.id')->get();
        $wallets = $this->ledger->available($user)->orderBy('name')->get();
        $destinations = $this->ledger->ordinaryWallets($user)->orderBy('name')->get();
        $history = $this->ledger->scope($user, 'entries')->where('kind', 'saving')
            ->join('wallets as source', 'entries.wallet_id', '=', 'source.id')
            ->join('wallets as target', 'entries.target_wallet_id', '=', 'target.id')
            ->select('entries.*', 'source.name as wallet_name', 'target.name as target_name')
            ->latest('entries.id')->limit(30)->get();

        return view('goals', compact('goals', 'wallets', 'destinations', 'history'));
    }

    public function createGoal(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'target' => self::AMOUNT, 'wallet_id' => 'required|integer|min:1']);
        $this->ledger->createGoal($request->user(), $data);

        return back()->with('status', 'Target tabungan dibuat.');
    }

    public function moveGoal(Request $request, int $goal)
    {
        $data = $request->validate(['direction' => 'required|in:deposit,withdraw', 'amount' => self::AMOUNT, 'wallet_id' => 'required|integer|min:1']);
        $this->ledger->moveGoal($request->user(), $goal, $data);

        return back()->with('status', 'Mutasi tabungan tersimpan.');
    }

    public function monthly(Request $request)
    {
        $report = $this->report($request);

        return view('ledger', compact('report'));
    }

    public function download(Request $request)
    {
        $report = $this->report($request);
        $household = DB::table('households')->find($request->user()->household_id);

        return Pdf::loadView('report-pdf', compact('report', 'household'))->setPaper('a4', 'landscape')
            ->download('buku-kas-'.$report['month'].'.pdf');
    }

    private function report(Request $request): array
    {
        $data = $request->validate(['bulan' => ['nullable', 'date_format:Y-m', 'regex:/^[1-9]\d{3}-\d{2}$/']]);

        return $this->ledger->report($request->user(), $data['bulan'] ?? now()->format('Y-m'));
    }
}
