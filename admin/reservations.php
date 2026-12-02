<?php
declare(strict_types=1);

require_once __DIR__ . '/_layout.php';

$admin = require_admin();
$filters = [];
foreach (['q', 'status', 'from', 'to'] as $key) {
    $filters[$key] = trim((string) ($_GET[$key] ?? ''));
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$result = search_reservations($filters, $page);
$total = $result['total'];
$pages = max(1, (int) ceil($total / RESERVATIONS_PER_PAGE));
$query = static fn(array $extra): string => 'reservations.php?' . http_build_query(array_filter($extra + $filters, static fn($v) => $v !== '' && $v !== null));
$returnUrl = $query(['page' => $page > 1 ? $page : null]);
$statuses = ['' => ['fa-layer-group', 'All'], 'pending' => ['fa-clock', 'Pending'], 'confirmed' => ['fa-circle-check', 'Confirmed'], 'declined' => ['fa-circle-xmark', 'Declined']];
$hasFilters = $filters['q'] !== '' || $filters['from'] !== '' || $filters['to'] !== '' || $filters['status'] !== '';

admin_page_start('Reservations', 'reservations', $admin);
admin_page_head('fa-calendar-check', 'Reservations', 'Approve or decline guest requests');
?>
<div class="adm-reservations">
  <section class="panel-card adm-toolbar-card">
    <div class="adm-toolbar-top">
      <div class="adm-status-chips" role="group" aria-label="Filter by status">
        <?php foreach ($statuses as $value => [$icon, $label]): $on = $filters['status'] === $value; ?>
        <a class="adm-status-chip<?= $on ? ' active' : '' ?>" href="<?= h($query(['status' => $value, 'page' => null])) ?>"<?= $on ? ' aria-current="true"' : '' ?>><i class="fas <?= $icon ?>" aria-hidden="true"></i> <?= $label ?></a>
        <?php endforeach; ?>
      </div>
      <div class="adm-row-actions">
        <span class="pill pill-info adm-count-tabular"><i class="fas fa-hashtag" aria-hidden="true"></i> <?= $total ?> <?= $total === 1 ? 'booking' : 'bookings' ?></span>
        <?php if ($filters['status'] === 'declined' && $total > 0): ?>
        <form method="POST" action="reservation.php" data-confirm-title="Delete all declined?" data-confirm="Permanently delete every declined reservation? This cannot be undone.">
          <?= csrf_field() ?><input type="hidden" name="return" value="reservations.php?status=declined">
          <button type="submit" class="btn-outline btn-mini adm-btn-warn" name="action" value="delete_all_declined"><i class="fas fa-trash" aria-hidden="true"></i> Delete all declined</button>
        </form>
        <?php endif; ?>
      </div>
    </div>
    <form method="get" action="reservations.php" class="adm-filter-form" role="search">
      <input type="hidden" name="status" value="<?= h($filters['status']) ?>">
      <div class="adm-filter-field adm-filter-grow">
        <label for="res-q">Search</label>
        <div class="adm-search-input">
          <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
          <input id="res-q" type="text" name="q" value="<?= h($filters['q']) ?>" placeholder="Guest, email, or LMR-0001">
        </div>
      </div>
      <div class="adm-filter-field">
        <label for="res-from">From</label>
        <input id="res-from" class="adm-input" type="date" name="from" value="<?= h($filters['from']) ?>">
      </div>
      <div class="adm-filter-field">
        <label for="res-to">To</label>
        <input id="res-to" class="adm-input" type="date" name="to" value="<?= h($filters['to']) ?>">
      </div>
      <div class="adm-filter-actions">
        <button type="submit" class="btn-solid">Search</button>
        <?php if ($hasFilters): ?>
        <a class="btn-outline" href="reservations.php"><i class="fas fa-xmark" aria-hidden="true"></i> Clear</a>
        <?php endif; ?>
      </div>
    </form>
  </section>

  <section class="panel-card">
    <header class="panel-head">
      <h2><i class="fas fa-list" aria-hidden="true"></i> Bookings</h2>
      <?php if ($total > 0 && $pages > 1): ?>
      <span class="pill pill-neutral adm-count-tabular">Page <?= $page ?> of <?= $pages ?></span>
      <?php endif; ?>
    </header>
    <?php if ($result['rows'] === []): ?>
      <?php admin_empty(
          'fa-inbox',
          $hasFilters ? 'No reservations match these filters.' : 'No reservations yet.',
          $hasFilters ? 'Clear the search or pick another status.' : 'Guest booking requests will appear here.',
          $hasFilters ? '<a class="btn-outline" href="reservations.php"><i class="fas fa-xmark" aria-hidden="true"></i> Clear filters</a>' : ''
      ); ?>
    <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Reference</th>
            <th>Guest</th>
            <th>Stay</th>
            <th class="adm-num">Total</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($result['rows'] as $r):
            $ref = reference_code((int) $r['id']);
            $days = stay_days($r['start_date'], $r['end_date']);
            $guests = (int) $r['adults'] + (int) $r['kids'];
            $initials = strtoupper(implode('', array_map(static fn(string $w): string => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($r['guest_name'])), 0, 2)))); ?>
          <tr class="adm-res-row">
            <td class="adm-nowrap">
              <a class="adm-ref" href="reservation.php?id=<?= (int) $r['id'] ?>"><?= h($ref) ?></a>
              <div class="adm-cell-sub adm-date-tabular"><?= h(date('M j', strtotime($r['created_at']))) ?></div>
            </td>
            <td>
              <div class="adm-person">
                <span class="adm-avatar-sm" aria-hidden="true"><?= h($initials) ?></span>
                <div>
                  <div class="adm-cell-main"><?= h($r['guest_name']) ?><?php if ($r['guest_id'] !== null): ?> <span class="adm-chip" title="Booked from a verified account"><i class="fas fa-circle-check" aria-hidden="true"></i> Account</span><?php endif; ?></div>
                  <div class="adm-cell-sub"><?= h($r['email']) ?></div>
                </div>
              </div>
            </td>
            <td>
              <div class="adm-person">
                <img class="adm-thumb" src="../<?= h($r['unit_photo'] ?: 'images/cottage4.webp') ?>" alt="">
                <div>
                  <div class="adm-cell-main"><?= h($r['unit_name']) ?></div>
                  <div class="adm-cell-sub adm-date-tabular"><?= h(stay_label($r)) ?> · <?= $r['unit_type'] === 'room' ? $days . ' night' . ($days === 1 ? '' : 's') : 'day use' ?> · <?= $guests ?> guest<?= $guests === 1 ? '' : 's' ?></div>
                </div>
              </div>
            </td>
            <td class="adm-nowrap adm-num"><strong class="adm-money"><?= h(money((float) $r['total'])) ?></strong></td>
            <td>
              <?= status_badge($r['status']) ?>
              <?php if ($r['conflict_id'] !== null): ?>
              <div class="adm-conflict-note"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> <span>Conflicts with confirmed <?= h(reference_code((int) $r['conflict_id'])) ?></span></div>
              <?php endif; ?>
            </td>
            <td>
              <div class="adm-row-actions">
              <?php if ($r['status'] === 'pending'): ?>
                <form method="POST" action="reservation.php">
                  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="return" value="<?= h($returnUrl) ?>">
                  <button type="submit" class="btn-solid btn-mini" name="action" value="approve"<?= $r['conflict_id'] !== null ? ' disabled title="Dates already confirmed for another guest"' : '' ?>><i class="fas fa-check" aria-hidden="true"></i> Approve</button>
                </form>
                <form method="POST" action="reservation.php" data-confirm="Decline <?= h($ref) ?> for <?= h($r['guest_name']) ?>?">
                  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="return" value="<?= h($returnUrl) ?>">
                  <button type="submit" class="btn-outline btn-mini adm-btn-warn" name="action" value="decline"><i class="fas fa-xmark" aria-hidden="true"></i> Decline</button>
                </form>
                <a class="btn-outline btn-mini" href="reservation.php?id=<?= (int) $r['id'] ?>">Details</a>
              <?php else: ?>
                <a class="btn-outline btn-mini" href="reservation.php?id=<?= (int) $r['id'] ?>">Details</a>
                <?php if ($r['status'] === 'declined'): ?>
                <form method="POST" action="reservation.php" data-confirm-title="Delete this reservation?" data-confirm="Permanently delete <?= h($ref) ?> for <?= h($r['guest_name']) ?>? This cannot be undone.">
                  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="return" value="<?= h($returnUrl) ?>">
                  <button type="submit" class="btn-outline btn-mini adm-btn-warn" name="action" value="delete"><i class="fas fa-trash" aria-hidden="true"></i> Delete</button>
                </form>
                <?php endif; ?>
              <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="adm-pager">
      <span class="adm-count-tabular">Showing <?= ($page - 1) * RESERVATIONS_PER_PAGE + 1 ?>–<?= min($total, $page * RESERVATIONS_PER_PAGE) ?> of <?= $total ?></span>
      <div>
        <?php if ($page > 1): ?><a class="btn-outline btn-mini" href="<?= h($query(['page' => $page - 1])) ?>"><i class="fas fa-chevron-left" aria-hidden="true"></i> Prev</a><?php endif; ?>
        <?php if ($page < $pages): ?><a class="btn-outline btn-mini" href="<?= h($query(['page' => $page + 1])) ?>">Next <i class="fas fa-chevron-right" aria-hidden="true"></i></a><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </section>
</div>
<?php admin_page_end();
