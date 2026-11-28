/* RentalMobil — interaksi kecil tanpa library */
(function () {
    'use strict';

    var $ = function (sel, root) { return (root || document).querySelector(sel); };
    var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
    var rupiah = function (n) { return 'Rp' + Math.round(n).toLocaleString('id-ID'); };

    // ---- Menu (navbar publik & sidebar admin) ----
    $$('.nav-toggle').forEach(function (btn) {
        var target = document.getElementById(btn.getAttribute('aria-controls'));
        if (!target) return;
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            var open = target.classList.toggle('is-open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });
    document.addEventListener('click', function (e) {
        var sb = $('#sidebar.is-open');
        if (sb && !sb.contains(e.target)) sb.classList.remove('is-open');
    });

    // ---- Dropdown ----
    $$('[data-dropdown]').forEach(function (btn) {
        var dd = btn.closest('.dropdown');
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            var open = dd.classList.toggle('is-open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });
    document.addEventListener('click', function () {
        $$('.dropdown.is-open').forEach(function (d) { d.classList.remove('is-open'); });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') $$('.dropdown.is-open').forEach(function (d) { d.classList.remove('is-open'); });
    });

    // ---- Toast ----
    function closeToast(t) {
        t.classList.add('is-leaving');
        setTimeout(function () { t.remove(); }, 220);
    }
    $$('.toast').forEach(function (t) {
        $('.toast-close', t).addEventListener('click', function () { closeToast(t); });
        if (!t.classList.contains('toast-error')) setTimeout(function () { if (t.isConnected) closeToast(t); }, 6000);
    });

    // ---- Dialog / modal ----
    $$('[data-open]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var d = document.getElementById(btn.getAttribute('data-open'));
            if (d && d.showModal) d.showModal();
        });
    });
    $$('dialog.modal').forEach(function (d) {
        d.addEventListener('click', function (e) { if (e.target === d) d.close(); });
        $$('[data-close]', d).forEach(function (b) { b.addEventListener('click', function () { d.close(); }); });
    });
    var autoOpen = $('dialog.modal[data-autoopen]');
    if (autoOpen && autoOpen.showModal) autoOpen.showModal();

    // ---- Konfirmasi sebelum kirim form ----
    $$('form[data-confirm]').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            if (!window.confirm(f.getAttribute('data-confirm'))) e.preventDefault();
        });
    });

    // ---- Pratinjau file gambar ----
    $$('input[type=file][data-preview]').forEach(function (input) {
        var img = document.getElementById(input.getAttribute('data-preview'));
        input.addEventListener('change', function () {
            var f = input.files && input.files[0];
            if (!img) return;
            if (f && /^image\//.test(f.type)) {
                img.src = URL.createObjectURL(f);
                img.hidden = false;
            } else {
                img.hidden = true;
            }
        });
    });

    // ---- Tanggal kembali minimal = tanggal ambil + 1 ----
    $$('[data-date-start]').forEach(function (start) {
        var end = document.getElementById(start.getAttribute('data-date-start'));
        if (!end) return;
        var sync = function () {
            if (!start.value) return;
            var d = new Date(start.value + 'T00:00:00');
            d.setDate(d.getDate() + 1);
            var min = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            end.min = min;
            if (!end.value || end.value < min) end.value = min;
        };
        start.addEventListener('change', sync);
        sync();
    });

    // ---- Kalkulator pemesanan ----
    var formSewa = $('#form-sewa');
    if (formSewa) {
        var durasi = parseInt(formSewa.getAttribute('data-durasi'), 10) || 1;
        var dpPersen = parseFloat(formSewa.getAttribute('data-dp')) || 0;
        var list = $('#ringkasan-list'), total = $('#ringkasan-total'), dp = $('#ringkasan-dp');
        var submit = $('#btn-pesan'), kosong = $('#ringkasan-kosong');
        var hitung = function () {
            var sum = 0, html = '';
            $$('input[name="mobil[]"]:checked', formSewa).forEach(function (c) {
                var sub = parseFloat(c.getAttribute('data-tarif')) * durasi;
                sum += sub;
                html += '<li><span>' + c.getAttribute('data-nama') + '</span><span>' + rupiah(sub) + '</span></li>';
            });
            list.innerHTML = html;
            total.textContent = rupiah(sum);
            dp.textContent = rupiah(Math.ceil(sum * dpPersen / 100 / 1000) * 1000);
            submit.disabled = sum === 0;
            if (kosong) kosong.hidden = sum > 0;
        };
        $$('input[name="mobil[]"]', formSewa).forEach(function (c) {
            var card = c.closest('.pick-card');
            var mark = function () { if (card) card.classList.toggle('is-checked', c.checked); };
            c.addEventListener('change', function () { mark(); hitung(); });
            mark();
        });
        hitung();
    }

    // ---- Tombol nominal cepat di form pembayaran ----
    $$('[data-amount]').forEach(function (b) {
        b.addEventListener('click', function () {
            var input = document.getElementById(b.getAttribute('data-target') || 'jumlah_bayar');
            if (input) { input.value = b.getAttribute('data-amount'); input.dispatchEvent(new Event('input')); input.focus(); }
        });
    });

    // ---- Tampilkan bagian sesuai pilihan radio ----
    $$('[data-show-when]').forEach(function (el) {
        var parts = el.getAttribute('data-show-when').split('=');
        var name = parts[0], values = parts[1].split('|');
        var update = function () {
            var checked = $('input[name="' + name + '"]:checked');
            var show = checked && values.indexOf(checked.value) !== -1;
            el.hidden = !show;
            $$('input, select, textarea', el).forEach(function (i) {
                if (i.hasAttribute('data-required-when-shown')) i.required = show;
            });
        };
        $$('input[name="' + name + '"]').forEach(function (r) { r.addEventListener('change', update); });
        update();
    });
})();
