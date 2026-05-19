<?php
/**
 * KINORU DIMIS — Footer Layout
 * Closes main content wrapper and loads scripts.
 */
$appUrl = defined('APP_URL') ? APP_URL : '/kinoru-dimis/public';
?>
    </main><!-- /.app-main -->
  </div><!-- /.app-wrapper -->

  <!-- Bootstrap 5 Bundle (includes Popper) -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
  <!-- Chart.js -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
  <!-- Custom App JS -->
  <script src="<?= $appUrl ?>/assets/js/main.js"></script>

  <!-- Toast container (populated by JS) -->
  <div id="toast-container" class="toast-container-custom"></div>

  <!-- Page-specific scripts -->
  <?php if (isset($extraScripts)) echo $extraScripts; ?>

  <script>
  // Mobile overlay style fix
  document.getElementById('sidebar-overlay').style.display = 'block';
  document.getElementById('sidebar-overlay').style.opacity = '0';
  document.getElementById('sidebar-overlay').style.pointerEvents = 'none';
  document.getElementById('sidebar-overlay').style.transition = 'opacity .3s';
  document.getElementById('sidebar-overlay').classList.toggle = (cls) => {
    const el = document.getElementById('sidebar-overlay');
    if (cls === 'active') {
      el.style.opacity = '1';
      el.style.pointerEvents = 'auto';
    } else {
      el.style.opacity = '0';
      el.style.pointerEvents = 'none';
    }
  };
  </script>

  <footer style="text-align:center;padding:16px 24px;color:var(--text-muted);font-size:11.5px;border-top:1px solid var(--border-light);margin-top:auto">
    <?= e(APP_NAME) ?> &copy; <?= date('Y') ?> — Kinoru Dispensary, Meru County &bull;
    Version <?= e(APP_VERSION) ?>
  </footer>

</body>
</html>
