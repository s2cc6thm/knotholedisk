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
<script src="<?php echo asset_url('js/footer.js', $assetPrefix ?? 'assets/'); ?>"></script>
<script src="<?php echo asset_url('js/cb-select.js', $assetPrefix ?? 'assets/'); ?>"></script>
