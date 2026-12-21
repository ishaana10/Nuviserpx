<?php
  require_once(__DIR__ . '/../../classes/AppVersion.php');
  require_once('sess_auth.php');
  $assetVer = class_exists('AppVersion') ? urlencode(AppVersion::get('commit')) : '1.0';
?>
<head>
  <style>
    :root{
      --base_url:<?php echo base_url ?>;
    }
  </style>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
  	<title><?php echo $_settings->info('title') != false ? $_settings->info('title').' | ' : '' ?><?php echo $_settings->info('name') ?></title>
    <link rel="icon" href="<?php echo validate_image($_settings->info('logo')) ?>" />
    <!-- Google Font: Source Sans Pro -->
    <!-- <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700&amp;display=fallback"> -->
    <!-- Font Awesome -->
    <link rel="stylesheet" href="<?php echo base_url ?>plugins/fontawesome-free/css/all.min.css">
    <!-- Ionicons -->
    <!-- <link rel="stylesheet" href="https://code.ionicframework.com/ionicons/2.0.1/css/ionicons.min.css"> -->
    <!-- Tempusdominus Bootstrap 4 -->
    <link rel="stylesheet" href="<?php echo base_url ?>plugins/tempusdominus-bootstrap-4/css/tempusdominus-bootstrap-4.min.css">
      <!-- DataTables -->
  <link rel="stylesheet" href="<?php echo base_url ?>plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
  <link rel="stylesheet" href="<?php echo base_url ?>plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
  <link rel="stylesheet" href="<?php echo base_url ?>plugins/datatables-buttons/css/buttons.bootstrap4.min.css">
   <!-- Select2 -->
  <link rel="stylesheet" href="<?php echo base_url ?>plugins/select2/css/select2.min.css">
  <link rel="stylesheet" href="<?php echo base_url ?>plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css">
    <!-- iCheck -->
    <link rel="stylesheet" href="<?php echo base_url ?>plugins/icheck-bootstrap/icheck-bootstrap.min.css">
    <!-- JQVMap -->
    <link rel="stylesheet" href="<?php echo base_url ?>plugins/jqvmap/jqvmap.min.css">
    <!-- fullCalendar -->
    <link rel="stylesheet" href="<?php echo base_url ?>plugins/fullcalendar/main.css">
    <!-- Theme style -->
    <link rel="stylesheet" href="<?php echo base_url ?>dist/css/adminlte.css?v=<?php echo $assetVer ?>">
    <link rel="stylesheet" href="<?php echo base_url ?>dist/css/custom.css?v=<?php echo $assetVer ?>">
    <link rel="stylesheet" href="<?php echo base_url ?>dist/css/nuvis-ui.css?v=<?php echo $assetVer ?>">
    <?php if(isset($__ui)): ?>
    <!-- Personal theme: accent colour, side menu style, dark mode (must load after the other Nuvis CSS) -->
    <style id="nv-accent-vars"><?php echo \App\Services\UiPrefsService::cssVars($__ui) ?></style>
    <link rel="stylesheet" href="<?php echo base_url ?>dist/css/nuvis-theme.css?v=<?php echo $assetVer ?>">
    <!-- Enterprise finish: type, ledger-style tables, cards, forms and the top bar (last, so it refines everything above) -->
    <link rel="stylesheet" href="<?php echo base_url ?>dist/css/nuvis-enterprise.css?v=<?php echo $assetVer ?>">
    <script>
      window.NUVIS_UID = <?php echo (int)($_SESSION['userdata']['id'] ?? 0) ?>;
      window.NUVIS_PING = <?php echo json_encode(base_url . 'admin/session_ping.php') ?>;
      window.NUVIS_LOGIN = <?php echo json_encode(base_url . 'admin/login.php') ?>;
      window.NUVIS_UI = <?php echo json_encode($__ui, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
      // Settle "auto" before first paint so there is no flash of the wrong colour scheme.
      (function(){ var r = document.documentElement;
        if (window.NUVIS_UI.mode === 'auto') { r.setAttribute('data-nv-eff', window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'); }
      })();
    </script>
    <?php endif; ?>
    <!-- overlayScrollbars -->
    <link rel="stylesheet" href="<?php echo base_url ?>plugins/overlayScrollbars/css/OverlayScrollbars.min.css">
    <!-- Daterange picker -->
    <link rel="stylesheet" href="<?php echo base_url ?>plugins/daterangepicker/daterangepicker.css">
    <!-- summernote -->
    <link rel="stylesheet" href="<?php echo base_url ?>plugins/summernote/summernote-bs4.min.css">
     <!-- SweetAlert2 -->
  <link rel="stylesheet" href="<?php echo base_url ?>plugins/sweetalert2-theme-bootstrap-4/bootstrap-4.min.css">
    <style type="text/css">/* Chart.js */
      @keyframes chartjs-render-animation{from{opacity:.99}to{opacity:1}}.chartjs-render-monitor{animation:chartjs-render-animation 1ms}.chartjs-size-monitor,.chartjs-size-monitor-expand,.chartjs-size-monitor-shrink{position:absolute;direction:ltr;left:0;top:0;right:0;bottom:0;overflow:hidden;pointer-events:none;visibility:hidden;z-index:-1}.chartjs-size-monitor-expand>div{position:absolute;width:1000000px;height:1000000px;left:0;top:0}.chartjs-size-monitor-shrink>div{position:absolute;width:200%;height:200%;left:0;top:0}
    </style>

     <!-- jQuery -->
    <script src="<?php echo base_url ?>plugins/jquery/jquery.min.js"></script>
    <!-- jQuery UI 1.11.4 -->
    <script src="<?php echo base_url ?>plugins/jquery-ui/jquery-ui.min.js"></script>
    <!-- SweetAlert2 -->
    <script src="<?php echo base_url ?>plugins/sweetalert2/sweetalert2.min.js"></script>
    <!-- Toastr -->
    <script src="<?php echo base_url ?>plugins/toastr/toastr.min.js"></script>
    <!-- ApexCharts -->
    <script src="https://cdn.jsdelivr.net/npm/apexcharts@3.54.1/dist/apexcharts.min.js"></script>
    <meta name="csrf-token" content="<?php echo $_settings->csrf_token() ?>">
    <script>
        var _base_url_ = '<?php echo base_url ?>';
        window.NUVIS_VERSION = '<?php echo addslashes(class_exists("AppVersion") ? AppVersion::get("full") : "1.0") ?>';
        $(document).ready(function(){
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });
        });
    </script>
    <script src="<?php echo base_url ?>dist/js/script.js?v=<?php echo $assetVer ?>"></script>

  </head>