</main>

<footer class="footer">
    <div class="wrap footer-inner">
        <div>
            <a class="brand brand-light" href="<?= url('index.php') ?>">
                <span class="brand-plate">RM</span><span class="brand-name"><?= e(APP_NAME) ?></span>
            </a>
            <p class="footer-note">Sewa mobil harian di <?= e(APP_KOTA) ?>. Ambil dan kembalikan di kantor kami.</p>
        </div>
        <ul class="footer-contact">
            <li><?= icon('map-pin') ?><?= e(APP_ALAMAT) ?></li>
            <li><?= icon('phone') ?><?= e(APP_TELEPON) ?></li>
            <li><?= icon('clock') ?><?= e(APP_JAM) ?></li>
        </ul>
    </div>
    <div class="wrap footer-bottom">© <?= date('Y') ?> <?= e(APP_NAME) ?></div>
</footer>

<script src="<?= url('assets/js/app.js') ?>?v=3"></script>
</body>
</html>
