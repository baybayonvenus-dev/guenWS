<?php
declare(strict_types=1);

require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/message_replies.php';

$admin = require_admin();

$replyErrors = [];
$replyDraft = null;
$replyToken = '';
$replyOpenOnLoad = false;
$replySendPending = false;
$postOpenId = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = input_str($_POST, 'action');
    $postId = (int) ($_POST['id'] ?? 0);
    if ($action === 'delete') {
        delete_message($postId);
        flash('success', 'Message deleted.');
        redirect('messages.php');
    } elseif ($action === 'unread') {
        if (mark_message_unread($postId)) {
            flash('success', 'Message marked as unread.');
        } else {
            flash('error', 'Message not found.');
        }
        redirect('messages.php');
    } elseif ($action === 'reply') {
        $target = $postId > 0 ? db_one('SELECT * FROM messages WHERE id = ?', 'i', [$postId]) : null;
        if ($target === null) {
            flash('error', 'Message not found.');
            redirect('messages.php');
        }
        $result = send_message_reply($postId, (int) $admin['id'], $_POST);
        if ($result['errors'] === []) {
            if ((int) $target['is_read'] === 0) {
                db_run('UPDATE messages SET is_read = 1 WHERE id = ?', 'i', [$postId]);
            }
            if ($result['status'] === 'sent') {
                flash('success', 'Reply sent via email to ' . $target['email'] . '.');
            } else {
                flash('success', 'Saved in demo outbox (storage/mail-outbox.log) — no email delivery occurred.');
            }
            redirect('messages.php?id=' . $postId);
        }
        $postOpenId = $postId;
        $replyErrors = $result['errors'];
        $replyDraft = [
            'subject' => input_str($_POST, 'subject'),
            'body' => str_replace(["\r\n", "\r"], "\n", input_str($_POST, 'body')),
        ];
        $submittedToken = input_str($_POST, 'request_token');
        $canKeepToken = $result['reply_id'] === null
            && preg_match('/^[a-f0-9]{64}$/', $submittedToken) === 1
            && db_one('SELECT id FROM message_replies WHERE request_token = ?', 's', [$submittedToken]) === null;
        $replySendPending = $result['status'] === 'sending';
        $replyToken = ($canKeepToken || $replySendPending) ? $submittedToken : bin2hex(random_bytes(32));
        $replyOpenOnLoad = true;
    } else {
        redirect('messages.php');
    }
}

$openId = $postOpenId > 0 ? $postOpenId : (int) ($_GET['id'] ?? 0);
$open = $openId > 0 ? open_message($openId) : null;
if ($openId > 0 && $open === null) {
    flash('error', 'Message not found.');
    redirect('messages.php');
}
$replies = $open !== null ? list_message_replies($openId) : [];
$replyCount = count($replies);
if ($open !== null) {
    if ($replyDraft === null) {
        $replyDraft = [
            'subject' => 'Re: your message to Lagalag Mountain Resort',
            'body' => '',
        ];
    }
    if ($replyToken === '') {
        $replyToken = bin2hex(random_bytes(32));
    }
    if (!$replyOpenOnLoad && (($_GET['reply'] ?? '') === '1')) {
        $replyOpenOnLoad = true;
    }
}
$messages = list_messages();
$unreadCount = count(array_filter($messages, static fn(array $m): bool => (int) $m['is_read'] === 0));
$totalCount = count($messages);
$todayYmd = date('Y-m-d');
$currentYear = date('Y');

/** Build up to two Unicode-safe uppercase initials from a sender name. */
function message_sender_initials(?string $name): string
{
    $clean = trim((string) $name);
    if ($clean === '') {
        return '?';
    }
    $pattern = mb_check_encoding($clean, 'UTF-8') ? '/\s+/u' : '/\s+/';
    $words = preg_split($pattern, $clean, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($words) || $words === []) {
        return '?';
    }
    $initials = '';
    foreach (array_slice($words, 0, 2) as $word) {
        $initials .= mb_substr($word, 0, 1, 'UTF-8');
    }
    $initials = mb_strtoupper($initials, 'UTF-8');
    return $initials !== '' ? $initials : '?';
}

/** Compact app-style timestamp for inbox list items. */
function message_list_time(string $createdAt, string $todayYmd, string $currentYear): string
{
    $ts = strtotime($createdAt);
    if ($ts === false) {
        return $createdAt;
    }
    if (date('Y-m-d', $ts) === $todayYmd) {
        return date('g:i A', $ts);
    }
    if (date('Y', $ts) === $currentYear) {
        return date('M j', $ts);
    }
    return date('M j, Y', $ts);
}

/** Status pill presentation for outbound message replies. */
function message_reply_status_meta(string $status): array
{
    $map = [
        'sent' => ['pill-success', 'fa-circle-check', 'Sent by email'],
        'demo' => ['pill-info', 'fa-flask', 'Demo (not emailed)'],
        'failed' => ['pill-danger', 'fa-circle-exclamation', 'Could not send'],
        'sending' => ['pill-warning', 'fa-spinner', 'Sending'],
    ];
    return $map[$status] ?? ['pill-neutral', 'fa-circle-question', ucfirst($status)];
}

$headBadge = '';
if ($totalCount > 0) {
    $headBadge = $unreadCount > 0
        ? '<span class="pill pill-info adm-count-tabular"><i class="fas fa-circle-dot" aria-hidden="true"></i> ' . $unreadCount . ' unread</span>'
        : '<span class="pill pill-neutral adm-count-tabular"><i class="fas fa-check-double" aria-hidden="true"></i> All read</span>';
}

admin_page_start('Messages', 'messages', $admin);
admin_page_head('fa-envelope', 'Messages', 'Questions sent through the contact form', $headBadge);
?>
<div class="adm-messages">
<?php if ($messages === []): ?>
  <section class="panel-card">
    <?php admin_empty('fa-envelope-open', 'No messages yet.', 'Messages sent through the contact form will appear here.'); ?>
  </section>
<?php else: ?>
  <div class="adm-msg-shell<?= $open !== null ? ' has-open-msg' : '' ?>">
    <aside class="adm-msg-sidebar" aria-label="Message inbox">
      <div class="adm-msg-sidebar-head">
        <div class="adm-msg-sidebar-top">
          <h2><i class="fas fa-inbox" aria-hidden="true"></i> Inbox</h2>
          <span class="pill pill-neutral adm-count-tabular" id="messages-visible-count" data-total="<?= $totalCount ?>">
            <?= $totalCount ?> <?= $totalCount === 1 ? 'message' : 'messages' ?>
          </span>
        </div>

        <div class="adm-search-input adm-msg-search">
          <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
          <label class="sr-only" for="messages-search">Search messages</label>
          <input id="messages-search" type="search" placeholder="Search sender, email, or message...">
        </div>

        <div class="adm-status-chips adm-msg-filters" role="group" aria-label="Filter messages">
          <button type="button" class="adm-status-chip active" data-msg-filter="all" aria-pressed="true">
            <span>All</span>
            <span class="adm-chip-count adm-count-tabular"><?= $totalCount ?></span>
          </button>
          <button type="button" class="adm-status-chip" data-msg-filter="unread" aria-pressed="false">
            <span>Unread</span>
            <span class="adm-chip-count adm-count-tabular"><?= $unreadCount ?></span>
          </button>
        </div>
      </div>

      <ul class="adm-msg-list" data-message-list>
        <?php foreach ($messages as $m):
            $id = (int) $m['id'];
            $unread = (int) $m['is_read'] === 0;
            $isActive = $open !== null && $id === $openId;
            $itemClasses = trim('adm-msg-item' . ($unread ? ' is-unread' : '') . ($isActive ? ' is-active-msg' : ''));
            $searchHaystack = mb_strtolower(trim($m['name'] . ' ' . $m['email'] . ' ' . ($m['phone'] ?? '') . ' ' . $m['message']), 'UTF-8');
        ?>
        <li data-msg-item data-read="<?= $unread ? '0' : '1' ?>" data-search="<?= h($searchHaystack) ?>">
          <a class="<?= h($itemClasses) ?>" href="messages.php?id=<?= $id ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
            <span class="adm-avatar-sm adm-msg-avatar" aria-hidden="true" data-sender-avatar><?= h(message_sender_initials($m['name'])) ?></span>
            <div class="adm-msg-item-body">
              <div class="adm-msg-item-top">
                <strong class="adm-msg-sender">
                  <?php if ($unread): ?><span class="adm-msg-dot" aria-hidden="true"></span><?php endif; ?>
                  <span><?= h($m['name']) ?></span>
                </strong>
                <time class="adm-msg-time adm-date-tabular" datetime="<?= h($m['created_at']) ?>" title="<?= h(date('M j, Y g:i A', strtotime($m['created_at']))) ?>">
                  <?= h(message_list_time($m['created_at'], $todayYmd, $currentYear)) ?>
                </time>
              </div>
              <div class="adm-msg-email-line">
                <span><?= h($m['email']) ?></span>
                <?php if ($unread): ?><span class="adm-msg-new-tag">New</span><?php endif; ?>
              </div>
              <p class="adm-msg-preview"><?= h(mb_strimwidth((string) preg_replace('/\s+/', ' ', trim((string) $m['message'])), 0, 110, '…')) ?></p>
            </div>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>

      <div class="adm-msg-filter-empty" id="messages-filter-empty" hidden>
        <?php admin_empty(
            'fa-filter-circle-xmark',
            'No messages match this view.',
            'Try clearing your search or switching back to all messages.',
            '<button type="button" class="btn-outline btn-mini" id="messages-filter-reset"><i class="fas fa-rotate-left" aria-hidden="true"></i> Show all messages</button>'
        ); ?>
      </div>
    </aside>

    <section class="adm-msg-reader<?= $open === null ? ' is-empty-state' : '' ?>" aria-label="Message reader">
      <?php if ($open === null): ?>
        <div class="adm-msg-empty-reader" data-msg-empty-reader>
          <span class="adm-msg-empty-badge"><i class="fas fa-envelope-open-text" aria-hidden="true"></i></span>
          <h2>Select a message to read</h2>
          <p>Pick a guest inquiry from your inbox to view contact details, copy their email or phone, or reply.</p>
          <span class="pill <?= $unreadCount > 0 ? 'pill-info' : 'pill-neutral' ?> adm-count-tabular">
            <i class="fas <?= $unreadCount > 0 ? 'fa-envelope' : 'fa-circle-check' ?>" aria-hidden="true"></i>
            <?= $unreadCount > 0 ? $unreadCount . ' unread awaiting review' : 'All messages read' ?>
          </span>
        </div>
      <?php else:
          $hasPhone = $open['phone'] !== null && trim((string) $open['phone']) !== '';
      ?>
        <header class="adm-msg-reader-head">
          <div class="adm-msg-reader-top">
            <a class="btn-outline btn-mini adm-msg-back" href="messages.php">
              <i class="fas fa-arrow-left" aria-hidden="true"></i>
              <span>Inbox</span>
            </a>

            <div class="adm-msg-sender-hero">
              <span class="adm-avatar-lg" aria-hidden="true" data-sender-avatar><?= h(message_sender_initials($open['name'])) ?></span>
              <div class="adm-msg-sender-meta">
                <div class="adm-msg-sender-title">
                  <h2><?= h($open['name']) ?></h2>
                  <span class="pill pill-neutral"><i class="fas fa-paper-plane" aria-hidden="true"></i> Contact form</span>
                </div>
                <p class="adm-msg-received adm-date-tabular">
                  <i class="fas fa-clock" aria-hidden="true"></i>
                  <span>Received <?= h(date('M j, Y · g:i A', strtotime($open['created_at']))) ?></span>
                </p>
              </div>
            </div>

            <div class="adm-msg-reader-tools">
              <form method="POST" action="messages.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="unread">
                <input type="hidden" name="id" value="<?= (int) $open['id'] ?>">
                <button type="submit" class="btn-outline btn-mini">
                  <i class="fas fa-envelope" aria-hidden="true"></i>
                  <span>Mark as unread</span>
                </button>
              </form>
              <form method="POST" action="messages.php" data-confirm-title="Delete this message?" data-confirm="This message from <?= h($open['name']) ?> and any reply history will be permanently removed from your inbox.">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int) $open['id'] ?>">
                <button type="submit" class="btn-outline btn-mini adm-btn-warn">
                  <i class="fas fa-trash-can" aria-hidden="true"></i>
                  <span>Delete</span>
                </button>
              </form>
            </div>
          </div>

          <div class="adm-msg-contact-bar">
            <div class="adm-msg-contact-chip">
              <span class="adm-msg-contact-icon"><i class="fas fa-at" aria-hidden="true"></i></span>
              <div class="adm-msg-contact-info">
                <span class="adm-msg-contact-label">Email</span>
                <a class="adm-inline-link" href="mailto:<?= h($open['email']) ?>"><?= h($open['email']) ?></a>
              </div>
              <button type="button" class="adm-copy-btn" data-copy-text="<?= h($open['email']) ?>" data-copy-label="Copy" aria-label="Copy email address">
                <i class="fas fa-copy" aria-hidden="true"></i>
                <span>Copy</span>
              </button>
            </div>

            <div class="adm-msg-contact-chip<?= !$hasPhone ? ' is-muted' : '' ?>">
              <span class="adm-msg-contact-icon"><i class="fas fa-phone" aria-hidden="true"></i></span>
              <div class="adm-msg-contact-info">
                <span class="adm-msg-contact-label">Phone</span>
                <?php if ($hasPhone): ?>
                  <a class="adm-inline-link" href="tel:<?= h(preg_replace('/\s+/', '', (string) $open['phone'])) ?>"><?= h($open['phone']) ?></a>
                <?php else: ?>
                  <span class="adm-muted">Not provided</span>
                <?php endif; ?>
              </div>
              <?php if ($hasPhone): ?>
                <button type="button" class="adm-copy-btn" data-copy-text="<?= h($open['phone']) ?>" data-copy-label="Copy" aria-label="Copy phone number">
                  <i class="fas fa-copy" aria-hidden="true"></i>
                  <span>Copy</span>
                </button>
              <?php endif; ?>
            </div>
          </div>
        </header>

        <div class="adm-msg-thread">
          <article class="adm-msg-bubble">
            <div class="adm-msg-bubble-head">
              <span><i class="fas fa-message" aria-hidden="true"></i> Guest message</span>
            </div>
            <div class="adm-msg-body"><?= h($open['message']) ?></div>
          </article>

          <?php if ($replies !== []): ?>
            <div class="adm-msg-replies" aria-label="Reply history">
              <?php foreach ($replies as $reply):
                  [$statusClass, $statusIcon, $statusLabel] = message_reply_status_meta((string) $reply['status']);
                  $replyTimeRaw = ($reply['status'] === 'sent' && !empty($reply['sent_at']))
                      ? (string) $reply['sent_at']
                      : (string) $reply['created_at'];
                  $replyTs = strtotime($replyTimeRaw);
                  $replyTimeLabel = $replyTs !== false ? date('M j, Y · g:i A', $replyTs) : $replyTimeRaw;
              ?>
                <article class="adm-msg-bubble adm-msg-reply-bubble is-status-<?= h((string) $reply['status']) ?>">
                  <div class="adm-msg-bubble-head">
                    <div class="adm-msg-reply-who">
                      <span><i class="fas fa-reply" aria-hidden="true"></i> <?= h((string) $reply['admin_name']) ?></span>
                      <time class="adm-msg-reply-time adm-date-tabular" datetime="<?= h($replyTimeRaw) ?>"><?= h($replyTimeLabel) ?></time>
                    </div>
                    <span class="pill <?= h($statusClass) ?>">
                      <i class="fas <?= h($statusIcon) ?>" aria-hidden="true"></i>
                      <span><?= h($statusLabel) ?></span>
                    </span>
                  </div>
                  <div class="adm-msg-reply-subject">
                    <span class="adm-msg-reply-subject-label">Subject:</span>
                    <strong><?= h((string) $reply['subject']) ?></strong>
                  </div>
                  <div class="adm-msg-body"><?= h((string) $reply['body']) ?></div>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <footer class="adm-msg-dock">
          <div class="adm-msg-reply-group">
            <a class="btn-solid" href="messages.php?id=<?= (int) $open['id'] ?>&reply=1" data-modal-open="message-reply-modal">
              <i class="fas fa-reply" aria-hidden="true"></i>
              <span>Reply by email</span>
            </a>
            <span class="adm-reply-hint">
              <?= mail_is_configured()
                  ? 'Sends directly from Lagalag Mountain Resort email'
                  : 'Demo mode: saves replies to local outbox' ?>
            </span>
          </div>
          <?php if ($replyCount > 0): ?>
            <span class="pill pill-neutral adm-count-tabular">
              <i class="fas fa-clock-rotate-left" aria-hidden="true"></i>
              <?= $replyCount ?> <?= $replyCount === 1 ? 'reply' : 'replies' ?>
            </span>
          <?php endif; ?>
        </footer>
      <?php endif; ?>
    </section>
  </div>
<?php endif; ?>

<?php if ($open !== null):
    $mailConfigured = mail_is_configured();
    $generalReplyError = $replyErrors['reply'] ?? $replyErrors['request_token'] ?? null;
?>
  <div id="message-reply-modal" class="adm-modal<?= $replyOpenOnLoad ? ' is-open' : '' ?>" role="dialog" aria-modal="true" aria-labelledby="message-reply-title" data-modal-clean-url="messages.php?id=<?= (int) $open['id'] ?>"<?= $replyOpenOnLoad ? '' : ' hidden' ?>>
    <a href="messages.php?id=<?= (int) $open['id'] ?>" class="adm-modal-backdrop" tabindex="-1" aria-hidden="true" data-modal-close></a>
    <div class="adm-modal-card adm-reply-modal-card">
      <header class="adm-modal-head">
        <div class="adm-modal-title-group">
          <span class="adm-modal-icon"><i class="fas fa-paper-plane" aria-hidden="true"></i></span>
          <div>
            <h2 id="message-reply-title">Reply to <?= h($open['name']) ?></h2>
            <p class="adm-modal-sub">
              <?= $mailConfigured
                  ? 'Sent from the configured Lagalag Mountain Resort email account.'
                  : 'Demo mode: saves to the local mail outbox without sending real email.' ?>
            </p>
          </div>
        </div>
        <a href="messages.php?id=<?= (int) $open['id'] ?>" class="adm-modal-close" data-modal-close aria-label="Close reply dialog"><i class="fas fa-xmark" aria-hidden="true"></i></a>
      </header>
      <div class="adm-modal-body">
        <?php if ($generalReplyError !== null): ?>
          <div class="alert alert-error" id="err-reply-general" role="alert"><i class="fas fa-circle-exclamation" aria-hidden="true"></i><span><?= h($generalReplyError) ?></span></div>
        <?php elseif ($replyErrors !== []): ?>
          <div class="alert alert-error" id="err-reply-general" role="alert"><i class="fas fa-circle-exclamation" aria-hidden="true"></i><span>Please fix the highlighted fields before sending.</span></div>
        <?php endif; ?>

        <div class="adm-reply-recipient">
          <div class="adm-reply-recipient-meta">
            <span class="adm-reply-to-label">To</span>
            <strong><?= h($open['name']) ?></strong>
            <span class="adm-reply-recipient-email">&lt;<?= h($open['email']) ?>&gt;</span>
          </div>
          <span class="pill pill-neutral"><i class="fas fa-lock" aria-hidden="true"></i> Saved sender</span>
        </div>

        <form method="POST" action="messages.php" class="adm-reply-form" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="reply">
          <input type="hidden" name="id" value="<?= (int) $open['id'] ?>">
          <input type="hidden" name="request_token" value="<?= h($replyToken) ?>">

          <div class="adm-field<?= isset($replyErrors['subject']) ? ' has-error' : '' ?>">
            <label for="reply-subject"><i class="fas fa-heading" aria-hidden="true"></i> Subject</label>
            <input id="reply-subject" name="subject" type="text" maxlength="160" required value="<?= h($replyDraft['subject']) ?>"<?= isset($replyErrors['subject']) ? ' aria-invalid="true" aria-describedby="err-reply-subject"' : '' ?>>
            <?php if (isset($replyErrors['subject'])): ?>
              <p class="adm-field-error" id="err-reply-subject"><i class="fas fa-circle-exclamation" aria-hidden="true"></i> <?= h($replyErrors['subject']) ?></p>
            <?php endif; ?>
          </div>

          <div class="adm-field<?= isset($replyErrors['body']) ? ' has-error' : '' ?>">
            <label for="reply-body"><i class="fas fa-pen-to-square" aria-hidden="true"></i> Message</label>
            <textarea id="reply-body" name="body" rows="7" maxlength="5000" required placeholder="Write your reply to <?= h($open['name']) ?>..."<?= isset($replyErrors['body']) ? ' aria-invalid="true" aria-describedby="err-reply-body"' : '' ?>><?= h($replyDraft['body']) ?></textarea>
            <?php if (isset($replyErrors['body'])): ?>
              <p class="adm-field-error" id="err-reply-body"><i class="fas fa-circle-exclamation" aria-hidden="true"></i> <?= h($replyErrors['body']) ?></p>
            <?php endif; ?>
          </div>

          <div class="adm-modal-foot">
            <span class="adm-modal-hint">
              <i class="fas <?= $mailConfigured ? 'fa-shield-halved' : 'fa-flask' ?>" aria-hidden="true"></i>
              <?= $mailConfigured ? 'Sent from Lagalag Mountain Resort email' : 'Demo mode: saves to local outbox (not emailed)' ?>
            </span>
            <div class="adm-modal-actions">
              <a href="messages.php?id=<?= (int) $open['id'] ?>" class="btn-outline" data-modal-close><i class="fas fa-xmark" aria-hidden="true"></i> Cancel</a>
              <button type="submit" class="btn-solid"<?= $replySendPending ? ' disabled aria-describedby="err-reply-general"' : '' ?>><i class="fas fa-paper-plane" aria-hidden="true"></i> Send reply</button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>
<?php endif; ?>

  <div id="adm-confirm-modal" class="adm-modal adm-confirm-modal" role="alertdialog" aria-modal="true" aria-labelledby="adm-confirm-title" aria-describedby="adm-confirm-message" hidden>
    <div class="adm-modal-backdrop" data-modal-close></div>
    <div class="adm-modal-card adm-confirm-card">
      <span class="adm-confirm-icon"><i class="fas fa-trash-can" aria-hidden="true"></i></span>
      <h2 id="adm-confirm-title">Delete this message?</h2>
      <p id="adm-confirm-message">This message and any reply history will be permanently removed from your inbox.</p>
      <div class="adm-confirm-actions">
        <button type="button" class="btn-outline" data-modal-close><i class="fas fa-xmark" aria-hidden="true"></i> Cancel</button>
        <button type="button" class="btn-solid adm-btn-danger" id="adm-confirm-accept"><i class="fas fa-trash-can" aria-hidden="true"></i> Delete message</button>
      </div>
    </div>
  </div>
</div>
<?php admin_page_end();
