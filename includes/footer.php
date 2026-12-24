<!-- ── FOOTER ─────────────────────────────────────────────── -->
<footer class="site-footer">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4">
                <div class="footer-brand"><i class="bi bi-ev-station-fill me-2"></i>STARQE</div>
                <p style="color:rgba(255,255,255,.45);font-size:.85rem;max-width:300px;margin-top:.5rem">
                    Find and book EV charging stations across the Philippines. Drive electric, drive smart.
                </p>
            </div>
            <div class="col-6 col-lg-2">
                <div class="footer-heading">Navigate</div>
                <a href="<?= BASE_URL ?>/index.php"    class="footer-link">Home</a>
                <a href="<?= BASE_URL ?>/map.php"      class="footer-link">Live Map</a>
                <a href="<?= BASE_URL ?>/login.php"    class="footer-link">Login</a>
                <a href="<?= BASE_URL ?>/register.php" class="footer-link">Register</a>
            </div>
            <div class="col-6 col-lg-2">
                <div class="footer-heading">Features</div>
                <a href="<?= BASE_URL ?>/bookings.php"  class="footer-link">My Bookings</a>
                <a href="<?= BASE_URL ?>/favorites.php" class="footer-link">Favorites</a>
                <a href="<?= BASE_URL ?>/history.php"   class="footer-link">History</a>
            </div>
            <div class="col-lg-4">
                <div class="footer-heading">Contact</div>
                <p class="footer-link"><i class="bi bi-envelope me-2"></i><?= isset($settings) ? clean($settings['contact_email']) : 'support@starqe.ph' ?></p>
                <p class="footer-link"><i class="bi bi-geo-alt me-2"></i>Philippines</p>
            </div>
        </div>
        <div class="footer-bottom">
            <span>© <?= date('Y') ?> STARQE. All rights reserved.</span>
            <span style="color:rgba(255,255,255,.3);font-size:.8rem">Powered by OpenStreetMap · Leaflet.js</span>
        </div>
    </div>
</footer>

<!-- ── SCRIPTS ────────────────────────────────────────────── -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script src="<?= BASE_URL ?>/assets/js/app-core.js?v=<?= @filemtime(BASE_PATH.'/../assets/js/app-core.js') ?: time() ?>"></script>
<?php if(isset($extraScripts)) echo $extraScripts; ?>
<script>
// Auto-dismiss flash alerts
document.querySelectorAll('.flash-alert').forEach(el => setTimeout(()=>el.remove(),5000));
// Tooltips on every icon-only control (see APP.tooltips in app-core.js).
// Self-wiring from title/aria-label, so no markup needs data-bs-toggle,
// and it re-scans as the station list, admin tables and map popups
// re-render.
APP.tooltips.init();
</script>
</body>
</html>
