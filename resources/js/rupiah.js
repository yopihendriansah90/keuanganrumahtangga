const formatMessage = 'Gunakan nominal rupiah bulat, misalnya 1.000.000, tanpa desimal atau singkatan.';
const maximum = '999999999999999';

export function rupiahDigits(value) {
    const match = String(value).replaceAll('\u00a0', ' ').trim()
        .match(/^(?:Rp *)?([0-9]+|[1-9][0-9]{0,2}(?:\.[0-9]{3})+)$/i);
    return match ? match[1].replaceAll('.', '').replace(/^0+(?=[0-9])/, '') : null;
}

export function groupRupiah(digits) {
    if (digits.length > maximum.length) return digits;
    return digits.replace(/\B(?=([0-9]{3})+(?![0-9]))/g, '.');
}

function positionAfterDigits(text, count) {
    if (!count) return 0;
    for (let index = 0, seen = 0; index < text.length; index++) {
        if (/[0-9]/.test(text[index]) && ++seen === count) return index + 1;
    }
    return text.length;
}

function digitCount(text) {
    return (text.match(/[0-9]/g) ?? []).length;
}

export function initializeRupiahInputs(root = document) {
    for (const input of root.querySelectorAll('[data-rupiah]')) {
        if (input.dataset.rupiahReady) continue;
        input.dataset.rupiahReady = 'true';
        const error = document.getElementById(`${input.id}-error`);
        let previous = null;
        let edited = false;

        const validate = () => {
            const digits = rupiahDigits(input.value);
            let message = '';
            if (input.value !== '' && digits === null) message = formatMessage;
            else if (digits !== null && (digits.length > maximum.length
                || (digits.length === maximum.length && digits > maximum))) {
                message = 'Nominal maksimal Rp 999.999.999.999.999.';
            } else if (digits === '0' && input.dataset.minimum === '1') {
                message = 'Nominal minimal Rp 1.';
            } else if (input.value === '' && input.required) {
                message = 'Isi nominal dalam rupiah.';
            }
            input.setCustomValidity(message);
            if (edited) {
                error.textContent = message;
                if (message) input.setAttribute('aria-invalid', 'true');
                else input.removeAttribute('aria-invalid');
            }
        };

        const format = (loose = false) => {
            const value = input.value;
            const start = digitCount(value.slice(0, input.selectionStart ?? value.length));
            const end = digitCount(value.slice(0, input.selectionEnd ?? value.length));
            const direction = input.selectionDirection;
            const digits = value === '' ? '' : (loose && /^[0-9.]*$/.test(value)
                ? value.replaceAll('.', '').replace(/^0+(?=[0-9])/, '')
                : rupiahDigits(value));
            if (digits !== null) {
                input.value = groupRupiah(digits);
                input.setSelectionRange(positionAfterDigits(input.value, start), positionAfterDigits(input.value, end), direction);
            }
            validate();
        };

        input.addEventListener('beforeinput', (event) => {
            previous = {
                valid: input.value === '' || rupiahDigits(input.value) !== null,
                type: event.inputType,
                data: event.data,
            };
            // A separator is presentation: deleting beside it also deletes the adjacent digit.
            const start = input.selectionStart;
            if (!event.cancelable || !previous.valid || start !== input.selectionEnd) return;
            if (event.inputType === 'deleteContentBackward' && input.value[start - 1] === '.') {
                event.preventDefault();
                input.setRangeText('', start - 2, start, 'end');
            } else if (event.inputType === 'deleteContentForward' && input.value[start] === '.') {
                event.preventDefault();
                input.setRangeText('', start, start + 2, 'end');
            } else return;
            edited = true;
            format(true);
            previous = null;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });

        input.addEventListener('input', (event) => {
            if (event.isComposing) return;
            edited = true;
            const loose = previous?.valid && (previous.type.startsWith('delete')
                || (previous.type === 'insertText' && /^[0-9]+$/.test(previous.data ?? '')));
            format(loose);
            previous = null;
        });

        input.addEventListener('paste', (event) => {
            const pasted = event.clipboardData?.getData('text');
            if (pasted === undefined) return;
            event.preventDefault();
            edited = true;
            const digits = rupiahDigits(pasted);
            if (digits === null) {
                // Preserve rejected content; never turn e.g. 1,50 into 150.
                input.setRangeText(pasted, input.selectionStart, input.selectionEnd, 'end');
                validate();
            } else {
                input.setRangeText(digits, input.selectionStart, input.selectionEnd, 'end');
                format(true);
            }
            previous = null;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });

        input.addEventListener('compositionend', () => {
            edited = true;
            previous = null;
            format();
        });
        input.addEventListener('invalid', () => {
            edited = true;
            validate();
        });
        input.addEventListener('blur', () => {
            if (edited) format();
        });
        input.form?.addEventListener('reset', () => queueMicrotask(() => {
            edited = true;
            previous = null;
            format();
        }));
        window.addEventListener('pageshow', () => format());
        format();
    }
}
