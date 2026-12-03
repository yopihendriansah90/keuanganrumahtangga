@props(['id', 'title', 'action', 'edit' => false])

<dialog class="management-dialog" id="{{ $id }}" aria-labelledby="{{ $id }}-title"
    @if($errors->getBag($id)->any()) data-reopen-dialog @endif>
    <div class="dialog-body">
        <h2 id="{{ $id }}-title">{{ $title }}</h2>
        <form class="form-grid" method="post" action="{{ $action }}">
            @csrf
            @if($edit)
                @method('PATCH')
            @endif
            {{ $slot }}
            <div class="actions dialog-actions">
                <button class="button" type="button" data-close-dialog>Batal</button>
                <button class="button primary" type="submit">Simpan</button>
            </div>
        </form>
    </div>
</dialog>
