<?php
declare(strict_types=1);

require_once __DIR__ . '/_layout.php';

$admin = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int) ($_POST['id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');
    $note = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 1000);
    $return = (string) ($_POST['return'] ?? '');
    // Only go back to our own list or detail pages.
    if (!preg_match('/^reservations?\.php(\?[^\s]*)?$/', $return)) {
        $return = 'reservation.php?id=' . $id;
    }
    $ref = reference_code($id);
    if ($action === 'approve') {
        $error = approve_reservation($id, $note);
        flash($error === null ? 'success' : 'error', $error ?? "Reservation {$ref} confirmed.");
    } elseif ($action === 'decline') {
        $error = decline_reservation($id, $note);
        flash($error === null ? 'success' : 'error', $error ?? "Reservation {$ref} declined.");
    }
    redirect($return);
}

$r = find_reservation((int) ($_GET['id'] ?? 0));
if ($r === null) {
    flash('error', 'Reservation not found.');
    redirect('reservations.php');
}
$ref = reference_code((int) $r['id']);
$isRoom = $r['unit_type'] === 'room';
$days = stay_days($r['start_date'], $r['end_date']);
$statusUrl = '../html/status.php?token=' . $r['token'];

admin_page_start($ref, 'reservations', $admin);
admin_page_head('fa-file-lines', "Reservation {$ref}", 'Requested ' . date('M j, Y g:i A', strtotime($r['created_at'])),
    '<a class="btn-outline" href="reservations.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> All reservations</a>');
?>
<div class="adm-res-detail">
  <div class="adm-detail-grid-layout">
    <section class="panel-card">
      <header class="panel-head">
        <h2><i class="fas fa-user" aria-hidden="true"></i> Guest and stay</h2>
        <?= status_badge($r['status']) ?>
      </header>
      <?php if ($r['conflict_id'] !== null): ?>
      <div class="alert alert-warning adm-conflict-banner" role="alert">
        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
        <span>These dates overlap confirmed booking <a class="adm-inline-link" href="reservation.php?id=<?= (int) $r['conflict_id'] ?>"><?= h(reference_code((int) $r['conflict_id'])) ?></a>. Decline this request.</span>
      </div>
      <?php endif; ?>
      <dl class="adm-detail-grid">
        <div><dt>Guest</dt><dd><?= h($r['guest_name']) ?></dd></div>
        <div>
          <dt>Contact</dt>
          <dd class="adm-detail-contact">
            <a class="adm-inline-link" href="mailto:<?= h($r['email']) ?>"><?= h($r['email']) ?></a>
            <a class="adm-inline-link" href="tel:<?= h($r['phone']) ?>"><?= h($r['phone']) ?></a>
          </dd>
        </div>
        <div><dt>Accommodation</dt><dd><?= h($r['unit_name']) ?></dd></div>
        <div><dt><?= $isRoom ? 'Dates' : 'Date' ?></dt><dd class="adm-date-tabular"><?= h(stay_label($r)) ?><?= $isRoom ? ' · ' . $days . ' night' . ($days === 1 ? '' : 's') : ' · day use' ?></dd></div>
        <div><dt>Guests</dt><dd><?= (int) $r['adults'] ?> adult(s), <?= (int) $r['kids'] ?> kid(s)</dd></div>
        <?php if ($r['decided_at'] !== null): ?>
        <div><dt>Decided</dt><dd class="adm-date-tabular"><?= h(date('M j, Y g:i A', strtotime($r['decided_at']))) ?></dd></div>
        <?php endif; ?>
        <div class="adm-detail-span">
          <dt>Guest notes</dt>
          <dd class="adm-detail-note"><?= $r['notes'] !== null && $r['notes'] !== '' ? h($r['notes']) : '<span class="adm-muted">None</span>' ?></dd>
        </div>
        <?php if ($r['admin_note'] !== null && $r['admin_note'] !== ''): ?>
        <div class="adm-detail-span">
          <dt>Note to guest</dt>
          <dd class="adm-detail-note"><?= h($r['admin_note']) ?></dd>
        </div>
        <?php endif; ?>
      </dl>
      <div class="adm-detail-footer">
        <a class="btn-outline btn-mini" href="<?= h($statusUrl) ?>" target="_blank" rel="noopener"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i> Open guest status page</a>
      </div>
    </section>

    <section class="panel-card">
      <header class="panel-head"><h2><i class="fas fa-receipt" aria-hidden="true"></i> <?= $r['status'] === 'pending' ? 'Price &amp; Decision' : 'Price' ?></h2></header>
      <div class="table-wrap">
        <table class="data-table adm-ledger-table">
          <tbody>
            <tr><td><?= $isRoom ? $days . ' night' . ($days === 1 ? '' : 's') : 'Day use' ?></td><td class="adm-num"><?= h(money((float) $r['unit_total'])) ?></td></tr>
            <tr><td>Entrance fees</td><td class="adm-num"><?= h(money((float) $r['entrance_total'])) ?></td></tr>
            <tr class="adm-ledger-total"><td><strong>Total</strong></td><td class="adm-num"><strong><?= h(money((float) $r['total'])) ?></strong></td></tr>
          </tbody>
        </table>
      </div>

      <?php if ($r['status'] === 'pending'): ?>
      <form method="POST" action="reservation.php" class="adm-decision-form">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
        <div class="adm-field">
          <label for="note">Note to guest <span class="adm-muted">(optional, shown on their status page)</span></label>
          <textarea id="note" name="note" maxlength="1000" placeholder="e.g. Please bring a valid ID. Check-in is 2 PM."></textarea>
        </div>
        <div class="adm-row-actions adm-decision-actions">
          <button type="submit" class="btn-solid" name="action" value="approve"<?= $r['conflict_id'] !== null ? ' disabled' : '' ?>><i class="fas fa-check" aria-hidden="true"></i> Approve</button>
          <button type="submit" class="btn-outline adm-btn-warn" name="action" value="decline" data-confirm="Decline <?= h($ref) ?>?"><i class="fas fa-xmark" aria-hidden="true"></i> Decline</button>
        </div>
        <?php if ($r['conflict_id'] !== null): ?>
        <p class="adm-conflict-hint"><i class="fas fa-circle-info" aria-hidden="true"></i> <span>Approval is disabled because these dates overlap confirmed booking <?= h(reference_code((int) $r['conflict_id'])) ?>.</span></p>
        <?php endif; ?>
      </form>
      <?php endif; ?>
    </section>
  </div>
</div>
<?php admin_page_end();
