<?php

namespace App\Http\Controllers;

use App\Services\FinanceActions;
use App\Services\FinancialReport;
use App\Services\Ledger;
use App\Support\Rupiah;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class FinanceController extends Controller
{
    public function __construct(private Ledger $ledger, private FinanceActions $actions, private FinancialReport $reports) {}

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
            $this->normalizeAmounts($request, ['opening']);
            $this->actions->execute($request->user(), 'wallet_create', $request->all());
        });
    }

    public function updateWallet(Request $request, int $wallet)
    {
        return $this->saveManagementForm("edit-dompet-$wallet", 'wallets', 'Dompet diperbarui.', function () use ($request, $wallet) {
            $this->actions->execute($request->user(), 'wallet_edit', array_replace($request->all(), ['entity_id' => $wallet]));
        });
    }

    public function createCategory(Request $request)
    {
        return $this->saveManagementForm('tambah-kategori', 'categories', 'Kategori ditambahkan.', function () use ($request) {
            $this->actions->execute($request->user(), 'category_create', $request->all());
        });
    }

    public function updateCategory(Request $request, int $category)
    {
        return $this->saveManagementForm("edit-kategori-$category", 'categories', 'Kategori diperbarui.', function () use ($request, $category) {
            $this->actions->execute($request->user(), 'category_edit', array_replace($request->all(), ['entity_id' => $category]));
        });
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
            $this->normalizeAmounts($request, ['amount']);
            $request->validate(['kind' => 'required|in:income,expense']);
            $this->actions->execute($request->user(), $request->input('kind'), $request->all());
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
        $this->normalizeAmounts($request, ['amount', 'fee']);
        $this->actions->execute($request->user(), 'transfer', $request->all());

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
        try {
            $this->normalizeAmounts($request, ['target']);
            $this->actions->execute($request->user(), 'goal_create', $request->all());
        } catch (ValidationException $exception) {
            throw $exception->errorBag('buat-target');
        }

        return back()->with('status', 'Target tabungan dibuat.');
    }

    public function moveGoal(Request $request, int $goal)
    {
        try {
            $this->normalizeAmounts($request, ['amount']);
            $request->validate(['direction' => 'required|in:deposit,withdraw']);
            $this->actions->execute($request->user(), $request->input('direction'), array_replace($request->all(), ['goal_id' => $goal]));
        } catch (ValidationException $exception) {
            throw $exception->errorBag("mutasi-tabungan-$goal");
        }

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

        return $this->reports->pdf($request->user(), $report['month'])
            ->download('buku-kas-'.$report['month'].'.pdf');
    }

    private function normalizeAmounts(Request $request, array $fields): void
    {
        $normalized = [];
        $errors = [];
        foreach ($fields as $field) {
            if (! $request->exists($field) || $request->input($field) === null || $request->input($field) === '') {
                continue;
            }
            $digits = Rupiah::digits($request->input($field));
            if ($digits === null) {
                $errors[$field] = 'Gunakan nominal rupiah bulat, misalnya 1.000.000, tanpa desimal atau singkatan.';
            } elseif (strlen($digits) > 15) {
                $errors[$field] = 'Nominal maksimal Rp 999.999.999.999.999.';
            } else {
                $normalized[$field] = $digits;
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $request->merge($normalized);
    }

    private function report(Request $request): array
    {
        $data = $request->validate(['bulan' => ['nullable', 'date_format:Y-m', 'regex:/^[1-9]\d{3}-\d{2}$/']]);

        return $this->reports->data($request->user(), $data['bulan'] ?? null);
    }
}
