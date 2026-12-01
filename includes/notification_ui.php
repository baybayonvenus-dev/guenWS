<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/notifications.php';

/**
 * Returns icon, CSS tone class, and human label for a notification kind.
 *
 * @return array{0:string, 1:string, 2:string}
 */
function notification_kind_meta(string $kind): array
{
    $map = [
        'booking_pending' => ['fa-clock', 'is-watch', 'Booking pending'],
        'booking_confirmed' => ['fa-circle-check', 'is-ok', 'Booking confirmed'],
        'booking_declined' => ['fa-circle-xmark', 'is-alert', 'Booking declined'],
        'inquiry' => ['fa-envelope', 'is-brand', 'Contact inquiry'],
        'reply' => ['fa-reply', 'is-brand', 'Resort reply'],
    ];
    return $map[$kind] ?? ['fa-bell', 'is-neutral', 'Notification'];
}

/** Formats a notification timestamp compactly using the resort's local timezone. */
function notification_time_label(string $timestamp): string
{
    $ts = strtotime($timestamp);
    if ($ts === false) {
        return $timestamp;
    }
    $today = date('Y-m-d');
    if (date('Y-m-d', $ts) === $today) {
        return 'Today · ' . date('g:i A', $ts);
    }
    if (date('Y', $ts) === date('Y')) {
        return date('M j · g:i A', $ts);
    }
    return date('M j, Y · g:i A', $ts);
}

/** Returns an action label matching a validated internal notification target. */
function notification_open_label(string $targetPath): string
{
    if (strpos($targetPath, 'reservation.php') === 0) {
        return 'View booking';
    }
    if (strpos($targetPath, 'messages.php') === 0) {
        return 'View inquiry';
    }
    if ($targetPath === 'my-bookings.php') {
        return 'View my bookings';
    }
    return 'Open';
}

/**
 * Handles CSRF-protected POST actions (read, read_all, open) for an authenticated admin or verified guest.
 * Must be called before any HTML output.
 */
function handle_notification_post(string $role, int $recipientId): void
{
    csrf_check();

    $action = input_str($_POST, 'action');
    $rawId = $_POST['id'] ?? '';
    $idStr = is_int($rawId) ? (string) $rawId : (is_string($rawId) ? trim($rawId) : '');
    $id = preg_match('/^[1-9]\d{0,9}$/', $idStr) === 1 ? (int) $idStr : 0;

    if ($action === 'read_all') {
        mark_all_notifications_read($role, $recipientId);
        flash('success', 'All notifications marked as read.');
        redirect('notifications.php');
    }

    if ($action === 'read') {
        $owned = find_owned_notification($role, $recipientId, $id);
        if ($owned === null) {
            http_response_code(404);
            exit('Notification not found.');
        }
        mark_notification_read($role, $recipientId, $id);
        flash('success', 'Notification marked as read.');
        redirect('notifications.php');
    }

    if ($action === 'open') {
        $owned = find_owned_notification($role, $recipientId, $id);
        if ($owned === null) {
            http_response_code(404);
            exit('Notification not found.');
        }
        $target = normalize_notification_target($role, (string) ($owned['target_path'] ?? '')) ?? 'notifications.php';
        mark_notification_read($role, $recipientId, $id);
        redirect($target);
    }

    redirect('notifications.php');
}

/**
 * Renders the single [data-notification-bell] native details/summary widget for an authenticated header.
 */
function render_notification_bell(string $role, int $recipientId, string $centerHref = 'notifications.php', string $variant = 'public'): string
{
    $unreadCount = 0;
    $recent = [];
    try {
        $unreadCount = notification_count($role, $recipientId);
        $recent = list_notifications($role, $recipientId, 5, false);
    } catch (Throwable $e) {
        error_log('Lagalag notification bell load failed: ' . $e->getMessage());
    }

    $badgeText = $unreadCount > 99 ? '99+' : (string) $unreadCount;
    $triggerLabel = $unreadCount > 0 ? "Notifications ({$unreadCount} unread)" : 'Notifications';
    $variantClass = $variant === 'admin' ? 'lg-notif-bell--admin' : 'lg-notif-bell--public';

    ob_start();
    ?>
<details class="lg-notif-bell <?= h($variantClass) ?>" data-notification-bell>
  <summary class="lg-notif-trigger" aria-label="<?= h($triggerLabel) ?>" title="<?= h($triggerLabel) ?>">
    <i class="fas fa-bell" aria-hidden="true"></i>
    <?php if ($unreadCount > 0): ?>
      <span class="lg-notif-badge" aria-hidden="true"><?= h($badgeText) ?></span>
    <?php endif; ?>
  </summary>
  <div class="lg-notif-panel" role="region" aria-label="Recent notifications">
    <div class="lg-notif-panel-head">
      <div class="lg-notif-panel-title-wrap">
        <span class="lg-notif-panel-title">Notifications</span>
        <span class="lg-notif-panel-count"><?= $unreadCount > 0 ? h($unreadCount . ' unread') : 'All caught up' ?></span>
      </div>
      <?php if ($unreadCount > 0): ?>
        <form method="POST" action="<?= h($centerHref) ?>" class="lg-notif-inline-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="read_all">
          <button type="submit" class="lg-notif-link-btn">Mark all read</button>
        </form>
      <?php endif; ?>
    </div>
    <?php if ($recent === []): ?>
      <div class="lg-notif-drop-empty">
        <i class="fas fa-bell-slash" aria-hidden="true"></i>
        <p>No notifications yet</p>
        <span>New updates appear here automatically.</span>
      </div>
    <?php else: ?>
      <ul class="lg-notif-drop-list">
        <?php foreach ($recent as $item):
            $isUnread = $item['read_at'] === null;
            [$iconClass, $toneClass] = notification_kind_meta((string) ($item['kind'] ?? ''));
            $excerpt = mb_strimwidth(trim((string) preg_replace('/\s+/', ' ', (string) ($item['body'] ?? ''))), 0, 96, '…', 'UTF-8');
        ?>
        <li class="lg-notif-drop-row">
          <form method="POST" action="<?= h($centerHref) ?>" class="lg-notif-drop-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="open">
            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
            <button type="submit" class="lg-notif-drop-item<?= $isUnread ? ' is-unread' : '' ?>">
              <span class="lg-notif-icon <?= h($toneClass) ?>" aria-hidden="true"><i class="fas <?= h($iconClass) ?>"></i></span>
              <span class="lg-notif-drop-copy">
                <span class="lg-notif-drop-top">
                  <strong class="lg-notif-drop-title"><?= h((string) $item['title']) ?></strong>
                  <?php if ($isUnread): ?><span class="lg-notif-dot" title="Unread" aria-hidden="true"></span><?php endif; ?>
                </span>
                <span class="lg-notif-drop-excerpt"><?= h($excerpt) ?></span>
                <time class="lg-notif-time" datetime="<?= h((string) $item['created_at']) ?>"><?= h(notification_time_label((string) $item['created_at'])) ?></time>
              </span>
            </button>
          </form>
        </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <div class="lg-notif-panel-foot">
      <a href="<?= h($centerHref) ?>" class="lg-notif-view-all">
        <span>View all notifications</span>
        <i class="fas fa-arrow-right" aria-hidden="true"></i>
      </a>
    </div>
  </div>
</details>
    <?php
    return trim((string) ob_get_clean());
}

/**
 * Renders the owned notification center list, controls, and empty state.
 */
function render_notification_center(string $role, int $recipientId, string $variant = 'public'): string
{
    $unreadCount = notification_count($role, $recipientId);
    $items = list_notifications($role, $recipientId, 50, false);
    $variantClass = $variant === 'admin' ? 'lg-notif-center--admin' : 'lg-notif-center--public';

    ob_start();
    ?>
<div class="lg-notif-center <?= h($variantClass) ?>">
  <div class="lg-notif-toolbar">
    <div class="lg-notif-toolbar-meta">
      <span class="lg-notif-pill <?= $unreadCount > 0 ? 'is-unread-count' : 'is-caught-up' ?>">
        <i class="fas <?= $unreadCount > 0 ? 'fa-circle-dot' : 'fa-check-double' ?>" aria-hidden="true"></i>
        <span><?= $unreadCount > 0 ? h($unreadCount . ' unread') : 'All caught up' ?></span>
      </span>
      <span class="lg-notif-total-label">
        <?= count($items) === 1 ? '1 notification' : h(count($items) . ' notifications') ?>
      </span>
    </div>
    <div class="lg-notif-toolbar-actions">
      <?php if ($role === 'admin'): ?>
        <a href="dashboard.php" class="lg-notif-btn-secondary">
          <i class="fas fa-gauge-high" aria-hidden="true"></i>
          <span>Dashboard</span>
        </a>
        <a href="reservations.php" class="lg-notif-btn-secondary">
          <i class="fas fa-calendar-check" aria-hidden="true"></i>
          <span>Reservations</span>
        </a>
      <?php else: ?>
        <a href="my-bookings.php" class="lg-notif-btn-secondary">
          <i class="fas fa-suitcase-rolling" aria-hidden="true"></i>
          <span>My bookings</span>
        </a>
      <?php endif; ?>
      <form method="POST" action="notifications.php" class="lg-notif-inline-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="read_all">
        <button type="submit" class="lg-notif-btn-primary"<?= $unreadCount === 0 ? ' disabled' : '' ?>>
          <i class="fas fa-check-double" aria-hidden="true"></i>
          <span>Mark all as read</span>
        </button>
      </form>
    </div>
  </div>

  <?php if ($items === []): ?>
    <div class="lg-notif-empty">
      <span class="lg-notif-empty-icon" aria-hidden="true"><i class="fas fa-bell-slash"></i></span>
      <h2 class="lg-notif-empty-title">No notifications yet</h2>
      <p class="lg-notif-empty-copy">
        <?= $role === 'admin'
            ? 'New guest booking requests and contact inquiries will appear here.'
            : 'Updates about your bookings and resort replies to your inquiries will appear here.' ?>
      </p>
      <div class="lg-notif-empty-actions">
        <?php if ($role === 'admin'): ?>
          <a href="reservations.php" class="lg-notif-btn-primary">Review reservations</a>
        <?php else: ?>
          <a href="my-bookings.php" class="lg-notif-btn-primary">Open my bookings</a>
        <?php endif; ?>
      </div>
    </div>
  <?php else: ?>
    <div class="lg-notif-list" role="list">
      <?php foreach ($items as $item):
          $id = (int) $item['id'];
          $isUnread = $item['read_at'] === null;
          [$iconClass, $toneClass, $kindLabel] = notification_kind_meta((string) ($item['kind'] ?? ''));
          $safeTarget = normalize_notification_target($role, (string) ($item['target_path'] ?? '')) ?? 'notifications.php';
          $bodyText = str_replace(["\r\n", "\r"], "\n", (string) ($item['body'] ?? ''));
          $isLongReply = (($item['kind'] ?? '') === 'reply' || $role === 'guest')
              && (mb_strlen($bodyText, 'UTF-8') > 260 || substr_count($bodyText, "\n") > 4);
          $previewText = $isLongReply
              ? mb_strimwidth(trim((string) preg_replace('/\s+/', ' ', $bodyText)), 0, 220, '…', 'UTF-8')
              : '';
      ?>
      <article class="lg-notif-card<?= $isUnread ? ' is-unread' : ' is-read' ?>" role="listitem">
        <span class="lg-notif-icon lg-notif-icon--lg <?= h($toneClass) ?>" aria-hidden="true">
          <i class="fas <?= h($iconClass) ?>"></i>
        </span>
        <div class="lg-notif-card-main">
          <div class="lg-notif-card-meta">
            <span class="lg-notif-kind"><?= h($kindLabel) ?></span>
            <?php if ($isUnread): ?>
              <span class="lg-notif-state is-unread">Unread</span>
            <?php else: ?>
              <span class="lg-notif-state is-read">Read</span>
            <?php endif; ?>
            <time class="lg-notif-time" datetime="<?= h((string) $item['created_at']) ?>">
              <?= h(notification_time_label((string) $item['created_at'])) ?>
            </time>
          </div>

          <h2 class="lg-notif-card-title"><?= h((string) $item['title']) ?></h2>

          <?php if ($isLongReply): ?>
            <p class="lg-notif-card-preview"><?= h($previewText) ?></p>
            <details class="lg-notif-expand">
              <summary class="lg-notif-expand-toggle">
                <span class="lg-notif-expand-closed">Read full reply</span>
                <span class="lg-notif-expand-open">Hide full reply</span>
                <i class="fas fa-chevron-down" aria-hidden="true"></i>
              </summary>
              <div class="lg-notif-card-body lg-notif-reply-full"><?= h($bodyText) ?></div>
            </details>
          <?php else: ?>
            <div class="lg-notif-card-body"><?= h($bodyText) ?></div>
          <?php endif; ?>

          <div class="lg-notif-card-actions">
            <?php if ($safeTarget !== 'notifications.php'): ?>
              <form method="POST" action="notifications.php" class="lg-notif-inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="open">
                <input type="hidden" name="id" value="<?= $id ?>">
                <button type="submit" class="lg-notif-btn-primary">
                  <span><?= h(notification_open_label($safeTarget)) ?></span>
                  <i class="fas fa-arrow-right" aria-hidden="true"></i>
                </button>
              </form>
              <?php if ($isUnread): ?>
                <form method="POST" action="notifications.php" class="lg-notif-inline-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="read">
                  <input type="hidden" name="id" value="<?= $id ?>">
                  <button type="submit" class="lg-notif-btn-secondary">
                    <i class="fas fa-check" aria-hidden="true"></i>
                    <span>Mark as read</span>
                  </button>
                </form>
              <?php endif; ?>
            <?php elseif ($isUnread): ?>
              <form method="POST" action="notifications.php" class="lg-notif-inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="read">
                <input type="hidden" name="id" value="<?= $id ?>">
                <button type="submit" class="lg-notif-btn-primary">
                  <i class="fas fa-check" aria-hidden="true"></i>
                  <span>Mark as read</span>
                </button>
              </form>
            <?php else: ?>
              <span class="lg-notif-read-stamp">
                <i class="fas fa-check-double" aria-hidden="true"></i>
                Read <?= h(notification_time_label((string) $item['read_at'])) ?>
              </span>
            <?php endif; ?>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
    <?php
    return trim((string) ob_get_clean());
}
