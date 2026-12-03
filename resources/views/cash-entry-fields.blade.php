@if(!$ready)
    <div class="empty management-empty">
        @if($wallets->isEmpty())
            <p>Siapkan <a class="text-link" href="{{ route('wallets') }}#tambah-dompet">dompet yang bisa Anda gunakan</a>.</p>
        @endif
        @if($categories->isEmpty())
            <p>Siapkan <a class="text-link" href="{{ route('categories') }}">kategori transaksi</a>.</p>
        @endif
    </div>
@else
    @php($value = fn ($field, $default = null) => $bag->any() ? old($field, $default) : $default)
    <label>Jenis
        <select name="kind" data-entry-kind autofocus aria-describedby="catat-kas-kind-error" @if($bag->has('kind')) aria-invalid="true" @endif>
            <option value="expense" @selected($value('kind') === 'expense')>Pengeluaran</option>
            <option value="income" @selected($value('kind') === 'income')>Pemasukan</option>
        </select>
        <small class="field-error" id="catat-kas-kind-error">{{ $bag->first('kind') }}</small>
    </label>
    <x-management-input :bag="$bag" dialog="catat-kas" name="amount" label="Nominal (Rp)" :value="$value('amount')" type="number" min="1" inputmode="numeric" required />
    <label>Dompet
        <select name="wallet_id" required aria-describedby="catat-kas-wallet-error" @if($bag->has('wallet_id')) aria-invalid="true" @endif>
            <option value="">Pilih dompet</option>
            @foreach($wallets as $wallet)
                <option value="{{ $wallet->id }}" @selected($value('wallet_id', request()->query('asal')) == $wallet->id)>{{ $wallet->name }} · {{ ucfirst($wallet->owner) }} @if($wallet->account_number) · {{ $wallet->account_number }} @endif</option>
            @endforeach
        </select>
        <small class="field-error" id="catat-kas-wallet-error">{{ $bag->first('wallet_id') }}</small>
    </label>
    <label>Kategori
        <select name="category_id" required data-entry-category aria-describedby="catat-kas-category-error" @if($bag->has('category_id')) aria-invalid="true" @endif>
            <option value="">Pilih kategori</option>
            @foreach($categories as $category)
                <option value="{{ $category->id }}" data-kind="{{ $category->kind }}" @selected($value('category_id') == $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
        <small class="field-error" id="catat-kas-category-error">{{ $bag->first('category_id') }}</small>
    </label>
    <p class="muted" data-entry-empty-kind hidden>Belum ada kategori untuk jenis ini. <a class="text-link" href="{{ route('categories') }}">Kelola Kategori</a></p>
    <x-management-input :bag="$bag" dialog="catat-kas" name="description" label="Keterangan" :value="$value('description')" maxlength="200" required />
@endif
