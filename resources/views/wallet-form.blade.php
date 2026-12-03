@php
    $id = $wallet ? "edit-dompet-$wallet->id" : 'tambah-dompet';
    $bag = $errors->getBag($id);
    $value = fn ($field, $default = null) => $bag->any() ? old($field, $default) : $default;
@endphp
<x-management-dialog :id="$id" :title="$wallet ? 'Edit Dompet' : 'Tambah Dompet'"
    :action="$wallet ? route('wallets.update', $wallet->id) : route('wallets.create')" :edit="(bool) $wallet">
    <x-management-input :bag="$bag" :dialog="$id" name="name" label="Nama dompet" :value="$value('name', $wallet?->name)" required autofocus />
    @unless($wallet)
        <label>Tipe
            <select name="type" data-wallet-type aria-describedby="{{ $id }}-type-error" @if($bag->has('type')) aria-invalid="true" @endif>
                @foreach(['tunai' => 'Tunai', 'bank' => 'Bank', 'ewallet' => 'E-wallet'] as $type => $label)
                    <option value="{{ $type }}" @selected($value('type') === $type)>{{ $label }}</option>
                @endforeach
            </select>
            <small id="{{ $id }}-type-error" class="field-error">{{ $bag->first('type') }}</small>
        </label>
        <label>Kepemilikan
            <select name="owner" aria-describedby="{{ $id }}-owner-error" @if($bag->has('owner')) aria-invalid="true" @endif>
                @foreach(['bersama', 'suami', 'istri'] as $owner)
                    <option value="{{ $owner }}" @selected($value('owner') === $owner)>{{ ucfirst($owner) }}</option>
                @endforeach
            </select>
            <small id="{{ $id }}-owner-error" class="field-error">{{ $bag->first('owner') }}</small>
        </label>
    @endunless
    @if(!$wallet || $wallet->type !== 'tunai')
        <x-management-input :bag="$bag" :dialog="$id" name="institution" label="Bank atau penyedia" :value="$value('institution', $wallet?->institution)" :required="(bool) $wallet" />
        <x-management-input :bag="$bag" :dialog="$id" name="account_number" label="Nomor rekening atau akun" :value="$value('account_number', $wallet?->account_number)" :required="(bool) $wallet" />
    @endif
    @unless($wallet)
        <x-management-input :bag="$bag" :dialog="$id" name="opening" label="Saldo awal (Rp)" :value="$value('opening', 0)" type="number" min="0" />
    @endunless
</x-management-dialog>
