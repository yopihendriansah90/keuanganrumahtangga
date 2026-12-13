<?php

namespace App\Services;

use App\Models\User;

class TelegramQueries
{
    public function __construct(private Ledger $ledger, private FinancialReport $reports) {}

    public function run(TelegramClient $client, string $sender, User $user, string $action, ?string $argument = null): void
    {
        $money = fn ($value) => ($value < 0 ? '−' : '').'Rp '.number_format(abs($value), 0, ',', '.');
        if ($action === 'saldo') {
            $wallets = $this->ledger->scope($user, 'wallets')->orderBy('name')->get();
            $lines = ['Saldo keluarga: '.$money($wallets->sum('balance'))];
            foreach ($wallets as $wallet) {
                $lines[] = $wallet->name.' ('.ucfirst($wallet->owner).'): '.$money($wallet->balance);
            }
            $this->replyLines($client, $sender, $lines);
        } elseif ($action === 'tabungan') {
            $lines = ['Tabungan keluarga'];
            foreach ($this->ledger->goals($user)->orderBy('goals.id')->get() as $goal) {
                $lines[] = $goal->name.': '.$money($goal->balance).' / '.$money($goal->target);
            }
            $this->replyLines($client, $sender, count($lines) > 1 ? $lines : ['Belum ada target. Gunakan /tabungan untuk membuat target.']);
        } elseif ($action === 'riwayat') {
            $page = max(1, min(100000, (int) ($argument ?? 1)));
            $entries = $this->ledger->scope($user, 'entries')->orderByDesc('recorded_at')->orderByDesc('id')->offset(($page - 1) * 10)->limit(11)->get();
            $lines = ['Riwayat transaksi · halaman '.$page];
            foreach ($entries->take(10) as $entry) {
                $lines[] = '#'.$entry->id.' · '.$entry->description.' · '.$money($entry->amount);
            }
            if ($entries->isEmpty()) {
                $lines[] = 'Belum ada transaksi pada halaman ini.';
            }
            $buttons = [];
            if ($page > 1) {
                $buttons[] = ['text' => 'Sebelumnya', 'callback_data' => 'q:riwayat:'.($page - 1)];
            }
            if ($entries->count() > 10) {
                $buttons[] = ['text' => 'Berikutnya', 'callback_data' => 'q:riwayat:'.($page + 1)];
            }
            $client->reply($sender, implode("\n", $lines), $buttons ? [$buttons] : []);
        } else {
            $report = $this->reports->data($user, $argument);
            if ($action === 'laporan') {
                $client->call('sendDocument', ['chat_id' => $sender, 'caption' => 'Buku Kas '.$report['month']], $this->reports->pdf($user, $report['month'])->output());
            } else {
                $client->reply($sender, 'Ringkasan '.$report['month']."\nSaldo pembuka: ".$money($report['opening'])."\nPemasukan: ".$money($report['income'])."\nPengeluaran: ".$money($report['expense'])."\nSaldo penutup: ".$money($report['running']));
            }
        }
    }

    private function replyLines(TelegramClient $client, string $sender, array $lines): void
    {
        $chunk = '';
        foreach ($lines as $line) {
            if (mb_strlen($chunk."\n".$line) > 3500) {
                $client->reply($sender, $chunk);
                $chunk = '';
            }
            $chunk .= ($chunk === '' ? '' : "\n").$line;
        }
        if ($chunk !== '') {
            $client->reply($sender, $chunk);
        }
    }
}
