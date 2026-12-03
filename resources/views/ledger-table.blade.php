@if($rows->isEmpty())
    <p class="empty">Belum ada transaksi pada periode ini.</p>
@else
    <div class="table-scroll" tabindex="0" role="region" aria-label="Tabel transaksi">
        <table>
            <thead><tr>@if($numbered ?? true)<th scope="col" class="numeric">No.</th>@endif<th scope="col">Tanggal dan waktu</th><th scope="col">Keterangan</th><th scope="col">Dompet</th><th scope="col">Kategori</th><th scope="col">Pencatat</th><th scope="col" class="numeric">Mutasi kas</th><th scope="col" class="numeric">Saldo berjalan</th>@if($actions)<th scope="col">Aksi</th>@endif</tr></thead>
            <tbody>
            @foreach($rows as $entry)
                @php($kind = ['income'=>'Pemasukan','expense'=>'Pengeluaran','transfer'=>'Transfer','saving'=>'Tabungan','opening'=>'Saldo awal'][$entry->kind])
                <tr>
                    @if($numbered ?? true)<td class="numeric">{{ $loop->iteration }}</td>@endif
                    <td><time datetime="{{ $entry->recorded_at }}">{{ \Illuminate\Support\Carbon::parse($entry->recorded_at)->format('d/m/Y H:i') }}</time></td>
                    <td>
                        <strong @class(['cancelled'=>$entry->reversal_id])>{{ $entry->description }}</strong>
                        <small>{{ $entry->reverses_id ? 'Pembalikan' : ($entry->reversal_id ? 'Dibatalkan' : $kind) }}</small>
                        @if($entry->fee)<small>{{ $entry->reverses_id ? 'Pengembalian biaya admin' : 'Biaya admin' }} <x-amount :value="$entry->fee" /></small>@endif
                    </td>
                    <td>
                        @if($entry->target_name && $entry->reverses_id)
                            {{ $entry->target_name }} → {{ $entry->wallet_name }}
                        @else
                            {{ $entry->wallet_name }} @if($entry->target_name) → {{ $entry->target_name }} @endif
                        @endif
                        <small>{{ ucfirst($entry->owner) }}</small>
                    </td>
                    <td>{{ $entry->category ?? '—' }}</td><td>{{ $entry->recorder }}</td>
                    <td class="numeric {{ $entry->change < 0 ? 'rose-text' : ($entry->change > 0 ? 'green-text' : 'muted') }}"><x-amount :value="$entry->change" />@if($entry->kind === 'transfer' || $entry->kind === 'saving')<small>Pokok <x-amount :value="$entry->amount" /></small>@endif</td>
                    <td class="numeric"><x-amount :value="$entry->running" /></td>
                    @if($actions)<td>
                        @if(!$entry->reversal_id && !$entry->reverses_id && $entry->kind !== 'opening' && (int)$entry->user_id === (int)auth()->id() && in_array($entry->owner,['bersama',auth()->user()->role],true))
                            <form action="{{ route('entries.reverse',$entry->id) }}" method="post" data-confirm="Batalkan catatan ini? Saldo akan dibalik.">@csrf<button class="button danger" type="submit">Batalkan</button></form>
                        @else — @endif
                    </td>@endif
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
