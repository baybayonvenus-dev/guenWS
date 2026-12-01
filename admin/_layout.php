<?php
declare(strict_types=1);

// Admin page shell, ported from the AICS admin layout (same markup and class names).
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservations.php';
require_once __DIR__ . '/../includes/content.php';
require_once __DIR__ . '/../includes/notification_ui.php';

function admin_page_start(string $title, string $active, array $admin): void
{
    $stats = dashboard_stats(date('Y-m-d'));
    $nav = [
        'dashboard' => ['fa-gauge-high', 'Dashboard', 'dashboard.php', 'Monitor', 0],
        'reports' => ['fa-chart-column', 'Reports', 'reports.php', 'Monitor', 0],
        'reservations' => ['fa-calendar-check', 'Reservations', 'reservations.php', 'Manage', $stats['pending']],
        'accommodations' => ['fa-house-chimney', 'Accommodations', 'accommodations.php', 'Manage', 0],
        'gallery' => ['fa-images', 'Gallery', 'gallery.php', 'Manage', 0],
        'messages' => ['fa-envelope', 'Messages', 'messages.php', 'Manage', $stats['unread']],
        'settings' => ['fa-gear', 'Settings', 'settings.php', 'Account', 0],
    ];
    $groups = [];
    foreach ($nav as $key => $item) {
        $groups[$item[3]][$key] = $item;
    }
    $initials = strtoupper(implode('', array_map(static fn(string $w): string => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($admin['display_name'])), 0, 2))));
    $flash = take_flash();
    ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= h($title) ?> · Lagalag Admin</title>
  <link rel="icon" type="image/svg+xml" href="../images/logo-mark.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="assets/admin.css">
  <link rel="stylesheet" href="../assets/notifications.css">
  <script src="../assets/vendor/sweetalert2.all.min.js" defer></script>
  <script src="../assets/ui.js" defer></script>
  <style>
    .lg-swal-toast { font-family: 'Plus Jakarta Sans', 'Inter', sans-serif !important; border-radius: 14px !important; box-shadow: 0 18px 40px -12px rgba(6, 78, 59, .35) !important; }
    .lg-swal-toast .swal2-title { font-size: 14px !important; font-weight: 600 !important; color: #064e3b !important; }
    .lg-swal-toast .swal2-timer-progress-bar { background: #10b981 !important; }
    .lg-swal-dialog { font-family: 'Plus Jakarta Sans', 'Inter', sans-serif !important; border-radius: 20px !important; }
    .lg-swal-dialog .swal2-confirm, .lg-swal-dialog .swal2-cancel { border-radius: 12px !important; padding: 10px 22px !important; font-weight: 700 !important; }
  </style>
</head>
<body class="admin-app-page">
  <div class="app-shell">
    <aside class="sidebar" id="sidebar">
      <div class="sidebar-header">
        <a href="dashboard.php" class="brand"><img src="../images/logo-full.webp" alt="Lagalag Mountain Resort" /></a>
        <button type="button" class="toggle-btn" id="toggle-btn" aria-label="Toggle sidebar"><i class="fas fa-angles-left"></i></button>
      </div>
      <nav class="sidebar-nav" aria-label="Administration">
        <?php foreach ($groups as $groupLabel => $items): ?>
          <p class="nav-title"><?= h($groupLabel) ?></p>
          <?php foreach ($items as $key => [$icon, $label, $href, $_group, $badge]): ?>
            <a class="nav-link<?= $active === $key ? ' active' : '' ?>" href="<?= h($href) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
              <span class="nav-icon"><i class="fas <?= h($icon) ?>" aria-hidden="true"></i></span>
              <span class="nav-label"><?= h($label) ?></span>
              <?php if ($badge > 0): ?><span class="nav-badge" title="Needs attention"><?= (int) $badge ?></span><?php endif; ?>
            </a>
          <?php endforeach; ?>
        <?php endforeach; ?>
        <p class="nav-title">Site</p>
        <a class="nav-link" href="../index.html" target="_blank" rel="noopener">
          <span class="nav-icon"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></span>
          <span class="nav-label">View website</span>
        </a>
      </nav>
      <div class="sidebar-footer">
        <form method="POST" action="logout.php">
          <?= csrf_field() ?>
          <button type="submit" class="logout-link"><i class="fas fa-right-from-bracket" aria-hidden="true"></i> Log Out</button>
        </form>
      </div>
    </aside>

    <div class="sidebar-overlay" id="overlay"></div>

    <main class="main-content" id="main-content">
      <header class="top-nav">
        <button type="button" class="adm-menu-btn" id="mobile-toggle" aria-label="Open menu"><i class="fas fa-bars" aria-hidden="true"></i></button>
        <nav class="top-crumbs" aria-label="Breadcrumb">
          <span>Administration</span>
          <i class="fas fa-chevron-right" aria-hidden="true"></i>
          <strong><?= h($title) ?></strong>
        </nav>
        <div class="top-nav-right">
          <span class="top-date"><i class="fas fa-calendar-day" aria-hidden="true"></i> <?= h(date('D, M j, Y')) ?></span>
          <div class="top-chip"><i class="fas fa-lock" aria-hidden="true"></i> Secure admin</div>
          <?= render_notification_bell('admin', (int) $admin['id'], 'notifications.php', 'admin') ?>
          <a class="profile-chip" href="settings.php" title="Account settings">
            <div class="avatar"><?= h($initials) ?></div>
            <span><?= h($admin['display_name']) ?></span>
          </a>
        </div>
      </header>
      <section class="content-wrap">
        <?php if ($flash !== null): $ok = $flash['type'] === 'success'; ?>
        <div class="alert <?= $ok ? 'alert-success' : 'alert-error' ?>" role="<?= $ok ? 'status' : 'alert' ?>" data-flash="<?= $ok ? 'success' : 'error' ?>" data-msg="<?= h($flash['msg']) ?>">
          <i class="fas <?= $ok ? 'fa-circle-check' : 'fa-circle-exclamation' ?>" aria-hidden="true"></i>
          <span><?= h($flash['msg']) ?></span>
        </div>
        <?php endif; ?>
<?php
}

function admin_page_end(): void
{
    ?>
      </section>
    </main>
  </div>
  <script src="assets/admin.js"></script>
  <script src="../assets/notifications.js"></script>
</body>
</html>
<?php
}

/** Page header: icon, title, one-line purpose, and optional actions on the right. */
function admin_page_head(string $icon, string $title, string $purpose, string $actionsHtml = ''): void
{
    ?>
  <header class="adm-page-head">
    <span class="adm-page-icon"><i class="fas <?= h($icon) ?>" aria-hidden="true"></i></span>
    <div class="adm-page-copy">
      <h1><?= h($title) ?></h1>
      <p><?= h($purpose) ?></p>
    </div>
    <?php if ($actionsHtml !== ''): ?>
      <div class="adm-page-actions"><?= $actionsHtml ?></div>
    <?php endif; ?>
  </header>
<?php
}

/** One number with its icon. $tone: neutral, brand, ok, watch, alert. */
function admin_stat(string $icon, string $label, string $value, string $tone, string $hint = '', string $href = ''): void
{
    $tag = $href !== '' ? 'a' : 'article';
    $class = 'adm-stat' . ($href !== '' ? ' adm-stat-link' : '') . ' tone-' . h($tone);
    ?>
    <<?= $tag ?> class="<?= $class ?>"<?= $href !== '' ? ' href="' . h($href) . '"' : '' ?>>
      <span class="adm-stat-icon"><i class="fas <?= h($icon) ?>" aria-hidden="true"></i></span>
      <div class="adm-stat-body">
        <span class="adm-stat-label"><?= h($label) ?></span>
        <strong class="adm-stat-value"><?= h($value) ?></strong>
        <?php if ($hint !== ''): ?><span class="adm-stat-hint"><?= h($hint) ?></span><?php endif; ?>
      </div>
      <?php if ($href !== ''): ?><span class="adm-stat-arrow" aria-hidden="true"><i class="fas fa-arrow-right"></i></span><?php endif; ?>
    </<?= $tag ?>>
<?php
}

/** An empty table row or list with an icon and what to do next. */
function admin_empty(string $icon, string $title, string $hint = '', string $actionHtml = ''): void
{
    ?>
    <div class="adm-empty">
      <span class="adm-empty-icon"><i class="fas <?= h($icon) ?>" aria-hidden="true"></i></span>
      <strong><?= h($title) ?></strong>
      <?php if ($hint !== ''): ?><p><?= h($hint) ?></p><?php endif; ?>
      <?php if ($actionHtml !== ''): ?><div class="adm-empty-actions"><?= $actionHtml ?></div><?php endif; ?>
    </div>
<?php
}

/** Status pill: always an icon plus a word, never colour alone. */
function status_badge(string $status): string
{
    $map = [
        'pending' => ['pill-warning', 'fa-clock', 'Pending'],
        'confirmed' => ['pill-success', 'fa-circle-check', 'Confirmed'],
        'declined' => ['pill-danger', 'fa-circle-xmark', 'Declined'],
    ];
    [$class, $icon, $label] = $map[$status] ?? ['pill-neutral', 'fa-circle-question', ucfirst($status)];
    return '<span class="pill ' . $class . '"><i class="fas ' . $icon . '" aria-hidden="true"></i> ' . h($label) . '</span>';
}

/** Date text for a stay: one date for day use, a range for overnight rooms. */
function stay_label(array $r): string
{
    $start = strtotime($r["start_date"]);
    if (($r["unit_type"] ?? "") === "cottage") {
        return date("M j, Y", $start);
    }
    return date("M j", $start) . " – " . date("M j, Y", strtotime($r["end_date"]));
}
