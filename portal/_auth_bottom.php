        <p class="nv-legal">&copy; <?php echo date('Y') ?> <?php echo htmlspecialchars((string)$_settings->info('name')) ?>. Powered by <a href="https://nuvistechnologies.com.fj/ERPX" target="_blank" rel="noopener" class="nv-link">Nuvis ERPX</a>.</p>
      </div>
    </main>
  </div>

  <script src="<?php echo base_url ?>plugins/jquery/jquery.min.js"></script>
  <script src="<?php echo base_url ?>plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
  <script src="<?php echo base_url ?>dist/js/adminlte.min.js"></script>
  <script src="<?php echo base_url ?>dist/js/nuvis-auth.js?v=<?php echo (int)@filemtime(base_app . 'dist/js/nuvis-auth.js') ?>"></script>
