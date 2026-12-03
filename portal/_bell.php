<?php
/**
 * The notification bell for a portal header (customer or employee): button, dropdown panel, and the script that feeds it from
 * portal/notifications_api.php. Usage: portal_bell('customer') or portal_bell('employee').
 * The panel is plain HTML/CSS (no framework needed) so it looks the same in both portals.
 */
function portal_bell(string $portal): void
{
    $portal = $portal === 'employee' ? 'employee' : 'customer';
    $cfg = ['api' => base_url . 'portal/notifications_api.php?portal=' . $portal, 'linkBase' => base_url . 'portal/'];
    ?>
<style>
  .nvb { position: relative; display: inline-block; }
  .nvb-btn { position: relative; background: transparent; border: 0; color: inherit; font-size: 1.15rem; line-height: 1; padding: 8px 10px; border-radius: 8px; cursor: pointer; }
  .nvb-btn:hover { background: rgba(255,255,255,.14); }
  .nvb-btn:focus-visible { outline: 2px solid #e6c36d; outline-offset: 2px; }
  .nvb-count { position: absolute; top: 1px; right: 1px; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 9px; background: #d9b25a; color: #06142e; font-size: .7rem; font-weight: 700; line-height: 18px; text-align: center; }
  .nvb-panel { position: absolute; right: 0; top: calc(100% + 8px); width: 340px; max-width: calc(100vw - 24px); max-height: 70vh; overflow: auto; background: #fff; color: #1f2a44; border-radius: 12px; box-shadow: 0 18px 40px rgba(6,20,46,.28); border: 1px solid #e3e8f2; z-index: 1050; text-align: left; }
  .nvb-panel[hidden] { display: none; }
  .nvb-head { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-bottom: 1px solid #e3e8f2; font-weight: 600; }
  .nvb-head a { font-size: .8rem; font-weight: 500; color: #2563eb; }
  .nvb-panel .dropdown-item { white-space: normal; padding: 10px 16px; border-bottom: 1px solid #f0f3f9; color: #1f2a44; display: block; }
  .nvb-panel .dropdown-item:hover { background: #f3f6fc; }
  @media (max-width: 575px) { .nvb { position: static; } .nvb-panel { left: 12px; right: 12px; width: auto; } }
</style>
<div class="nvb" id="nvb">
  <button type="button" class="nvb-btn" id="nvb-btn" aria-label="Notifications" aria-haspopup="true" aria-expanded="false" aria-controls="nvb-panel">
    <i class="far fa-bell" aria-hidden="true"></i><span class="nvb-count" id="nv-bell-count" style="display:none">0</span>
  </button>
  <div class="nvb-panel" id="nvb-panel" hidden>
    <div class="nvb-head"><span>Notifications</span><a href="#" id="nv-bell-readall">Mark all read</a></div>
    <div id="nv-bell-list"><div class="dropdown-item text-muted text-center">Loading&hellip;</div></div>
  </div>
</div>
<script>
  window.NV_NOTIFY = <?php echo json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  (function () {
    var btn = document.getElementById('nvb-btn'), panel = document.getElementById('nvb-panel');
    function setOpen(open) { panel.hidden = !open; btn.setAttribute('aria-expanded', open ? 'true' : 'false'); }
    btn.addEventListener('click', function (e) { e.stopPropagation(); setOpen(panel.hidden); });
    panel.addEventListener('click', function (e) { e.stopPropagation(); });
    document.addEventListener('click', function () { setOpen(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) { setOpen(false); btn.focus(); } });
  })();
</script>
<script src="<?php echo base_url ?>dist/js/nuvis-notifications.js?v=<?php echo (int)@filemtime(base_app . 'dist/js/nuvis-notifications.js') ?>"></script>
<?php
}
