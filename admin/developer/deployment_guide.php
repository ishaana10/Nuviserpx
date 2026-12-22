<?php
// Deployment guide: docs/DEPLOYMENT.md shown under the Developer tab (the whole developer/ segment is super administrator only).
// Read-only: the file is rendered on the server, so it works even where the web server hides the docs/ folder.
$file = dirname(__DIR__, 2) . '/docs/DEPLOYMENT.md';
?>
<div class="card card-outline card-primary shadow-sm rounded-0">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h3 class="card-title font-weight-bold"><i class="fas fa-rocket text-primary mr-2"></i> Deployment Guide</h3>
        <div class="card-tools">
            <button type="button" class="btn btn-sm btn-outline-secondary btn-flat" onclick="window.print()"><i class="fas fa-print mr-1"></i> Print</button>
        </div>
    </div>
    <div class="card-body deployment-guide" style="max-width: 960px;">
        <?php if (is_file($file)): ?>
            <p class="text-muted text-sm">Server setup, backups, safe releases and monitoring. This is the copy of <code>docs/DEPLOYMENT.md</code> that came with this version.</p>
            <?= \App\Support\MarkdownLite::render((string)file_get_contents($file)) ?>
        <?php else: ?>
            <p class="text-muted">The deployment guide file (<code>docs/DEPLOYMENT.md</code>) is not on this server. Pull the latest version from Git Update, or read it in the repository.</p>
        <?php endif; ?>
    </div>
</div>
<style>
.deployment-guide h1 { font-size: 1.6rem; margin-top: .5rem; }
.deployment-guide h2 { font-size: 1.25rem; margin-top: 1.6rem; padding-top: .8rem; border-top: 1px solid rgba(0,0,0,.08); }
.deployment-guide pre { overflow-x: auto; font-size: .85rem; }
.deployment-guide li { margin-bottom: .2rem; }
@media print { .card-tools { display: none; } }
</style>
