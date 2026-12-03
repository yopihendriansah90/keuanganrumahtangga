@php
    $id = $category ? "edit-kategori-$category->id" : 'tambah-kategori';
    $bag = $errors->getBag($id);
@endphp
<x-management-dialog :id="$id" :title="$category ? 'Edit Kategori' : 'Tambah Kategori'"
    :action="$category ? route('categories.update', $category->id) : route('categories.create')" :edit="(bool) $category">
    <x-management-input :bag="$bag" :dialog="$id" name="name" label="Nama kategori"
        :value="$bag->any() ? old('name') : $category?->name" required autofocus />
    @unless($category)
        <label>Jenis
            <select name="kind" aria-describedby="{{ $id }}-kind-error" @if($bag->has('kind')) aria-invalid="true" @endif>
                <option value="expense" @selected($bag->any() && old('kind') === 'expense')>Pengeluaran</option>
                <option value="income" @selected($bag->any() && old('kind') === 'income')>Pemasukan</option>
            </select>
            <small id="{{ $id }}-kind-error" class="field-error">{{ $bag->first('kind') }}</small>
        </label>
    @endunless
</x-management-dialog>
