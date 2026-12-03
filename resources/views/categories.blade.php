@extends('layout', ['title' => 'Kategori'])
@section('content')
<header class="page-heading">
    <div><h1>Kategori</h1></div>
    <button class="button primary" type="button" data-open-dialog="tambah-kategori"><x-icon name="plus" :size="17" /> Tambah Kategori</button>
</header>
<div class="two-col">
    @foreach(['income' => 'Pemasukan', 'expense' => 'Pengeluaran'] as $kind => $label)
        <section class="panel" aria-labelledby="kategori-{{ $kind }}">
            <h2 id="kategori-{{ $kind }}">{{ $label }}</h2>
            @if($categories->has($kind))
                <ul class="category-list">
                    @foreach($categories[$kind] as $category)
                        <li>
                            <strong>{{ $category->name }}</strong>
                            <button class="button" type="button" aria-label="Edit kategori {{ $category->name }}, {{ $label }}" data-open-dialog="edit-kategori-{{ $category->id }}">Edit</button>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="empty management-empty">Belum ada kategori {{ strtolower($label) }}.</p>
            @endif
        </section>
    @endforeach
</div>
@include('category-form', ['category' => null])
@foreach($categories->flatten(1) as $category)
    @include('category-form', ['category' => $category])
@endforeach
@endsection
