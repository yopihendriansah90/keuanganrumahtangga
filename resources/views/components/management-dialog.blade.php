@props(['id', 'title', 'action' => null, 'edit' => false])

<dialog class="management-dialog" id="{{ $id }}" aria-labelledby="{{ $id }}-title"
    @if($errors->getBag($id)->any()) data-reopen-dialog @endif>
    <div class="dialog-body">
        <h2 id="{{ $id }}-title">{{ $title }}</h2>
        @if($action)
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
        @else
            {{ $slot }}
            <div class="actions dialog-actions">
                <button class="button" type="button" data-close-dialog>Tutup</button>
            </div>
        @endif
    </div>
</dialog>
