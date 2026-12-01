<?php
declare(strict_types=1);

require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/reports.php';

$admin = require_admin();
$currentMonth = date('Y-m');
$months = monthly_counts(date('Y-m-d'));
$max = max(1, ...array_map(static fn(array $m): int => $m['pending'] + $m['confirmed'] + $m['declined'], $months));
$totals = ['pending' => 0, 'confirmed' => 0, 'declined' => 0];
foreach ($months as $m) {
    foreach ($totals as $k => $_) {
        $totals[$k] += $m[$k];
    }
}
$windowTotal = array_sum($totals);
$openExportModal = ($_GET['export'] ?? '') === '1';
$windowStartLabel = date('M Y', strtotime($months[0]['month'] . '-01'));
$windowEndLabel = date('M Y', strtotime($months[count($months) - 1]['month'] . '-01'));
$headActions = '<div class="adm-head-actions">'
    . '<a class="btn-solid" href="reports.php?export=1" data-modal-open="report-export-modal"><i class="fas fa-file-csv" aria-hidden="true"></i> Export CSV</a>'
    . '</div>';

admin_page_start('Reports', 'reports', $admin);
admin_page_head('fa-chart-column', 'Reports', 'Monthly reservation counts and CSV export', $headActions);
?>
<div class="adm-reports">
  <div class="adm-stat-grid">
    <?php
    admin_stat('fa-circle-check', 'Confirmed', (string) $totals['confirmed'], 'ok', '12-month window');
    admin_stat('fa-clock', 'Pending', (string) $totals['pending'], $totals['pending'] > 0 ? 'watch' : 'neutral', '12-month window');
    admin_stat('fa-circle-xmark', 'Declined', (string) $totals['declined'], $totals['declined'] > 0 ? 'alert' : 'neutral', '12-month window');
    admin_stat('fa-layer-group', 'Total in window', (string) $windowTotal, 'neutral', 'All statuses combined');
    ?>
  </div>

  <section class="panel-card">
    <header class="panel-head">
      <h2><i class="fas fa-chart-column" aria-hidden="true"></i> Monthly reservation counts</h2>
      <div class="adm-chart-legend" aria-label="Chart legend">
        <span class="adm-legend-item tone-ok"><i class="fas fa-circle-check" aria-hidden="true"></i> Confirmed</span>
        <span class="adm-legend-item tone-watch"><i class="fas fa-clock" aria-hidden="true"></i> Pending</span>
        <span class="adm-legend-item tone-alert"><i class="fas fa-circle-xmark" aria-hidden="true"></i> Declined</span>
      </div>
    </header>
    <figure class="adm-chart-card">
      <figcaption class="adm-chart-caption">Reservation counts by stay start month — 5 months back, current month, 6 ahead</figcaption>
      <div class="adm-chart-scroll">
        <div class="adm-chart" role="list" aria-label="Reservation counts by stay start month">
          <?php foreach ($months as $m):
              $confirmed = (int) $m['confirmed'];
              $pending = (int) $m['pending'];
              $declined = (int) $m['declined'];
              $monthTotal = $confirmed + $pending + $declined;
              $isCurrent = $m['month'] === $currentMonth;
              $ts = strtotime($m['month'] . '-01');
              $labelFull = date('M Y', $ts); ?>
          <div class="adm-chart-col<?= $isCurrent ? ' is-current' : '' ?>" role="listitem">
            <span class="sr-only"><?= h($labelFull) ?><?= $isCurrent ? ' (current month)' : '' ?>: <?= $confirmed ?> confirmed, <?= $pending ?> pending, <?= $declined ?> declined, <?= $monthTotal ?> total</span>
            <span class="adm-chart-total" aria-hidden="true"><?= $monthTotal ?></span>
            <div class="adm-bar-stack" aria-hidden="true">
              <?php if ($declined > 0): ?><span class="adm-bar-seg is-declined" style="height: <?= round($declined / $max * 100, 1) ?>%"></span><?php endif; ?>
              <?php if ($pending > 0): ?><span class="adm-bar-seg is-pending" style="height: <?= round($pending / $max * 100, 1) ?>%"></span><?php endif; ?>
              <?php if ($confirmed > 0): ?><span class="adm-bar-seg is-confirmed" style="height: <?= round($confirmed / $max * 100, 1) ?>%"></span><?php endif; ?>
            </div>
            <div class="adm-chart-label" aria-hidden="true">
              <span class="adm-chart-month"><?= h(date('M', $ts)) ?><small><?= h(date('Y', $ts)) ?></small></span>
              <?php if ($isCurrent): ?><span class="adm-now-tag">Now</span><?php endif; ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </figure>
  </section>

  <section class="panel-card">
    <header class="panel-head">
      <h2><i class="fas fa-table-list" aria-hidden="true"></i> Monthly breakdown</h2>
      <div class="adm-panel-actions">
        <span class="pill pill-neutral adm-date-tabular"><i class="fas fa-calendar-day" aria-hidden="true"></i> <?= h($windowStartLabel) ?> – <?= h($windowEndLabel) ?></span>
        <a class="btn-outline btn-mini" href="reports.php?export=1" data-modal-open="report-export-modal"><i class="fas fa-file-csv" aria-hidden="true"></i> Export CSV</a>
      </div>
    </header>
    <div class="table-wrap">
      <table class="data-table adm-reports-table">
        <thead>
          <tr>
            <th>Month</th>
            <th class="adm-num adm-th-ok"><i class="fas fa-circle-check" aria-hidden="true"></i> Confirmed</th>
            <th class="adm-num adm-th-watch"><i class="fas fa-clock" aria-hidden="true"></i> Pending</th>
            <th class="adm-num adm-th-alert"><i class="fas fa-circle-xmark" aria-hidden="true"></i> Declined</th>
            <th class="adm-num">Total</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach (array_reverse($months) as $m):
              $confirmed = (int) $m['confirmed'];
              $pending = (int) $m['pending'];
              $declined = (int) $m['declined'];
              $monthTotal = $confirmed + $pending + $declined;
              $isCurrent = $m['month'] === $currentMonth;
              $ts = strtotime($m['month'] . '-01'); ?>
          <tr<?= $isCurrent ? ' class="is-current-row"' : '' ?>>
            <td class="adm-nowrap">
              <div class="adm-month-cell">
                <span class="adm-month-text">
                  <span class="adm-month-name"><?= h(date('F', $ts)) ?></span>
                  <span class="adm-month-year adm-date-tabular"><?= h(date('Y', $ts)) ?></span>
                </span>
                <?php if ($isCurrent): ?><span class="pill pill-info"><i class="fas fa-calendar-day" aria-hidden="true"></i> Current</span><?php endif; ?>
              </div>
            </td>
            <td class="adm-num<?= $confirmed === 0 ? ' is-zero' : '' ?>"><?= $confirmed ?></td>
            <td class="adm-num<?= $pending === 0 ? ' is-zero' : '' ?>"><?= $pending ?></td>
            <td class="adm-num<?= $declined === 0 ? ' is-zero' : '' ?>"><?= $declined ?></td>
            <td class="adm-num is-total-col<?= $monthTotal === 0 ? ' is-zero' : '' ?>"><?= $monthTotal ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr>
            <th scope="row">12-month total</th>
            <td class="adm-num"><?= (int) $totals['confirmed'] ?></td>
            <td class="adm-num"><?= (int) $totals['pending'] ?></td>
            <td class="adm-num"><?= (int) $totals['declined'] ?></td>
            <td class="adm-num"><?= (int) $windowTotal ?></td>
          </tr>
        </tfoot>
      </table>
    </div>
  </section>

  <div id="report-export-modal" class="adm-modal<?= $openExportModal ? ' is-open' : '' ?>" role="dialog" aria-modal="true" aria-labelledby="report-export-title" data-modal-clean-url="reports.php"<?= $openExportModal ? '' : ' hidden' ?>>
    <a href="reports.php" class="adm-modal-backdrop" tabindex="-1" aria-hidden="true" data-modal-close></a>
    <div class="adm-modal-card adm-compact-modal-card">
      <header class="adm-modal-head">
        <div class="adm-modal-title-group">
          <span class="adm-modal-icon"><i class="fas fa-file-csv" aria-hidden="true"></i></span>
          <div>
            <h2 id="report-export-title">Export bookings CSV</h2>
            <p class="adm-modal-sub">Download bookings whose stay starts in the selected range.</p>
          </div>
        </div>
        <a href="reports.php" class="adm-modal-close" data-modal-close aria-label="Close export dialog"><i class="fas fa-xmark" aria-hidden="true"></i></a>
      </header>
      <div class="adm-modal-body">
        <p class="adm-inset-note">Exports reference, status, accommodation, guest details, stay dates, headcount, and totals as UTF-8 CSV.</p>
        <form method="get" action="export.php" class="adm-export-form">
          <div class="adm-form-grid">
            <div class="adm-field">
              <label for="from"><i class="fas fa-calendar-day" aria-hidden="true"></i> From</label>
              <input id="from" type="date" name="from" required value="<?= h(date('Y-m-01')) ?>">
            </div>
            <div class="adm-field">
              <label for="to"><i class="fas fa-calendar-day" aria-hidden="true"></i> To</label>
              <input id="to" type="date" name="to" required value="<?= h(date('Y-m-t')) ?>">
            </div>
          </div>
          <div class="adm-modal-foot">
            <span class="adm-modal-hint"><i class="fas fa-circle-info" aria-hidden="true"></i> Defaults to the current calendar month</span>
            <div class="adm-modal-actions">
              <a href="reports.php" class="btn-outline" data-modal-close><i class="fas fa-xmark" aria-hidden="true"></i> Cancel</a>
              <button type="submit" class="btn-solid"><i class="fas fa-download" aria-hidden="true"></i> Download CSV</button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<?php admin_page_end();
