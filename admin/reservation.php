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
    } elseif ($action === 'delete') {
        $ok = delete_declined_reservations($id) === 1;
        flash($ok ? 'success' : 'error', $ok ? "Reservation {$ref} deleted." : 'Only declined reservations can be deleted.');
        if ($ok && str_starts_with($return, 'reservation.php')) {
            $return = 'reservations.php?status=declined';
        }
    } elseif ($action === 'delete_all_declined') {
        $n = delete_declined_reservations();
        flash('success', $n === 0 ? 'No declined reservations to delete.' : "Deleted {$n} declined reservation" . ($n === 1 ? '' : 's') . '.');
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
$guests = (int) $r['adults'] + (int) $r['kids'];
$statusUrl = '../html/status.php?token=' . $r['token'];
$initials = mb_strtoupper(implode('', array_map(static fn(string $w): string => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($r['guest_name'])) ?: [], 0, 2))));
$pending = $r['status'] === 'pending';
$stayTiles = $isRoom
    ? [['Check-in', $r['start_date']], ['Check-out', $r['end_date']]]
    : [['Visit', $r['start_date']]];

admin_page_start($ref, 'reservations', $admin);
admin_page_head('fa-file-lines', "Reservation {$ref}", 'Requested ' . date('M j, Y g:i A', strtotime($r['created_at'])),
    '<a class="btn-outline" href="reservations.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> All reservations</a>');
?>
<div class="adm-res-detail">
  <section class="panel-card adm-rd-hero">
    <div class="adm-rd-photo">
      <img src="../<?= h($r['unit_photo'] ?: 'images/cottage4.webp') ?>" alt="<?= h($r['unit_name']) ?>" width="320" height="220">
    </div>
    <div class="adm-rd-hero-body">
      <div class="adm-rd-hero-top">
        <p class="adm-rd-kicker"><?= h($ref) ?> · <?= $isRoom ? 'Room' : 'Cottage' ?></p>
        <?= status_badge($r['status']) ?>
      </div>
      <h2 class="adm-rd-title"><?= h($r['unit_name']) ?></h2>
      <div class="adm-rd-stay">
        <?php foreach ($stayTiles as $i => [$tileLabel, $tileDate]): ?>
        <?php if ($i > 0): ?><span class="adm-rd-arrow" aria-hidden="true"><i class="fas fa-arrow-right-long"></i></span><?php endif; ?>
        <div class="adm-rd-date">
          <span><?= $tileLabel ?></span>
          <strong class="adm-date-tabular"><?= h(date('D, M j', strtotime($tileDate))) ?></strong>
          <small><?= h(date('Y', strtotime($tileDate))) ?></small>
        </div>
        <?php endforeach; ?>
      </div>
      <ul class="adm-rd-chips">
        <li><i class="fas <?= $isRoom ? 'fa-moon' : 'fa-sun' ?>" aria-hidden="true"></i><?= $isRoom ? $days . ' night' . ($days === 1 ? '' : 's') : 'Day use' ?></li>
        <li><i class="fas fa-user-group" aria-hidden="true"></i><?= $guests ?> of <?= (int) $r['unit_capacity'] ?> guests</li>
        <li class="adm-rd-chip-strong"><i class="fas fa-peso-sign" aria-hidden="true"></i><?= h(money((float) $r['total'])) ?></li>
      </ul>
    </div>
  </section>

  <?php if ($r['conflict_id'] !== null): ?>
  <div class="alert alert-warning adm-conflict-banner" role="alert">
    <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
    <span>These dates overlap confirmed booking <a class="adm-inline-link" href="reservation.php?id=<?= (int) $r['conflict_id'] ?>"><?= h(reference_code((int) $r['conflict_id'])) ?></a>. Decline this request.</span>
  </div>
  <?php endif; ?>

  <div class="adm-detail-grid-layout">
    <section class="panel-card">
      <header class="adm-rd-guest">
        <span class="adm-rd-avatar" aria-hidden="true"><?= h($initials) ?></span>
        <div class="adm-rd-guest-copy">
          <h2><?= h($r['guest_name']) ?></h2>
          <p><?= $r['guest_id'] !== null ? '<i class="fas fa-circle-check" aria-hidden="true"></i> Verified account' : 'Guest' ?></p>
        </div>
        <div class="adm-rd-quick">
          <a class="adm-rd-icon-btn" href="mailto:<?= h($r['email']) ?>" title="Email guest" aria-label="Email <?= h($r['guest_name']) ?>"><i class="fas fa-envelope" aria-hidden="true"></i></a>
          <a class="adm-rd-icon-btn" href="tel:<?= h($r['phone']) ?>" title="Call guest" aria-label="Call <?= h($r['guest_name']) ?>"><i class="fas fa-phone" aria-hidden="true"></i></a>
        </div>
      </header>

      <dl class="adm-rd-tiles">
        <div><span class="adm-rd-tile-icon"><i class="fas fa-envelope" aria-hidden="true"></i></span><dt>Email</dt><dd><a class="adm-inline-link" href="mailto:<?= h($r['email']) ?>"><?= h($r['email']) ?></a></dd></div>
        <div><span class="adm-rd-tile-icon"><i class="fas fa-phone" aria-hidden="true"></i></span><dt>Phone</dt><dd><a class="adm-inline-link" href="tel:<?= h($r['phone']) ?>"><?= h($r['phone']) ?></a></dd></div>
        <div><span class="adm-rd-tile-icon"><i class="fas fa-user-group" aria-hidden="true"></i></span><dt>Guests</dt><dd><?= (int) $r['adults'] ?> adult<?= (int) $r['adults'] === 1 ? '' : 's' ?>, <?= (int) $r['kids'] ?> kid<?= (int) $r['kids'] === 1 ? '' : 's' ?></dd></div>
        <div><span class="adm-rd-tile-icon"><i class="fas <?= $isRoom ? 'fa-bed' : 'fa-umbrella-beach' ?>" aria-hidden="true"></i></span><dt>Stay</dt><dd class="adm-date-tabular"><?= h(stay_label($r)) ?></dd></div>
      </dl>

      <div class="adm-rd-block">
        <h3><i class="fas fa-message" aria-hidden="true"></i> Guest notes</h3>
        <p class="adm-detail-note"><?= $r['notes'] !== null && $r['notes'] !== '' ? h($r['notes']) : '<span class="adm-muted">None</span>' ?></p>
      </div>
      <?php if ($r['admin_note'] !== null && $r['admin_note'] !== ''): ?>
      <div class="adm-rd-block">
        <h3><i class="fas fa-reply" aria-hidden="true"></i> Note to guest</h3>
        <p class="adm-detail-note"><?= h($r['admin_note']) ?></p>
      </div>
      <?php endif; ?>

      <div class="adm-rd-block">
        <h3><i class="fas fa-timeline" aria-hidden="true"></i> Timeline</h3>
        <ol class="adm-rd-timeline">
          <li class="is-done"><span><i class="fas fa-paper-plane" aria-hidden="true"></i></span><div><strong>Request sent</strong><small class="adm-date-tabular"><?= h(date('M j, Y g:i A', strtotime($r['created_at']))) ?></small></div></li>
          <?php if ($pending): ?>
          <li class="is-waiting"><span><i class="fas fa-hourglass-half" aria-hidden="true"></i></span><div><strong>Waiting for your decision</strong><small>Approve or decline this request</small></div></li>
          <?php else: ?>
          <li class="<?= $r['status'] === 'confirmed' ? 'is-done' : 'is-declined' ?>"><span><i class="fas <?= $r['status'] === 'confirmed' ? 'fa-circle-check' : 'fa-circle-xmark' ?>" aria-hidden="true"></i></span><div><strong><?= $r['status'] === 'confirmed' ? 'Confirmed' : 'Declined' ?></strong><small class="adm-date-tabular"><?= $r['decided_at'] !== null ? h(date('M j, Y g:i A', strtotime($r['decided_at']))) : '' ?></small></div></li>
          <?php endif; ?>
        </ol>
      </div>

      <div class="adm-detail-footer">
        <a class="btn-outline btn-mini" href="<?= h($statusUrl) ?>" target="_blank" rel="noopener"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i> Open guest status page</a>
      </div>
    </section>

    <section class="panel-card">
      <header class="panel-head"><h2><i class="fas fa-receipt" aria-hidden="true"></i> <?= $pending ? 'Price &amp; Decision' : 'Price' ?></h2></header>
      <ul class="adm-rd-ledger">
        <li><span><i class="fas fa-moon" aria-hidden="true"></i><?= $isRoom ? $days . ' night' . ($days === 1 ? '' : 's') : 'Day use' ?></span><strong class="adm-num"><?= h(money((float) $r['unit_total'])) ?></strong></li>
        <li><span><i class="fas fa-ticket" aria-hidden="true"></i>Entrance fees · <?= $guests ?> guest<?= $guests === 1 ? '' : 's' ?></span><strong class="adm-num"><?= h(money((float) $r['entrance_total'])) ?></strong></li>
        <li class="adm-rd-ledger-total"><span>Total</span><strong class="adm-num"><?= h(money((float) $r['total'])) ?></strong></li>
      </ul>

      <?php if ($pending): ?>
      <form method="POST" action="reservation.php" class="adm-decision-form">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
        <div class="adm-field">
          <label for="note"><i class="fas fa-pen" aria-hidden="true"></i> Note to guest <span class="adm-muted">(optional, shown on their status page)</span></label>
          <textarea id="note" name="note" maxlength="1000" placeholder="Write a short message for the guest"></textarea>
        </div>
        <div class="adm-rd-decide">
          <button type="submit" class="btn-solid" name="action" value="approve" data-confirm="Approve <?= h($ref) ?>? The guest gets an email and the dates become booked."<?= $r['conflict_id'] !== null ? ' disabled' : '' ?>><i class="fas fa-check" aria-hidden="true"></i> Approve</button>
          <button type="submit" class="btn-outline adm-btn-warn" name="action" value="decline" data-confirm="Decline <?= h($ref) ?>?"><i class="fas fa-xmark" aria-hidden="true"></i> Decline</button>
        </div>
        <?php if ($r['conflict_id'] !== null): ?>
        <p class="adm-conflict-hint"><i class="fas fa-circle-info" aria-hidden="true"></i> <span>Approval is disabled because these dates overlap confirmed booking <?= h(reference_code((int) $r['conflict_id'])) ?>.</span></p>
        <?php endif; ?>
      </form>
      <?php else: ?>
      <p class="adm-rd-decided"><i class="fas <?= $r['status'] === 'confirmed' ? 'fa-circle-check' : 'fa-circle-xmark' ?>" aria-hidden="true"></i> <?= $r['status'] === 'confirmed' ? 'Confirmed' : 'Declined' ?><?= $r['decided_at'] !== null ? ' on ' . h(date('M j, Y', strtotime($r['decided_at']))) : '' ?>.</p>
      <?php endif; ?>
    </section>
  </div>
</div>
<?php admin_page_end();
