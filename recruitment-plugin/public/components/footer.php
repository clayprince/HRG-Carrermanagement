<?php
/**
 * public/components/footer.php
 *
 * Footer halaman Karir (public area).
 */
?>
<footer class="daw-recruitment__footer">
    <div class="daw-recruitment__footer-grid">
        <div><p class="daw-recruitment__footer-brand-copy">PT. Daya Adicipta Wisesa<br>Dealer resmi Honda di Indonesia Timur.</p></div>
        <div><h4>Perusahaan</h4><ul><li><a href="#">Tentang Kami</a></li><li><a href="#">Produk</a></li><li><a href="#">Layanan</a></li></ul></div>
        <div><h4>Karier</h4><ul><li><a href="<?= esc_url( recruitment_get_public_url( 'careers' ) ) ?>">Lowongan Kerja</a></li><li><a href="<?= esc_url( recruitment_get_public_url( recruitment_is_applicant_user() ? 'account-profile' : 'applicant-login' ) ) ?>">Akun Pelamar</a></li></ul></div>
        <div><h4>Kontak</h4><ul><li>recruitment@daw.co.id</li><li>0431-XXX-XXXX</li><li><a href="https://www.google.com/maps/search/?api=1&amp;query=PT%20Daya%20Adicipta%20Wisesa%2C%20Maumbi%2C%20Minahasa%20Utara%2C%20Sulawesi%20Utara" target="_blank" rel="noopener noreferrer">Kantor PT Daya Adicipta Wisesa, Maumbi</a></li></ul></div>
    </div>
    <div class="daw-recruitment__footer-bottom"><span>&copy; <?= esc_html( gmdate( 'Y' ) ) ?> PT. Daya Adicipta Wisesa.</span><a href="<?= esc_url( recruitment_get_public_url( 'portal' ) ) ?>">Admin Site</a></div>
</footer>
<?php require recruitment_get_plugin_path( 'public/components/screen-explorer.php' ); ?>
