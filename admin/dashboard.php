<?php
declare(strict_types=1);

require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/dashboard.php';
require_once __DIR__ . '/../includes/reports.php';

$admin = require_admin();
$today = date('Y-m-d');
$stats = dashboard_stats($today);
$pending = latest_pending(5);
$arrivals = upcoming_arrivals($today, 7);
$revenue = month_revenue($today);
$occupancy = tonight_occupancy($today);
$boardDays = 14;
$board = availability_board($today, $boardDays);
$months = monthly_counts($today);
$recentMessages = array_slice(list_messages(), 0, 3);

$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$firstName = explode(' ', trim($admin['display_name']))[0];
$occPercent = $occupancy['total'] > 0 ? (int) round($occupancy['booked'] / $occupancy['total'] * 100) : 0;
$maxConfirmed = max(1, ...array_map(static fn(array $m): int => $m['confirmed'], $months));
$summary = [];
$summary[] = $stats['pending'] === 0 ? 'No requests waiting' : ($stats['pending'] === 1 ? '1 request is waiting for you' : $stats['pending'] . ' requests are waiting for you');
$summary[] = $stats['arrivals'] === 0 ? 'no arrivals this week' : ($stats['arrivals'] === 1 ? '1 arrival this week' : $stats['arrivals'] . ' arrivals this week');

admin_page_start('Dashboard', 'dashboard', $admin);
?>
<div class="adm-dash adm-dash-v2">
  <section class="adm-welcome" aria-label="Today at a glance">
    <div class="adm-welcome-copy">
      <p class="adm-welcome-kicker"><i class="fas fa-mountain-sun" aria-hidden="true"></i> Lagalag Mountain Resort</p>
      <h1><?= h($greeting) ?>, <?= h($firstName) ?></h1>
      <p class="adm-welcome-summary"><?= h(implode(' · ', $summary)) ?>.</p>
      <div class="adm-welcome-actions">
        <a class="adm-welcome-btn is-primary" href="reservations.php?status=pending"><i class="fas fa-calendar-check" aria-hidden="true"></i> Review requests</a>
        <a class="adm-welcome-btn" href="accommodations.php"><i class="fas fa-house-chimney" aria-hidden="true"></i> Rooms &amp; rates</a>
        <a class="adm-welcome-btn" href="gallery.php"><i class="fas fa-image" aria-hidden="true"></i> Add photo</a>
        <a class="adm-welcome-btn" href="../index.html" target="_blank" rel="noopener"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i> View site</a>
      </div>
    </div>
    <div class="adm-today" aria-label="Tonight">
      <div class="adm-today-date">
        <span><?= h(date('l')) ?></span>
        <strong><?= h(date('M j')) ?></strong>
      </div>
      <div class="adm-ring" style="--p: <?= $occPercent ?>" role="img" aria-label="<?= $occupancy['booked'] ?> of <?= $occupancy['total'] ?> rooms and cottages booked tonight">
        <span><?= $occPercent ?>%</span>
      </div>
      <p class="adm-today-note"><strong><?= $occupancy['booked'] ?> of <?= $occupancy['total'] ?></strong> booked tonight</p>
    </div>
  </section>

  <div class="adm-stat-grid adm-kpis">
    <?php
    admin_stat('fa-hourglass-half', 'Pending requests', (string) $stats['pending'], $stats['pending'] > 0 ? 'watch' : 'neutral',
        $stats['pending'] > 0 ? 'Waiting for approve or decline' : 'All caught up', 'reservations.php?status=pending');
    admin_stat('fa-plane-arrival', 'Arrivals next 7 days', (string) $stats['arrivals'], 'ok', 'Confirmed stays', 'reservations.php?status=confirmed');
    admin_stat('fa-peso-sign', 'Confirmed this month', money($revenue), 'brand', 'Stays starting in ' . date('F'), 'reports.php');
    admin_stat('fa-envelope', 'Unread messages', (string) $stats['unread'], $stats['unread'] > 0 ? 'violet' : 'neutral',
        $stats['unread'] > 0 ? 'From the contact form' : 'Inbox is clear', 'messages.php');
    ?>
  </div>

  <div class="adm-dash-main">
    <section class="panel-card adm-board-panel">
      <header class="panel-head">
        <h2><i class="fas fa-table-cells" aria-hidden="true"></i> Next <?= $boardDays ?> days</h2>
        <div class="adm-legend" aria-label="Legend">
          <span><i class="adm-swatch is-confirmed" aria-hidden="true"></i><i class="fas fa-check" aria-hidden="true"></i> Confirmed</span>
          <span><i class="adm-swatch is-pending" aria-hidden="true"></i><i class="fas fa-clock" aria-hidden="true"></i> Pending</span>
          <span><i class="adm-swatch" aria-hidden="true"></i>Free</span>
        </div>
      </header>
      <?php if ($board === []): admin_empty('fa-house', 'No active rooms or cottages.', 'Add one in Accommodations to see availability here.'); else: ?>
      <div class="table-wrap adm-avail-wrap">
        <table class="adm-avail" aria-label="Availability for the next <?= $boardDays ?> days">
          <thead>
            <tr>
              <th scope="col" class="adm-avail-unit">Unit</th>
              <?php foreach (array_keys($board[0]['cells']) as $d): $weekend = in_array((int) date('w', strtotime($d)), [0, 6], true); ?>
              <th scope="col" class="<?= $d === $today ? 'is-today' : ($weekend ? 'is-weekend' : '') ?>"><span><?= h(date('D', strtotime($d))[0]) ?></span><strong><?= h(date('j', strtotime($d))) ?></strong></th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($board as $row): ?>
            <tr>
              <th scope="row" class="adm-avail-unit"><?= h($row['unit']['name']) ?></th>
              <?php foreach ($row['cells'] as $d => $state):
                  $label = date('D M j', strtotime($d)) . ': ' . ($state === 'confirmed' ? 'Confirmed' : ($state === 'pending' ? 'Pending request' : 'Free')); ?>
              <td><span class="adm-cell<?= $state !== null ? ' is-' . h($state) : '' ?>" title="<?= h($label) ?>"><span class="sr-only"><?= h($label) ?></span><?php if ($state === 'confirmed'): ?><i class="fas fa-check" aria-hidden="true"></i><?php elseif ($state === 'pending'): ?><i class="fas fa-clock" aria-hidden="true"></i><?php endif; ?></span></td>
              <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </section>

    <div class="adm-dash-side">
    <section class="panel-card">
      <header class="panel-head">
        <h2><i class="fas fa-hourglass-half" aria-hidden="true"></i> Newest requests</h2>
        <a class="btn-outline btn-mini" href="reservations.php?status=pending">See all</a>
      </header>
      <?php if ($pending === []): admin_empty('fa-inbox', 'No pending requests.', 'New booking requests from guests show up here.'); else: ?>
      <div class="adm-queue-list">
        <?php foreach ($pending as $r): ?>
        <a class="adm-queue-row" href="reservation.php?id=<?= (int) $r['id'] ?>">
          <span class="adm-row-icon adm-row-icon-watch"><i class="fas fa-user-clock" aria-hidden="true"></i></span>
          <div class="adm-queue-main">
            <div class="adm-queue-top"><strong><?= h($r['guest_name']) ?></strong><span class="adm-ref-pill"><?= h(reference_code((int) $r['id'])) ?></span></div>
            <p class="adm-queue-meta"><?= h($r['unit_name']) ?> · <?= h(stay_label($r)) ?></p>
          </div>
          <span class="adm-row-cue" aria-hidden="true">Review <i class="fas fa-chevron-right"></i></span>
        </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </section>

    <?php
    // This month's requests by status (stays starting this month), from the same counts as the chart below.
    $thisMonth = array_values(array_filter($months, static fn(array $m): bool => $m['month'] === date('Y-m')))[0]
        ?? ['pending' => 0, 'confirmed' => 0, 'declined' => 0];
    $monthTotal = $thisMonth['pending'] + $thisMonth['confirmed'] + $thisMonth['declined'];
    ?>
    <section class="panel-card adm-month-card">
      <header class="panel-head">
        <h2><i class="fas fa-chart-pie" aria-hidden="true"></i> <?= h(date('F')) ?> at a glance</h2>
        <span class="adm-month-total"><?= $monthTotal ?> request<?= $monthTotal === 1 ? '' : 's' ?></span>
      </header>
      <ul class="adm-month-list">
        <?php foreach ([['confirmed', 'Confirmed', 'fa-circle-check'], ['pending', 'Pending', 'fa-hourglass-half'], ['declined', 'Declined', 'fa-circle-xmark']] as [$key, $label, $icon]):
            $share = $monthTotal > 0 ? (int) round($thisMonth[$key] / $monthTotal * 100) : 0; ?>
        <li class="is-<?= $key ?>">
          <div class="adm-month-row">
            <span><i class="fas <?= $icon ?>" aria-hidden="true"></i><?= $label ?></span>
            <strong class="adm-count-tabular"><?= (int) $thisMonth[$key] ?></strong>
          </div>
          <div class="adm-month-bar" role="img" aria-label="<?= $share ?>% <?= strtolower($label) ?>"><span style="width: <?= $share ?>%"></span></div>
        </li>
        <?php endforeach; ?>
      </ul>
      <div class="adm-month-foot">
        <span><i class="fas fa-wallet" aria-hidden="true"></i> <?= h(money($revenue)) ?> confirmed</span>
        <a class="adm-inline-link" href="reports.php">Full report <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
      </div>
    </section>
    </div>
  </div>

  <div class="adm-dash-row3">
    <section class="panel-card">
      <header class="panel-head">
        <h2><i class="fas fa-plane-arrival" aria-hidden="true"></i> Upcoming arrivals</h2>
        <a class="btn-outline btn-mini" href="reservations.php?status=confirmed">See all</a>
      </header>
      <?php if ($arrivals === []): admin_empty('fa-calendar', 'No arrivals in the next 7 days.', 'Confirmed stays starting this week appear here.'); else: ?>
      <div class="adm-manifest-list">
        <?php foreach ($arrivals as $r): $ts = strtotime($r['start_date']); $guests = (int) $r['adults'] + (int) $r['kids']; ?>
        <a class="adm-manifest-row" href="reservation.php?id=<?= (int) $r['id'] ?>">
          <span class="adm-date-badge" aria-hidden="true"><span><?= h(date('M', $ts)) ?></span><strong><?= h(date('j', $ts)) ?></strong></span>
          <div class="adm-manifest-main"><strong><?= h($r['guest_name']) ?></strong><p class="adm-queue-meta"><?= h($r['unit_name']) ?> · <?= h(stay_label($r)) ?></p></div>
          <span class="adm-guest-pill"><i class="fas fa-users" aria-hidden="true"></i> <?= $guests ?></span>
        </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </section>

    <section class="panel-card">
      <header class="panel-head">
        <h2><i class="fas fa-chart-column" aria-hidden="true"></i> Bookings by month</h2>
        <a class="btn-outline btn-mini" href="reports.php">Reports</a>
      </header>
      <div class="adm-trend" role="img" aria-label="Confirmed bookings per stay month, <?= h(date('M Y', strtotime($months[0]['month'] . '-01'))) ?> to <?= h(date('M Y', strtotime($months[count($months) - 1]['month'] . '-01'))) ?>">
        <?php foreach ($months as $m): $isNow = $m['month'] === date('Y-m'); ?>
        <div class="adm-trend-col<?= $isNow ? ' is-now' : '' ?>" title="<?= h(date('F Y', strtotime($m['month'] . '-01'))) ?>: <?= $m['confirmed'] ?> confirmed">
          <span class="adm-trend-val"><?= $m['confirmed'] > 0 ? $m['confirmed'] : '' ?></span>
          <span class="adm-trend-bar" style="height: <?= max(2, round($m['confirmed'] / $maxConfirmed * 100)) ?>%"></span>
          <span class="adm-trend-label"><?= h(date('M', strtotime($m['month'] . '-01'))) ?></span>
        </div>
        <?php endforeach; ?>
      </div>
      <table class="sr-only">
        <caption>Confirmed bookings by stay month</caption>
        <?php foreach ($months as $m): ?><tr><th scope="row"><?= h($m['month']) ?></th><td><?= $m['confirmed'] ?></td></tr><?php endforeach; ?>
      </table>
    </section>

    <section class="panel-card">
      <header class="panel-head">
        <h2><i class="fas fa-envelope" aria-hidden="true"></i> Latest messages</h2>
        <a class="btn-outline btn-mini" href="messages.php">Inbox</a>
      </header>
      <?php if ($recentMessages === []): admin_empty('fa-envelope-open', 'No messages yet.', 'Questions from the contact form appear here.'); else: ?>
      <div class="adm-queue-list">
        <?php foreach ($recentMessages as $m): ?>
        <a class="adm-queue-row" href="messages.php?id=<?= (int) $m['id'] ?>">
          <span class="adm-avatar-sm" aria-hidden="true"><?= h(strtoupper(mb_substr(trim($m['name']), 0, 1))) ?></span>
          <div class="adm-queue-main">
            <div class="adm-queue-top"><strong><?= h($m['name']) ?></strong><?php if ((int) $m['is_read'] === 0): ?><span class="pill pill-info">New</span><?php endif; ?></div>
            <p class="adm-queue-meta"><?= h(mb_strimwidth($m['message'], 0, 60, '…')) ?></p>
          </div>
        </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </section>
  </div>
</div>
<?php admin_page_end();
