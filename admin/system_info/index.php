<?php if($_settings->chk_flashdata('success')): ?>
<script>
	alert_toast("<?php echo $_settings->flashdata('success') ?>",'success')
</script>
<?php endif;?>

<style>
.settings-max-wrapper {
    max-width: 1280px;
    margin: 0 auto;
    padding: 15px 5px;
}

.settings-anchor-nav {
    position: sticky;
    top: 80px;
}

.settings-anchor-nav .nav-link {
    color: #475569;
    font-size: 0.92rem;
    font-weight: 600;
    padding: 10px 16px;
    border-radius: 8px;
    margin-bottom: 4px;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    gap: 10px;
}

.settings-anchor-nav .nav-link:hover {
    background-color: #f1f5f9;
    color: #1e293b;
}

.settings-anchor-nav .nav-link.active {
    background-color: #eff6ff;
    color: #2563eb;
    font-weight: 700;
}

.settings-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.04);
    margin-bottom: 24px;
    overflow: hidden;
}

.settings-card-header {
    padding: 18px 24px;
    border-bottom: 1px solid #f1f5f9;
    background-color: #ffffff;
}

.settings-card-title {
    font-size: 1.05rem;
    font-weight: 700;
    color: #0f172a;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 10px;
}

.settings-card-body {
    padding: 24px;
}

/* Logo & Banner Custom Styling */
.logo-preview-box {
    width: 90px;
    height: 90px;
    border-radius: 50%;
    border: 2px solid #e2e8f0;
    overflow: hidden;
    background-color: #f8fafc;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: inset 0 2px 4px rgba(0,0,0,0.02);
}

.logo-preview-box img {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.banner-preview-box {
    height: 120px;
    width: 100%;
    border-radius: 8px;
    border: 1px dashed #cbd5e1;
    overflow: hidden;
    position: relative;
    background-color: #0f172a;
}

.banner-preview-box img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.banner-hover-overlay {
    position: absolute;
    inset: 0;
    background: rgba(15, 23, 42, 0.6);
    color: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transition: opacity 0.2s ease;
    cursor: pointer;
    font-weight: 600;
    font-size: 0.88rem;
}

.banner-preview-box:hover .banner-hover-overlay {
    opacity: 1;
}

/* Form Styling */
.form-label-custom {
    font-size: 0.85rem;
    font-weight: 600;
    color: #334155;
    margin-bottom: 6px;
}

.form-control-modern {
    border-radius: 6px;
    border: 1px solid #cbd5e1;
    padding: 8px 12px;
    font-size: 0.9rem;
    transition: all 0.15s ease;
}

.form-control-modern:focus {
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
    outline: none;
}

/* Custom Switch Toggle */
.custom-switch-card {
    background-color: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 12px 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

/* Sticky Action Footer Bar */
.settings-action-bar {
    position: sticky;
    bottom: 0;
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(8px);
    border-top: 1px solid #e2e8f0;
    padding: 14px 24px;
    margin-top: 20px;
    box-shadow: 0 -4px 12px rgba(0,0,0,0.05);
    z-index: 100;
    border-radius: 0 0 12px 12px;
}
</style>

<div class="settings-max-wrapper">

    <!-- Top Nav Tabs -->
    <ul class="nav nav-pills mb-4 bg-white p-2 border rounded-lg shadow-sm" id="settingsTab" role="tablist">
      <li class="nav-item">
        <a class="nav-link active font-weight-bold px-4" href="<?php echo base_url ?>admin/?page=system_info"><i class="fas fa-sliders-h mr-2"></i> System Information & Email</a>
      </li>
      <li class="nav-item">
        <a class="nav-link text-secondary font-weight-bold px-4" href="<?php echo base_url ?>admin/?page=roles"><i class="fas fa-user-shield mr-2"></i> User Roles & Permissions</a>
      </li>
    </ul>

    <form action="" id="system-frm" enctype="multipart/form-data">
        <div id="msg" class="form-group"></div>

        <div class="row">
            <!-- Left Sticky Anchor Menu -->
            <div class="col-lg-3 col-md-4 mb-4">
                <div class="card border shadow-sm rounded-lg settings-anchor-nav p-2">
                    <div class="text-xs font-weight-bold text-uppercase text-muted px-3 py-2">System Sections</div>
                    <a href="#section-branding" class="nav-link active"><i class="fas fa-building text-primary"></i> Branding & Identification</a>
                    <a href="#section-portal" class="nav-link"><i class="fas fa-user-shield text-success"></i> Customer Portal Controls</a>
                    <a href="#section-smtp" class="nav-link"><i class="fas fa-envelope-open-text text-info"></i> Email & SMTP Settings</a>
                    <?php if(\App\Support\Features::vms()): ?><a href="#section-vms" class="nav-link"><i class="fas fa-microchip text-warning"></i> FRCS VMS Integration</a><?php endif; ?>
                    <a href="#section-redis" class="nav-link"><i class="fas fa-database text-danger"></i> Redis Cache Store</a>
                    <a href="#section-navigation" class="nav-link"><i class="fas fa-bars text-secondary"></i> Sidebar Navigation</a>
                </div>
            </div>

            <!-- Right Active Form Cards -->
            <div class="col-lg-9 col-md-8">

                <!-- CARD 1: GENERAL BRANDING -->
                <div class="settings-card" id="section-branding">
                    <div class="settings-card-header">
                        <h2 class="settings-card-title"><i class="fas fa-building text-primary"></i> General System Identification & Branding</h2>
                    </div>
                    <div class="settings-card-body">
                        <div class="row mb-4">
                            <div class="col-md-6 form-group">
                                <label for="name" class="form-label-custom">System Name</label>
                                <input type="text" class="form-control form-control-modern" name="name" id="name" value="<?php echo $_settings->info('name') ?>" placeholder="e.g. Nuvis ERP">
                            </div>
                            <div class="col-md-6 form-group">
                                <label for="short_name" class="form-label-custom">System Short Name / Branding</label>
                                <input type="text" class="form-control form-control-modern" name="short_name" id="short_name" value="<?php echo $_settings->info('short_name') ?>" placeholder="e.g. Nuvis ERPX">
                            </div>
                        </div>

                        <!-- Media Row -->
                        <div class="row pt-3 border-top">
                            <!-- Logo Box -->
                            <div class="col-lg-4 col-md-12 mb-3 mb-lg-0">
                                <label class="form-label-custom d-block">System Logo</label>
                                <div class="d-flex align-items-center gap-3">
                                    <div class="logo-preview-box mr-3">
                                        <img src="<?php echo validate_image($_settings->info('logo')) ?>" alt="Logo" id="cimg">
                                    </div>
                                    <div>
                                        <label for="imgInput" class="btn btn-sm btn-outline-primary mb-1 cursor-pointer">
                                            <i class="fas fa-upload mr-1"></i> Change Logo
                                        </label>
                                        <input type="file" id="imgInput" name="img" class="d-none" onchange="displayImg(this)">
                                        <div class="text-muted text-xs">Square 1:1 PNG or SVG</div>
                                    </div>
                                </div>
                            </div>

                            <!-- Banner Box -->
                            <div class="col-lg-8 col-md-12">
                                <label class="form-label-custom d-block">Cover Banner</label>
                                <div class="banner-preview-box" onclick="$('#coverInput').click()">
                                    <img src="<?php echo validate_image($_settings->info('cover')) ?>" alt="Cover Banner" id="cimg2">
                                    <div class="banner-hover-overlay">
                                        <i class="fas fa-camera mr-2"></i> Change Banner Image
                                    </div>
                                </div>
                                <input type="file" id="coverInput" name="cover" class="d-none" onchange="displayImg2(this)">
                                <span class="text-muted text-xs mt-1 d-block">Recommended ratio 4:1 (e.g., 1200x300px)</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- CARD: CUSTOMER PORTAL CONTROLS & DASHBOARD CUSTOMIZATION -->
                <div class="settings-card" id="section-portal">
                    <div class="settings-card-header">
                        <h2 class="settings-card-title"><i class="fas fa-user-shield text-success"></i> Customer Portal Controls & Customization</h2>
                    </div>
                    <div class="settings-card-body">
                        <label class="form-label-custom d-block mb-3">Customer View Permissions (Read-Only Enforcement)</label>
                        <div class="row mb-4">
                            <div class="col-md-6 mb-3">
                                <div class="custom-switch-card">
                                    <span class="font-weight-medium text-dark"><i class="fas fa-file-invoice text-primary mr-2"></i> Allow View Invoices</span>
                                    <div class="custom-control custom-switch">
                                        <input type="checkbox" class="custom-control-input" id="switch_portal_invoices" name="portal_show_invoices_check" value="1" <?php echo $_settings->info('portal_show_invoices') !== '0' ? 'checked' : '' ?> onchange="$('#portal_show_invoices').val(this.checked ? '1' : '0')">
                                        <input type="hidden" name="portal_show_invoices" id="portal_show_invoices" value="<?php echo $_settings->info('portal_show_invoices') !== '0' ? '1' : '0' ?>">
                                        <label class="custom-control-label" for="switch_portal_invoices"></label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="custom-switch-card">
                                    <span class="font-weight-medium text-dark"><i class="fas fa-receipt text-success mr-2"></i> Allow View Payments & Receipts</span>
                                    <div class="custom-control custom-switch">
                                        <input type="checkbox" class="custom-control-input" id="switch_portal_payments" name="portal_show_payments_check" value="1" <?php echo $_settings->info('portal_show_payments') !== '0' ? 'checked' : '' ?> onchange="$('#portal_show_payments').val(this.checked ? '1' : '0')">
                                        <input type="hidden" name="portal_show_payments" id="portal_show_payments" value="<?php echo $_settings->info('portal_show_payments') !== '0' ? '1' : '0' ?>">
                                        <label class="custom-control-label" for="switch_portal_payments"></label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="custom-switch-card">
                                    <span class="font-weight-medium text-dark"><i class="fas fa-shopping-bag text-info mr-2"></i> Allow View Sales Orders / Quotes</span>
                                    <div class="custom-control custom-switch">
                                        <input type="checkbox" class="custom-control-input" id="switch_portal_orders" name="portal_show_orders_check" value="1" <?php echo $_settings->info('portal_show_orders') !== '0' ? 'checked' : '' ?> onchange="$('#portal_show_orders').val(this.checked ? '1' : '0')">
                                        <input type="hidden" name="portal_show_orders" id="portal_show_orders" value="<?php echo $_settings->info('portal_show_orders') !== '0' ? '1' : '0' ?>">
                                        <label class="custom-control-label" for="switch_portal_orders"></label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="custom-switch-card">
                                    <span class="font-weight-medium text-dark"><i class="fas fa-tachometer-alt text-warning mr-2"></i> Show Dashboard KPI Summary Cards</span>
                                    <div class="custom-control custom-switch">
                                        <input type="checkbox" class="custom-control-input" id="switch_portal_kpi" name="portal_show_kpi_cards_check" value="1" <?php echo $_settings->info('portal_show_kpi_cards') !== '0' ? 'checked' : '' ?> onchange="$('#portal_show_kpi_cards').val(this.checked ? '1' : '0')">
                                        <input type="hidden" name="portal_show_kpi_cards" id="portal_show_kpi_cards" value="<?php echo $_settings->info('portal_show_kpi_cards') !== '0' ? '1' : '0' ?>">
                                        <label class="custom-control-label" for="switch_portal_kpi"></label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row pt-3 border-top">
                            <div class="col-md-6 form-group">
                                <label for="portal_welcome_msg" class="form-label-custom">Custom Welcome Message</label>
                                <input type="text" class="form-control form-control-modern" name="portal_welcome_msg" id="portal_welcome_msg" value="<?php echo htmlspecialchars($_settings->info('portal_welcome_msg') ?: 'Welcome to your customer portal. View your account statement and invoices below.') ?>" placeholder="Custom greeting message">
                            </div>
                            <div class="col-md-6 form-group">
                                <label for="portal_primary_color" class="form-label-custom">Portal Header Theme Color</label>
                                <input type="color" class="form-control form-control-modern" style="height: 38px;" name="portal_primary_color" id="portal_primary_color" value="<?php echo htmlspecialchars($_settings->info('portal_primary_color') ?: '#0284c7') ?>">
                            </div>
                            <div class="col-md-6 form-group">
                                <label for="portal_allpest_url" class="form-label-custom">All Pest address (shows "Request a fumigation" in the portal)</label>
                                <input type="url" class="form-control form-control-modern" name="portal_allpest_url" id="portal_allpest_url" value="<?php echo htmlspecialchars((string)$_settings->info('portal_allpest_url')) ?>" placeholder="https://example.com/allpestltd">
                            </div>
                            <div class="col-md-6 form-group">
                                <label for="portal_allpest_secret" class="form-label-custom">Shared secret with All Pest</label>
                                <input type="password" class="form-control form-control-modern" name="portal_allpest_secret" id="portal_allpest_secret" autocomplete="new-password" value="<?php echo htmlspecialchars((string)$_settings->info('portal_allpest_secret')) ?>" placeholder="Same value as in All Pest settings">
                            </div>
                            <div class="col-md-12 form-group mb-0">
                                <label for="portal_announcement" class="form-label-custom">Portal Notice / Announcement Banner</label>
                                <textarea name="portal_announcement" id="portal_announcement" rows="2" class="form-control form-control-modern" placeholder="Optional notice or message displayed at the top of the portal dashboard"><?php echo htmlspecialchars($_settings->info('portal_announcement')) ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- CARD 4: REDIS CACHE & IN-MEMORY STORE -->
                <div class="settings-card" id="section-redis">
                    <div class="settings-card-header d-flex justify-content-between align-items-center">
                        <h2 class="settings-card-title"><i class="fas fa-database text-danger"></i> Redis Cache & In-Memory Store</h2>
                        <div class="d-flex align-items-center">
                            <button type="button" class="btn btn-xs btn-outline-danger font-weight-bold mr-2" id="btn_flush_redis">
                                <i class="fas fa-trash-alt mr-1"></i> Flush Cache
                            </button>
                            <button type="button" class="btn btn-xs btn-outline-primary font-weight-bold" id="btn_test_redis">
                                <i class="fas fa-plug mr-1"></i> Test Connection
                            </button>
                        </div>
                    </div>
                    <div class="settings-card-body">
                        <div class="row mb-3">
                            <div class="col-md-3 form-group">
                                <label for="redis_enabled" class="form-label-custom">Redis Module Status</label>
                                <select name="redis_enabled" id="redis_enabled" class="form-control form-control-modern">
                                    <option value="1" <?php echo $_settings->info('redis_enabled') == '1' ? 'selected' : '' ?>>Enabled</option>
                                    <option value="0" <?php echo $_settings->info('redis_enabled') == '0' || !$_settings->info('redis_enabled') ? 'selected' : '' ?>>Disabled</option>
                                </select>
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="redis_host" class="form-label-custom">Redis Host</label>
                                <input type="text" name="redis_host" id="redis_host" class="form-control form-control-modern" value="<?php echo htmlspecialchars($_settings->info('redis_host') ?: '127.0.0.1') ?>" placeholder="127.0.0.1">
                            </div>
                            <div class="col-md-2 form-group">
                                <label for="redis_port" class="form-label-custom">Port</label>
                                <input type="number" name="redis_port" id="redis_port" class="form-control form-control-modern" value="<?php echo htmlspecialchars($_settings->info('redis_port') ?: '6379') ?>" placeholder="6379">
                            </div>
                            <div class="col-md-3 form-group">
                                <label for="redis_db" class="form-label-custom">Database Index</label>
                                <input type="number" name="redis_db" id="redis_db" class="form-control form-control-modern" value="<?php echo htmlspecialchars($_settings->info('redis_db') ?: '0') ?>" placeholder="0">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 form-group">
                                <label for="redis_password" class="form-label-custom">Auth Password / Token</label>
                                <input type="password" name="redis_password" id="redis_password" class="form-control form-control-modern" value="<?php echo htmlspecialchars($_settings->info('redis_password')) ?>" placeholder="Optional Auth Token">
                            </div>
                            <div class="col-md-6 form-group">
                                <label for="redis_ttl" class="form-label-custom">Cache TTL Lifetime (Seconds)</label>
                                <input type="number" name="redis_ttl" id="redis_ttl" class="form-control form-control-modern" value="<?php echo htmlspecialchars($_settings->info('redis_ttl') ?: '3600') ?>" placeholder="3600">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- CARD 2: EMAIL & SMTP -->
                <div class="settings-card" id="section-smtp">
                    <div class="settings-card-header d-flex justify-content-between align-items-center">
                        <h2 class="settings-card-title"><i class="fas fa-envelope-open-text text-info"></i> Email & SMTP Relay Settings</h2>
                        <button type="button" class="btn btn-xs btn-outline-info font-weight-bold" id="btn_send_test_email">
                            <i class="fas fa-paper-plane mr-1"></i> Send Test Email
                        </button>
                    </div>
                    <div class="settings-card-body">
                        <div class="row mb-3">
                            <div class="col-md-6 form-group">
                                <label for="smtp_host" class="form-label-custom">SMTP Host</label>
                                <input type="text" class="form-control form-control-modern" name="smtp_host" id="smtp_host" value="<?php echo $_settings->info('smtp_host') ? $_settings->info('smtp_host') : 'smtp.gmail.com' ?>">
                            </div>
                            <div class="col-md-3 form-group">
                                <label for="smtp_port" class="form-label-custom">SMTP Port</label>
                                <input type="text" class="form-control form-control-modern" name="smtp_port" id="smtp_port" value="<?php echo $_settings->info('smtp_port') ? $_settings->info('smtp_port') : '587' ?>">
                            </div>
                            <div class="col-md-3 form-group">
                                <label for="smtp_encryption" class="form-label-custom">Encryption</label>
                                <select name="smtp_encryption" id="smtp_encryption" class="form-control form-control-modern">
                                    <option value="tls" <?php echo $_settings->info('smtp_encryption') == 'tls' ? 'selected' : '' ?>>TLS</option>
                                    <option value="ssl" <?php echo $_settings->info('smtp_encryption') == 'ssl' ? 'selected' : '' ?>>SSL</option>
                                    <option value="none" <?php echo $_settings->info('smtp_encryption') == 'none' ? 'selected' : '' ?>>None</option>
                                </select>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 form-group">
                                <label for="smtp_user" class="form-label-custom">SMTP Username / Email</label>
                                <input type="email" class="form-control form-control-modern" name="smtp_user" id="smtp_user" value="<?php echo $_settings->info('smtp_user') ?>" placeholder="e.g. no-reply@nuvis.com">
                            </div>
                            <div class="col-md-6 form-group">
                                <label for="smtp_pass" class="form-label-custom">SMTP Password</label>
                                <div class="input-group">
                                    <input type="password" class="form-control form-control-modern" name="smtp_pass" id="smtp_pass" value="<?php echo $_settings->info('smtp_pass') ?>">
                                    <div class="input-group-append">
                                        <button class="btn btn-outline-secondary btn-sm" type="button" id="toggleSmtpPass"><i class="fas fa-eye"></i></button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if(\App\Support\Features::vms()): ?>
                <!-- CARD 3: FRCS VMS INTEGRATION -->
                <div class="settings-card" id="section-vms">
                    <div class="settings-card-header">
                        <h2 class="settings-card-title"><i class="fas fa-microchip text-warning"></i> FRCS VMS (VAT Monitoring System) Integration</h2>
                    </div>
                    <div class="settings-card-body">
                        <div class="row mb-3">
                            <div class="col-md-7 form-group">
                                <label for="vms_url" class="form-label-custom">SDC Server / VMS API Endpoint URL</label>
                                <input type="text" class="form-control form-control-modern" name="vms_url" id="vms_url" value="<?php echo $_settings->info('vms_url') ? $_settings->info('vms_url') : 'http://localhost:8088/api/v1/sdc' ?>" placeholder="e.g. http://sdc.frcs.org.fj/api/v1">
                            </div>
                            <div class="col-md-5 form-group">
                                <label for="vms_status" class="form-label-custom">VMS Integration Mode</label>
                                <select name="vms_status" id="vms_status" class="form-control form-control-modern">
                                    <option value="1" <?php echo $_settings->info('vms_status') == '1' ? 'selected' : '' ?>>Enabled (Production / SDC Live)</option>
                                    <option value="2" <?php echo $_settings->info('vms_status') == '2' ? 'selected' : '' ?>>Sandbox / Test Environment</option>
                                    <option value="0" <?php echo $_settings->info('vms_status') == '0' || !$_settings->info('vms_status') ? 'selected' : '' ?>>Disabled</option>
                                </select>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 form-group mb-0">
                                <label for="vms_tin" class="form-label-custom">Taxpayer TIN Number</label>
                                <input type="text" class="form-control form-control-modern" name="vms_tin" id="vms_tin" value="<?php echo $_settings->info('vms_tin') ?>" placeholder="e.g. 50-00000-0-0">
                                <small class="text-muted">Assigned Revenue & Customs Service TIN</small>
                            </div>
                        </div>
                    </div>
                </div>

                <?php endif; /* FRCS VMS: not in this release */ ?>

                <!-- CARD 4: NAVIGATION CUSTOMIZATION -->
                <div class="settings-card" id="section-navigation">
                    <div class="settings-card-header">
                        <h2 class="settings-card-title"><i class="fas fa-bars text-secondary"></i> Sidebar Navigation Customization</h2>
                    </div>
                    <div class="settings-card-body">
                        <div class="row mb-4">
                            <div class="col-md-4 form-group">
                                <label for="sidenav_theme" class="form-label-custom">Sidebar Theme</label>
                                <select name="sidenav_theme" id="sidenav_theme" class="form-control form-control-modern">
                                    <option value="sidebar-dark-navy" <?php echo $_settings->info('sidenav_theme') == 'sidebar-dark-navy' ? 'selected' : '' ?>>Navy Dark (Default)</option>
                                    <option value="sidebar-dark-primary" <?php echo $_settings->info('sidenav_theme') == 'sidebar-dark-primary' ? 'selected' : '' ?>>Primary Dark</option>
                                    <option value="sidebar-dark-dark" <?php echo $_settings->info('sidenav_theme') == 'sidebar-dark-dark' ? 'selected' : '' ?>>Charcoal Dark</option>
                                    <option value="sidebar-light-primary" <?php echo $_settings->info('sidenav_theme') == 'sidebar-light-primary' ? 'selected' : '' ?>>Clean Light</option>
                                </select>
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="sidenav_mode" class="form-label-custom">Navigation Style</label>
                                <select name="sidenav_mode" id="sidenav_mode" class="form-control form-control-modern">
                                    <option value="accordion" <?php echo $_settings->info('sidenav_mode') == 'accordion' || !$_settings->info('sidenav_mode') ? 'selected' : '' ?>>Accordion Collapsible Groups</option>
                                    <option value="expanded" <?php echo $_settings->info('sidenav_mode') == 'expanded' ? 'selected' : '' ?>>Always Expanded Groups</option>
                                </select>
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="sidenav_compact" class="form-label-custom">Compact Density</label>
                                <select name="sidenav_compact" id="sidenav_compact" class="form-control form-control-modern">
                                    <option value="1" <?php echo $_settings->info('sidenav_compact') == '1' || !$_settings->info('sidenav_compact') ? 'selected' : '' ?>>Compact (Modern)</option>
                                    <option value="0" <?php echo $_settings->info('sidenav_compact') == '0' ? 'selected' : '' ?>>Normal Spacing</option>
                                </select>
                            </div>
                        </div>

                        <label class="form-label-custom d-block mb-3">Module Group Visibility</label>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <div class="custom-switch-card">
                                    <span class="font-weight-medium text-dark"><i class="fas fa-shopping-cart text-primary mr-2"></i> Commercial Group</span>
                                    <div class="custom-control custom-switch">
                                        <input type="checkbox" class="custom-control-input" id="switch_commercial" name="sidenav_show_commercial_check" value="1" <?php echo $_settings->info('sidenav_show_commercial') !== '0' ? 'checked' : '' ?> onchange="$('#sidenav_show_commercial').val(this.checked ? '1' : '0')">
                                        <input type="hidden" name="sidenav_show_commercial" id="sidenav_show_commercial" value="<?php echo $_settings->info('sidenav_show_commercial') !== '0' ? '1' : '0' ?>">
                                        <label class="custom-control-label" for="switch_commercial"></label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="custom-switch-card">
                                    <span class="font-weight-medium text-dark"><i class="fas fa-users text-info mr-2"></i> Payroll & HR Group</span>
                                    <div class="custom-control custom-switch">
                                        <input type="checkbox" class="custom-control-input" id="switch_payroll" name="sidenav_show_payroll_check" value="1" <?php echo $_settings->info('sidenav_show_payroll') !== '0' ? 'checked' : '' ?> onchange="$('#sidenav_show_payroll').val(this.checked ? '1' : '0')">
                                        <input type="hidden" name="sidenav_show_payroll" id="sidenav_show_payroll" value="<?php echo $_settings->info('sidenav_show_payroll') !== '0' ? '1' : '0' ?>">
                                        <label class="custom-control-label" for="switch_payroll"></label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="custom-switch-card">
                                    <span class="font-weight-medium text-dark"><i class="fas fa-chart-bar text-success mr-2"></i> Financial Group</span>
                                    <div class="custom-control custom-switch">
                                        <input type="checkbox" class="custom-control-input" id="switch_financial" name="sidenav_show_financial_check" value="1" <?php echo $_settings->info('sidenav_show_financial') !== '0' ? 'checked' : '' ?> onchange="$('#sidenav_show_financial').val(this.checked ? '1' : '0')">
                                        <input type="hidden" name="sidenav_show_financial" id="sidenav_show_financial" value="<?php echo $_settings->info('sidenav_show_financial') !== '0' ? '1' : '0' ?>">
                                        <label class="custom-control-label" for="switch_financial"></label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="custom-switch-card">
                                    <span class="font-weight-medium text-dark"><i class="fas fa-cogs text-warning mr-2"></i> Maintenance Group</span>
                                    <div class="custom-control custom-switch">
                                        <input type="checkbox" class="custom-control-input" id="switch_maintenance" name="sidenav_show_maintenance_check" value="1" <?php echo $_settings->info('sidenav_show_maintenance') !== '0' ? 'checked' : '' ?> onchange="$('#sidenav_show_maintenance').val(this.checked ? '1' : '0')">
                                        <input type="hidden" name="sidenav_show_maintenance" id="sidenav_show_maintenance" value="<?php echo $_settings->info('sidenav_show_maintenance') !== '0' ? '1' : '0' ?>">
                                        <label class="custom-control-label" for="switch_maintenance"></label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- STICKY ACTION FOOTER BAR -->
                <div class="settings-action-bar d-flex justify-content-between align-items-center">
                    <button type="button" class="btn btn-sm btn-outline-secondary px-4 font-weight-bold" onclick="window.location.reload()">
                        <i class="fas fa-undo mr-1"></i> Discard Changes
                    </button>
                    <button type="submit" class="btn btn-sm btn-primary bg-gradient-primary px-4 font-weight-bold shadow-sm">
                        <i class="fas fa-save mr-1"></i> Save Changes
                    </button>
                </div>

            </div>
        </div>
    </form>
</div>

<script>
	function displayImg(input) {
	    if (input.files && input.files[0]) {
	        var reader = new FileReader();
	        reader.onload = function (e) {
	        	$('#cimg').attr('src', e.target.result);
	        }
	        reader.readAsDataURL(input.files[0]);
	    }
	}
	function displayImg2(input) {
	    if (input.files && input.files[0]) {
	        var reader = new FileReader();
	        reader.onload = function (e) {
	        	$('#cimg2').attr('src', e.target.result);
	        }
	        reader.readAsDataURL(input.files[0]);
	    }
	}
	$(document).ready(function(){
		// Toggle password visibility
		$('#toggleSmtpPass').click(function(){
			var passInput = $('#smtp_pass');
			var icon = $(this).find('i');
			if(passInput.attr('type') === 'password') {
				passInput.attr('type', 'text');
				icon.removeClass('fa-eye').addClass('fa-eye-slash');
			} else {
				passInput.attr('type', 'password');
				icon.removeClass('fa-eye-slash').addClass('fa-eye');
			}
		});

		// Test Redis Connection
		$('#btn_test_redis').click(function(){
			start_loader();
			$.ajax({
				url: _base_url_ + "classes/SystemSettings.php?f=test_redis_connection",
				method: "POST",
				data: {
					host: $('#redis_host').val(),
					port: $('#redis_port').val(),
					password: $('#redis_password').val(),
					db: $('#redis_db').val()
				},
				dataType: "json",
				error: err => {
					console.log(err);
					alert_toast("An error occurred testing Redis.", 'error');
					end_loader();
				},
				success: function(resp){
					end_loader();
					if(resp.status == 'success'){
						alert_toast(resp.msg, 'success');
					} else {
						alert_toast(resp.msg || "Failed to connect to Redis.", 'error');
					}
				}
			});
		});

		// Flush Redis Cache
		$('#btn_flush_redis').click(function(){
			if(confirm("Are you sure you want to flush all Redis cache keys?")){
				start_loader();
				$.ajax({
					url: _base_url_ + "classes/SystemSettings.php?f=flush_redis_cache",
					method: "POST",
					dataType: "json",
					error: err => {
						console.log(err);
						alert_toast("An error occurred flushing Redis cache.", 'error');
						end_loader();
					},
					success: function(resp){
						end_loader();
						if(resp.status == 'success'){
							alert_toast(resp.msg, 'success');
						} else {
							alert_toast(resp.msg || "Failed to flush Redis cache.", 'error');
						}
					}
				});
			}
		});

		// Send test email
		$('#btn_send_test_email').click(function(){
			var test_email = prompt("Enter email address to receive test email:", "<?php echo $_settings->info('smtp_user') ?>");
			if(test_email){
				start_loader();
				$.ajax({
					url: _base_url_ + "classes/SystemSettings.php?f=send_test_email",
					method: "POST",
					data: { test_email: test_email },
					dataType: "json",
					error: err => {
						console.log(err);
						alert_toast("An error occurred.", 'error');
						end_loader();
					},
					success: function(resp){
						end_loader();
						if(resp.status == 'success'){
							alert_toast(resp.msg, 'success');
						} else {
							alert_toast(resp.msg || "Failed to send test email.", 'error');
						}
					}
				});
			}
		});

        // Form submission
        $('#system-frm').submit(function(e){
            e.preventDefault();
            start_loader();
            $.ajax({
                url:_base_url_+'classes/SystemSettings.php?f=update_settings',
                data: new FormData($(this)[0]),
                cache: false,
                contentType: false,
                processData: false,
                method: 'POST',
                type: 'POST',
                success:function(resp){
                    if(resp == 1){
                        alert_toast("Settings successfully saved.",'success')
                        setTimeout(function(){
                            location.reload()
                        },1500)
                    }else{
                        $('#msg').html('<div class="alert alert-danger">Error saving settings.</div>')
                        end_loader();
                    }
                }
            })
        });
	});
</script>
