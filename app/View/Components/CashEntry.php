<?php

namespace App\View\Components;

use App\Services\Ledger;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class CashEntry extends Component
{
    public function __construct(private Ledger $ledger, public bool $modal = false) {}

    public function render(): View
    {
        $request = request();
        $user = $request->user();
        $wallets = $this->ledger->available($user)->orderBy('name')->get();
        $categories = $this->ledger->scope($user, 'categories')->orderBy('name')->get();
        $context = $this->modal ? ['from' => $request->route()->getName()] : [];

        if ($this->modal && $request->routeIs('ledger')) {
            $context['bulan'] = $request->query('bulan');
        }
        if ($this->modal && $request->routeIs('transactions')) {
            $context['asal'] = $request->query('asal');
        }

        return view('components.cash-entry', [
            'wallets' => $wallets,
            'categories' => $categories,
            'action' => route('entries.create', $context),
        ]);
    }
}
