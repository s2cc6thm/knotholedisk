    </div>
  </main>
  <footer id="cb-footer">
    <div class="cb-footer-inner">
      <div>
        &copy; <?php echo date('Y'); ?> <a href="<?php echo isset($siteHome) ? $siteHome : './'; ?>"><?php echo htmlspecialchars((string)($conf['title'] ?? '')); ?></a>
      </div>
      <div class="cb-footer-right">
        <?php if(!empty($conf['tongji'])): ?><span><?php echo $conf['tongji']; ?></span><?php endif; ?>
      </div>
    </div>
  </footer>
</div>
<script src="https://s4.zstatic.net/ajax/libs/twitter-bootstrap/3.4.1/js/bootstrap.min.js"></script>
<script>
(function() {
  var header = document.getElementById('cb-header');
  var darkBtn = document.getElementById('cbDarkToggle');
  var openBtn = document.getElementById('cbDrawerOpen');
  var closeBtn = document.getElementById('cbDrawerClose');
  var drawer = document.getElementById('cbMobileDrawer');
  var backdrop = document.getElementById('cbDrawerBackdrop');

  function syncScroll() {
    if (!header) return;
    if (window.scrollY > 12) {
      header.classList.add('is-scrolled');
    } else {
      header.classList.remove('is-scrolled');
    }
  }
  syncScroll();
  window.addEventListener('scroll', syncScroll, { passive: true });

  function syncThemeLabel() {
    if (!darkBtn) return;
    var isDark = document.documentElement.classList.contains('cb-dark');
    var label = isDark ? '切换到浅色模式' : '切换到深色模式';
    darkBtn.setAttribute('aria-label', label);
    darkBtn.setAttribute('title', label);
  }
  syncThemeLabel();

  if (darkBtn) {
    darkBtn.addEventListener('click', function() {
      var isDark = document.documentElement.classList.toggle('cb-dark');
      try {
        localStorage.setItem('cb_dark_mode', isDark ? '1' : '0');
      } catch (e) {}
      syncThemeLabel();
    });
  }

  function closeDrawer() {
    if (drawer) drawer.classList.remove('is-open');
    if (backdrop) backdrop.classList.remove('is-open');
  }

  if (openBtn && drawer && backdrop) {
    openBtn.addEventListener('click', function() {
      drawer.classList.add('is-open');
      backdrop.classList.add('is-open');
    });
    backdrop.addEventListener('click', closeDrawer);
  }
  if (closeBtn) {
    closeBtn.addEventListener('click', closeDrawer);
  }
})();
</script>
<script src="<?php echo isset($assetPrefix) ? $assetPrefix : 'assets/'; ?>js/cb-select.js?v=1"></script>
