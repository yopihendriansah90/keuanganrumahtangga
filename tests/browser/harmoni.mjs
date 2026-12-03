import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import { browser } from 'vibium';

const base = process.env.HARMONI_QA_URL ?? 'http://127.0.0.1:8000';
assert.match(base, /^http:\/\/(?:127\.0\.0\.1|localhost)(?::\d+)?$/, 'Gunakan aplikasi lokal untuk akun uji.');
const output = 'storage/app/private/qa';
await mkdir(output, { recursive: true });
const session = await browser.start({ headless: true });
try {
    const page = await session.page();
    page.onDialog((dialog) => dialog.accept());
    const open = (path) => page.go(base + path);
    const find = (css) => page.find({ css });
    const fill = (name, value) => find('input[name="' + name + '"]').fill(value);
    const click = (selector) => find(selector).click();
    const choose = (name, value) => find('select[name="' + name + '"]').selectOption(value);
    const dialog = (id) => page.waitForFunction('document.getElementById(' + JSON.stringify(id) + ').open');
    const showDialog = async (id) => {
        await click('[data-open-dialog="' + id + '"]');
        await dialog(id);
    };
    const fillDialog = (name, value) => find('dialog[open] input[name="' + name + '"]').fill(value);
    const chooseDialog = (name, value) => find('dialog[open] select[name="' + name + '"]').selectOption(value);
    const saveDialog = () => click('dialog[open] button[type="submit"]');
    const seen = (value) => page.waitForFunction('document.body.innerText.includes(' + JSON.stringify(value) + ')');
    const capture = async (name) => writeFile(output + '/' + name + '.png', await page.screenshot({ fullPage: true }));
    const fixture = Date.now().toString(36);
    const password = 'uji-kas-' + fixture;
    await page.setViewport({ width: 1440, height: 1000 });
    await open('/daftar');
    await fill('household', 'Keluarga Uji');
    await fill('name', 'Arif');
    await fill('email', 'uji-' + fixture + '@example.com');
    await fill('password', password);
    await fill('password_confirmation', password);
    await click('.auth-form button');
    await seen('Selamat datang');

    await open('/keluarga');
    await seen('Langganan Gratis');
    await fill('name', 'Nisa');
    await fill('email', 'istri-' + fixture + '@example.com');
    await fill('password', password);
    await click('form[action$="/istri"] button');
    await seen('Akun istri dibuat.');

    await open('/telegram');
    await click('form[action$="/kode"] button');
    await seen('/tautkan ');

    await showDialog('catat-kas');
    await seen('dompet yang bisa Anda gunakan');
    await seen('kategori transaksi');
    await click('#catat-kas [data-close-dialog]');

    await open('/tabungan');
    await click('a[href$="#tambah-dompet"]');
    await dialog('tambah-dompet');
    await seen('Belum ada dompet.');
    await fillDialog('name', 'Kas Bersama');
    await fillDialog('opening', '200000');
    await saveDialog();
    await seen('Dompet ditambahkan.');
    await showDialog('tambah-dompet');
    await fillDialog('name', 'Dompet Renovasi');
    await saveDialog();
    await seen('Dompet ditambahkan.');
    for (const [name, account] of [['BCA Bersama', '001001'], ['BCA Nisa', '001002']]) {
        await showDialog('tambah-dompet');
        await fillDialog('name', name);
        await chooseDialog('type', 'bank');
        await chooseDialog('owner', name === 'BCA Nisa' ? 'istri' : 'bersama');
        await fillDialog('institution', 'BCA');
        await fillDialog('account_number', account);
        await saveDialog();
        await seen(account);
    }
    await showDialog('tambah-dompet');
    await fillDialog('name', 'GoPay Bersama');
    await chooseDialog('type', 'ewallet');
    await fillDialog('institution', 'GoPay');
    await fillDialog('account_number', '08123456789');
    await saveDialog();
    await seen('GoPay Bersama');
    await find('[data-wallet-search]').fill('bca');
    await find('[data-wallet-owner]').selectOption('istri');
    assert.deepEqual(await page.evaluate(() => [...document.querySelectorAll('[data-wallet-row]:not([hidden])')].map((row) => row.dataset.walletName)), ['BCA Nisa']);
    await find('[data-wallet-owner]').selectOption('suami');
    await seen('Dompet yang cocok tidak ditemukan.');
    await find('[data-wallet-owner]').selectOption('');
    await find('[data-wallet-search]').fill('');
    await capture('dompet-desktop');
    const editWallet = await page.evaluate(() => document.querySelector('[data-wallet-name="BCA Bersama"] [data-open-dialog]').dataset.openDialog);
    await showDialog(editWallet);
    await fillDialog('account_number', '001002');
    await saveDialog();
    await seen('Nomor ini sudah terdaftar');
    await dialog(editWallet);
    assert.deepEqual(await page.evaluate(() => [document.activeElement.name, document.activeElement.value]), ['account_number', '001002']);
    await page.keyboard.press('Tab');
    assert.ok(await page.evaluate(() => document.activeElement.closest('dialog')?.open));
    await capture('dompet-validasi-desktop');
    await page.keyboard.press('Escape');
    await page.waitForFunction('!document.querySelector("dialog[open]")');
    await page.waitForFunction('document.activeElement.dataset.openDialog === ' + JSON.stringify(editWallet));
    await showDialog(editWallet);
    await fillDialog('account_number', '001003');
    await saveDialog();
    await seen('Dompet diperbarui.');
    await seen('001003');

    await click('nav a[href$="/kategori"]');
    await seen('Belum ada kategori pengeluaran.');
    await showDialog('tambah-kategori');
    await fillDialog('name', 'Makan');
    await saveDialog();
    await seen('Kategori ditambahkan.');
    const editCategory = await page.evaluate(() => document.querySelector('[aria-label="Edit kategori Makan, Pengeluaran"]').dataset.openDialog);
    await showDialog(editCategory);
    await fillDialog('name', 'Makan Harian');
    await saveDialog();
    await seen('Kategori diperbarui.');
    await seen('Makan Harian');
    await capture('kategori-desktop');

    await open('/buku-kas');
    await click('.panel-heading [data-open-dialog="catat-kas"]');
    await dialog('catat-kas');
    await page.keyboard.press('Escape');
    await page.waitForFunction('!document.getElementById("catat-kas").open');
    await page.waitForFunction('document.activeElement.matches(".panel-heading [data-open-dialog=catat-kas]")');
    await click('.panel-heading [data-open-dialog="catat-kas"]');
    await dialog('catat-kas');
    assert.ok(await page.evaluate(() => !document.querySelector('#catat-kas [name="wallet_id"]').textContent.includes('BCA Nisa')));
    await chooseDialog('kind', 'income');
    await seen('Belum ada kategori untuk jenis ini.');
    await chooseDialog('kind', 'expense');
    const source = await page.evaluate(() => [...document.querySelectorAll('#catat-kas [name="wallet_id"] option')].find((x) => x.text.includes('Kas Bersama')).value);
    const category = await page.evaluate(() => document.querySelector('#catat-kas [name="category_id"] option[data-kind="expense"]').value);
    await chooseDialog('wallet_id', source);
    await chooseDialog('category_id', category);
    await fillDialog('amount', '300000');
    await fillDialog('description', 'Bubur untuk keluarga');
    await saveDialog();
    await page.waitForFunction('document.querySelector("#catat-kas[open] [name=amount][aria-invalid=true]")');
    assert.deepEqual(await page.evaluate(() => [
        document.activeElement.name,
        document.activeElement.value,
        document.querySelector('#catat-kas [name="description"]').value,
    ]), ['amount', '300000', 'Bubur untuk keluarga']);
    await capture('catat-kas-validasi-desktop');
    await fillDialog('amount', '30000');
    await saveDialog();
    await seen('Catatan kas tersimpan.');
    await seen('Rp 170.000');
    assert.ok(await page.evaluate(() => location.pathname === '/buku-kas' && !document.getElementById('catat-kas').open));
    const rowNumbers = (table) => page.evaluate(
        '[...document.querySelectorAll(' + JSON.stringify(table + ' tbody tr') + ')].map((row) => row.cells[0].textContent.trim())',
    );
    assert.deepEqual(await rowNumbers('section table'), ['1', '2']);
    await capture('buku-kas-desktop');
    await click('[data-open-dialog="report-preview"]');
    await page.waitForFunction('document.querySelector("dialog").open');
    assert.deepEqual(await rowNumbers('#report-preview table'), ['1', '2']);
    assert.equal(await page.evaluate(() => document.activeElement.textContent.trim()), 'Tutup');
    await capture('pratinjau-pdf-desktop');
    const pdf = await page.evaluate(async () => {
        const response = await fetch(document.querySelector('dialog a').href);
        const bytes = new Uint8Array(await response.arrayBuffer());
        return {
            status: response.status,
            type: response.headers.get('content-type'),
            bytes: btoa(Array.from(bytes, (byte) => String.fromCharCode(byte)).join('')),
        };
    });
    const pdfBytes = Buffer.from(pdf.bytes, 'base64');
    assert.deepEqual([pdf.status, pdf.type, pdfBytes.subarray(0, 5).toString()], [200, 'application/pdf', '%PDF-']);
    await writeFile(output + '/buku-kas.pdf', pdfBytes);
    await page.keyboard.press('Escape');
    await page.waitForFunction('!document.querySelector("dialog").open');
    assert.equal(await page.evaluate(() => document.activeElement.textContent.trim()), 'Ekspor PDF');

    await open('/catat?jenis=transfer');
    const destination = await page.evaluate(() => [...document.querySelectorAll('[name="target_wallet_id"] option')].find((x) => x.text.includes('BCA Nisa')).value);
    await choose('wallet_id', source);
    await choose('target_wallet_id', destination);
    await fill('amount', '50000');
    await fill('fee', '2500');
    await fill('description', 'Transfer untuk Nisa');
    await click('form[action$="/transfer"] button');
    await seen('Transfer tersimpan.');
    await seen('Rp 167.500');
    await click('tbody tr:last-child form button');
    await seen('Pembatalan tercatat');
    await seen('Rp 170.000');

    await open('/tabungan');
    await fill('name', 'Renovasi dapur');
    await fill('target', '1000000');
    const savings = await page.evaluate(() => [...document.querySelectorAll('#target [name="wallet_id"] option')].find((x) => x.text.includes('Dompet Renovasi')).value);
    await find('#target select[name="wallet_id"]').selectOption(savings);
    await click('form[action$="/tabungan"] button');
    await seen('Target tabungan dibuat.');
    await find('form[action$="/mutasi"] select[name="wallet_id"]').selectOption(source);
    await fill('amount', '50000');
    await click('form[action$="/mutasi"] button');
    await seen('5,0% tercapai');
    await capture('tabungan-desktop');
    await open('/');
    await seen('Bubur untuk keluarga');
    await capture('dashboard-desktop');

    await page.setViewport({ width: 390, height: 844 });
    await capture('dashboard-ponsel');
    for (const [path, name] of [['/dompet','dompet'],['/kategori','kategori'],['/tabungan','tabungan'],['/buku-kas','buku-kas']]) {
        await open(path);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'Gulir halaman melebar: ' + path);
        await capture(name + '-ponsel');
    }
    await find('[data-open-dialog="report-preview"]').tap();
    await page.waitForFunction('document.querySelector("dialog").open');
    await capture('pratinjau-pdf-ponsel');
    await find('dialog button').tap();
    await page.waitForFunction('!document.querySelector("dialog").open');
    await open('/kategori');
    await find('[data-open-dialog="tambah-kategori"]').tap();
    await dialog('tambah-kategori');
    await capture('kategori-modal-ponsel');
    await find('dialog[open] [data-close-dialog]').tap();
    await page.waitForFunction('!document.querySelector("dialog[open]")');
    await showDialog('tambah-kategori');
    await chooseDialog('kind', 'income');
    await fillDialog('name', 'Pendapatan');
    await saveDialog();
    await seen('Kategori ditambahkan.');
    await open('/');
    await find('.top-action[data-open-dialog="catat-kas"]').tap();
    await dialog('catat-kas');
    await chooseDialog('kind', 'income');
    const incomeCategory = await page.evaluate(() => document.querySelector('#catat-kas [data-kind="income"]').value);
    assert.ok(await page.evaluate(() => document.querySelector('#catat-kas [data-kind="expense"]').disabled));
    await chooseDialog('category_id', incomeCategory);
    await chooseDialog('wallet_id', source);
    await fillDialog('amount', '50000');
    await fillDialog('description', 'Pendapatan keluarga');
    await capture('catat-kas-ponsel');
    await saveDialog();
    await seen('Catatan kas tersimpan.');
    await seen('Pendapatan keluarga');
    assert.ok(await page.evaluate(() => location.pathname === '/' && !document.getElementById('catat-kas').open));

    await click('.sidebar-user button');
    await seen('Masuk ke Harmoni Kas');
    await fill('email', 'istri-' + fixture + '@example.com');
    await fill('password', password);
    await click('.auth-form button');
    await seen('Ganti kata sandi awal untuk melanjutkan.');
    await fill('current_password', password);
    await fill('password', password + '-baru');
    await fill('password_confirmation', password + '-baru');
    await click('form[action$="/kata-sandi"] button');
    await seen('Selamat datang');
    await open('/buku-kas');
    await seen('Bubur untuk keluarga');
    console.log('Vibium lulus: akun keluarga, dompet, kategori, transaksi, transfer, pembatalan, tabungan, pairing, PDF, dan tata letak ponsel.');
} finally {
    await session.stop();
}
