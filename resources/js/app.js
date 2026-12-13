import { initializeRupiahInputs } from './rupiah';
import Swal from 'sweetalert2';
import 'sweetalert2/dist/sweetalert2.min.css';

initializeRupiahInputs();

const dialogToOpen = document.querySelector('[data-reopen-dialog]')?.id
    ?? (location.hash === '#tambah-dompet' ? 'tambah-dompet' : null);

const dialogOpeners = [...document.querySelectorAll('[data-open-dialog]')];
for (const dialog of document.querySelectorAll('dialog[id]')) {
    const triggers = dialogOpeners.filter((trigger) => trigger.dataset.openDialog === dialog.id);
    if (!triggers.length) continue;

    let opener = triggers[0];
    const open = (trigger) => {
        if (dialog.open) return;
        opener = trigger;
        dialog.showModal();
        dialog.querySelector('[aria-invalid="true"]:not(:disabled)')?.focus();
    };
    for (const trigger of triggers) {
        trigger.addEventListener('click', (event) => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            open(trigger);
        });
    }
    dialog.addEventListener('close', () => opener.focus());
    dialog.querySelector('[data-close-dialog]')?.addEventListener('click', () => dialog.close());
    if (dialog.id === dialogToOpen) open(opener);
}

const walletSearch = document.querySelector('[data-wallet-search]');
if (walletSearch) {
    const owner = document.querySelector('[data-wallet-owner]');
    const rows = [...document.querySelectorAll('[data-wallet-row]')];
    const noResults = document.querySelector('[data-wallet-no-results]');
    const update = () => {
        const search = walletSearch.value.trim().toLocaleLowerCase('id');
        for (const row of rows) {
            const matchesName = row.dataset.walletName.toLocaleLowerCase('id').includes(search);
            const matchesOwner = !owner.value || row.dataset.walletOwnerValue === owner.value;
            row.hidden = !(matchesName && matchesOwner);
        }
        noResults.hidden = rows.some((row) => !row.hidden);
    };
    walletSearch.addEventListener('input', update);
    owner.addEventListener('change', update);
    update();
}

const confirmedForms = new WeakSet();
for (const form of document.querySelectorAll('[data-confirm]')) {
    form.addEventListener('submit', (event) => {
        if (confirmedForms.has(form)) {
            confirmedForms.delete(form);
            return;
        }

        event.preventDefault();
        Swal.fire({
            title: 'Konfirmasi tindakan',
            text: form.dataset.confirm,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, lanjutkan',
            cancelButtonText: 'Batal',
            reverseButtons: true,
            focusCancel: true,
        }).then(({ isConfirmed }) => {
            if (!isConfirmed) return;

            confirmedForms.add(form);
            form.requestSubmit();
        });
    });
}

const validationSummaries = [...document.querySelectorAll('[data-swal-validation]')];
if (validationSummaries.length) {
    const messages = validationSummaries.flatMap((summary) => [...summary.querySelectorAll('li, p')]
        .map((item) => item.textContent.trim())
        .filter(Boolean));
    if (messages.length) {
        const dialog = document.querySelector('dialog[open]');
        Swal.fire({
            title: 'Periksa masukan Anda',
            text: messages.join('\n'),
            icon: 'error',
            confirmButtonText: 'Mengerti',
            target: dialog ?? document.body,
        }).then(() => {
            (dialog?.querySelector('[aria-invalid="true"]:not(:disabled)')
                ?? document.querySelector('[aria-invalid="true"]:not(:disabled)'))?.focus();
        });
    }
}

const notification = document.querySelector('[data-swal-notification]');
if (notification) {
    const isError = notification.dataset.type === 'error';
    Swal.fire({
        title: isError ? 'Belum berhasil' : undefined,
        text: notification.textContent.trim(),
        icon: isError ? 'error' : 'success',
        toast: !isError,
        position: 'top-end',
        showConfirmButton: isError,
        confirmButtonText: 'Mengerti',
        timer: isError ? undefined : 5000,
        timerProgressBar: !isError,
    });
}

const kind = document.querySelector('[data-entry-kind]');
const categories = document.querySelector('[data-entry-category]');
if (kind && categories) {
    const emptyKind = kind.form.querySelector('[data-entry-empty-kind]');
    const filter = () => {
        for (const option of categories.options) {
            option.disabled = option.hidden = Boolean(option.dataset.kind && option.dataset.kind !== kind.value);
        }
        if (categories.selectedOptions[0]?.disabled) categories.value = '';
        emptyKind.hidden = [...categories.options].some((option) => option.dataset.kind === kind.value);
    };
    kind.addEventListener('change', filter);
    filter();
}

const walletType = document.querySelector('[data-wallet-type]');
if (walletType) {
    const fields = ['institution', 'account_number'].map((name) => walletType.form.elements.namedItem(name));
    const update = () => {
        for (const field of fields) {
            field.disabled = walletType.value === 'tunai';
            field.required = !field.disabled;
            field.closest('label').hidden = field.disabled;
        }
    };
    walletType.addEventListener('change', update);
    update();
}

for (const direction of document.querySelectorAll('[data-goal-direction]')) {
    const wallets = direction.form.elements.namedItem('wallet_id');
    const update = () => {
        for (const option of wallets.options) {
            option.disabled = option.hidden = option.dataset.withdrawOnly === 'true' && direction.value !== 'withdraw';
        }
        if (wallets.selectedOptions[0]?.disabled) wallets.value = '';
    };
    direction.addEventListener('change', update);
    update();
}

document.addEventListener('submit', (event) => {
    const form = event.target;
    const button = event.submitter ?? form.querySelector('button[type="submit"], input[type="submit"]');
    if (event.defaultPrevented || form.method !== 'post' || !button) return;

    button.disabled = true;
    button.dataset.pendingSubmit = '';
    const message = document.createElement('span');
    message.className = 'pending-message';
    message.setAttribute('role', 'status');
    message.textContent = 'Memproses…';
    button.after(message);
});

window.addEventListener('pageshow', () => {
    for (const button of document.querySelectorAll('[data-pending-submit]')) {
        button.disabled = false;
        delete button.dataset.pendingSubmit;
    }
    for (const message of document.querySelectorAll('.pending-message')) {
        message.remove();
    }
});
