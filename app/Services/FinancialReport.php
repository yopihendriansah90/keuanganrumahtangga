<?php

namespace App\Services;

use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class FinancialReport
{
    public function __construct(private Ledger $ledger) {}

    public function data(User $user, ?string $month = null): array
    {
        $month ??= now('Asia/Jakarta')->format('Y-m');
        Validator::make(['bulan' => $month], ['bulan' => ['required', 'date_format:Y-m', 'regex:/^[1-9]\d{3}-(0[1-9]|1[0-2])$/']])->validate();

        return $this->ledger->report($user, $month);
    }

    public function pdf(User $user, ?string $month = null)
    {
        $report = $this->data($user, $month);
        $household = DB::table('households')->find($user->household_id);

        return Pdf::loadView('report-pdf', compact('report', 'household'))->setPaper('a4', 'landscape');
    }
}
