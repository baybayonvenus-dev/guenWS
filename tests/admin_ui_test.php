<?php
declare(strict_types=1);

// Render real admin pages in separate processes against disposable test data.
if (($argv[1] ?? '') === '--render') {
    define('LAGALAG_DB', 'lagalag_test');
    define('MAIL_OUTBOX', sys_get_temp_dir() . '/lagalag-ui-render-outbox-' . getmypid() . '.log');
    register_shutdown_function(static function (): void { if (is_file(MAIL_OUTBOX)) @unlink(MAIL_OUTBOX); });
    require __DIR__ . '/../includes/helpers.php';
    start_session();
    $_SESSION['admin_id'] = 1;
    $context = json_decode(base64_decode($argv[3]), true);
    $_SERVER['REQUEST_METHOD'] = isset($context['post']) ? 'POST' : 'GET';
    $_SERVER['CONTENT_LENGTH'] = '0';
    $_GET = $context['get'] ?? [];
    $_POST = $context['post'] ?? [];
    $_FILES = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $_POST['csrf'] = csrf_token();
    }
    require __DIR__ . '/../admin/' . $argv[2];
    exit;
}

require __DIR__ . '/db_bootstrap.php';
create_admin('ui-render-test', 'ui-render-test-password', 'UI Test Admin');
$today = date('Y-m-d');
$start = date('Y-m-d', strtotime('+14 days'));
$end = date('Y-m-d', strtotime('+16 days'));
$booking = ['unit_id' => 1, 'start_date' => $start, 'end_date' => $end, 'adults' => 2, 'kids' => 0,
    'guest_name' => 'UI Test <guest>', 'email' => 'ui-test@example.com', 'phone' => '09123456789', 'notes' => '<script>test</script>'];
$first = create_reservation($booking, $today);
$second = create_reservation($booking, $today);
$firstId = (int) reservation_by_token($first['token'])['id'];
$conflictId = (int) reservation_by_token($second['token'])['id'];
approve_reservation($firstId, 'UI test confirmation');
save_message(['name' => 'UI Test Sender', 'email' => 'ui-sender@example.com', 'phone' => '', 'message' => 'A test message with <b>literal markup</b>.']);
$messageId = (int) list_messages()[0]['id'];

function render_admin_page(string $page, array $context = []): string
{
    $process = proc_open([PHP_BINARY, __FILE__, '--render', $page, base64_encode((string) json_encode($context))],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start the PHP page renderer.');
    }
    fclose($pipes[0]);
    $html = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    if ($exitCode !== 0 || $errors !== '' || preg_match('/\b(?:Warning|Fatal error|Notice):/', $html)) {
        throw new RuntimeException($page . ' failed to render: ' . $errors . strip_tags($html));
    }
    if (strpos($html, '</html>') === false) {
        throw new RuntimeException($page . ' did not render a complete page.');
    }
    return $html;
}

function admin_document(string $html): DOMXPath
{
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    return new DOMXPath($doc);
}

test('all six admin tabs and editor states render with real test records', function () use ($conflictId, $messageId) {
    foreach (['dashboard.php', 'reports.php', 'reservations.php', 'accommodations.php', 'gallery.php', 'messages.php'] as $page) {
        render_admin_page($page);
    }
    render_admin_page('reservation.php', ['get' => ['id' => $conflictId]]);
    render_admin_page('accommodations.php', ['get' => ['edit' => 1]]);
    render_admin_page('messages.php', ['get' => ['id' => $messageId]]);
});

test('conflicting reservation cannot be approved in the rendered decision form', function () use ($conflictId) {
    $xpath = admin_document(render_admin_page('reservation.php', ['get' => ['id' => $conflictId]]));
    eq(1, $xpath->query('//button[@name="action" and @value="approve" and @disabled]')->length);
    eq(0, $xpath->query('//script[text()="test"]')->length);
});

test('gallery validation exposes subtitle and category errors to assistive technology', function () {
    $xpath = admin_document(render_admin_page('gallery.php', ['post' => ['action' => 'upload', 'caption' => 'Valid caption',
        'subtitle' => str_repeat('x', 161), 'category' => 'invalid-category']]));
    $modal = $xpath->query('//*[@id="gallery-upload-modal"]')->item(0);
    eq(true, $modal !== null);
    eq(false, $modal->hasAttribute('hidden'));
    foreach (['subtitle', 'category'] as $field) {
        $control = $xpath->query('//*[@id="' . $field . '"]')->item(0);
        eq('true', $control->getAttribute('aria-invalid'));
        $ids = preg_split('/\s+/', trim($control->getAttribute('aria-describedby')));
        $hasError = false;
        foreach ($ids as $id) {
            if ($id !== '' && $xpath->query('//*[@id="' . $id . '"]')->length === 1) {
                $hasError = $hasError || trim($xpath->query('//*[@id="' . $id . '"]')->item(0)->textContent) !== '';
            }
        }
        eq(true, $hasError);
    }
});

test('gallery renders upload modal closed by default, open on ?upload=1, and shows category filters', function () {
    $closed = admin_document(render_admin_page('gallery.php'));
    $modal = $closed->query('//*[@id="gallery-upload-modal"]')->item(0);
    eq(true, $modal !== null);
    eq(true, $modal->hasAttribute('hidden'));
    eq(true, $closed->query('//*[@data-modal-open="gallery-upload-modal"]')->length >= 1);
    eq(1, $closed->query('//*[@data-gallery-filter="all"]')->length);
    foreach (array_keys(GALLERY_CATEGORIES) as $cat) {
        eq(1, $closed->query('//*[@data-gallery-filter="' . $cat . '"]')->length);
    }

    $opened = admin_document(render_admin_page('gallery.php', ['get' => ['upload' => '1']]));
    $openModal = $opened->query('//*[@id="gallery-upload-modal"]')->item(0);
    eq(true, $openModal !== null);
    eq(false, $openModal->hasAttribute('hidden'));
});

test('accommodation and fee dialogs are closed by default and have working GET entry points', function () {
    $closed = admin_document(render_admin_page('accommodations.php'));
    foreach (['accommodation-modal', 'entrance-fees-modal'] as $id) {
        $modal = $closed->query('//*[@id="' . $id . '"]')->item(0);
        eq(true, $modal !== null);
        eq('dialog', $modal->getAttribute('role'));
        eq(true, $modal->hasAttribute('hidden'));
        eq(true, $closed->query('//*[@data-modal-open="' . $id . '"]')->length >= 1);
    }
    eq(0, $closed->query('//form[input[@name="action" and @value="save"] and not(ancestor::*[@id="accommodation-modal"])]')->length);
    $add = admin_document(render_admin_page('accommodations.php', ['get' => ['add' => '1']]));
    eq(false, $add->query('//*[@id="accommodation-modal"]')->item(0)->hasAttribute('hidden'));
    eq('', $add->query('//*[@id="accommodation-modal"]//input[@name="id"]')->item(0)->getAttribute('value'));
    $edit = admin_document(render_admin_page('accommodations.php', ['get' => ['edit' => '1']]));
    eq(false, $edit->query('//*[@id="accommodation-modal"]')->item(0)->hasAttribute('hidden'));
    eq('1', $edit->query('//*[@id="accommodation-modal"]//input[@name="id"]')->item(0)->getAttribute('value'));
    eq('Wooden Room 1', $edit->query('//input[@name="name"]')->item(0)->getAttribute('value'));
    $fees = admin_document(render_admin_page('accommodations.php', ['get' => ['fees' => '1']]));
    eq(false, $fees->query('//*[@id="entrance-fees-modal"]')->item(0)->hasAttribute('hidden'));
});

test('invalid accommodation rate stays visible in its open dialog with its error', function () {
    $xpath = admin_document(render_admin_page('accommodations.php', ['post' => ['action' => 'save', 'id' => '',
        'name' => 'UI Test Room', 'type' => 'room', 'rate' => '-1', 'capacity' => '2',
        'description' => 'Test description', 'amenities' => '', 'is_active' => '1']]));
    $rate = $xpath->query('//input[@name="rate"]')->item(0);
    eq('true', $rate->getAttribute('aria-invalid'));
    eq(true, in_array('err-rate', preg_split('/\s+/', $rate->getAttribute('aria-describedby')), true));
    eq(1, $xpath->query('//*[@id="err-rate"]')->length);
    $modal = $xpath->query('//*[@id="accommodation-modal"]')->item(0);
    eq(true, $modal !== null);
    eq(false, $modal->hasAttribute('hidden'));
    eq('-1', $rate->getAttribute('value'));
    eq('UI Test Room', $xpath->query('//input[@name="name"]')->item(0)->getAttribute('value'));
});

test('invalid entrance fees reopen the fee dialog and never change saved fees', function () {
    $before = entrance_fees();
    $xpath = admin_document(render_admin_page('accommodations.php', ['post' => [
        'action' => 'fees', 'entrance_adult' => '-1', 'entrance_kid' => '35']]));
    $modal = $xpath->query('//*[@id="entrance-fees-modal"]')->item(0);
    eq(true, $modal !== null);
    eq(false, $modal->hasAttribute('hidden'));
    eq('-1', $xpath->query('//input[@name="entrance_adult"]')->item(0)->getAttribute('value'));
    eq('35', $xpath->query('//input[@name="entrance_kid"]')->item(0)->getAttribute('value'));
    eq(true, $xpath->query('//*[@id="entrance-fees-modal"]//*[@role="alert"]')->length >= 1);
    eq($before, entrance_fees());
});

test('report export opens as a dialog and retains the real CSV endpoint and dates', function () {
    $closed = admin_document(render_admin_page('reports.php'));
    $modal = $closed->query('//*[@id="report-export-modal"]')->item(0);
    eq(true, $modal !== null);
    eq(true, $modal->hasAttribute('hidden'));
    eq(true, $closed->query('//*[@data-modal-open="report-export-modal"]')->length >= 1);
    $opened = admin_document(render_admin_page('reports.php', ['get' => ['export' => '1']]));
    eq(false, $opened->query('//*[@id="report-export-modal"]')->item(0)->hasAttribute('hidden'));
    eq(1, $opened->query('//*[@id="report-export-modal"]//form[@action="export.php" and translate(@method,"GET","get")="get"]')->length);
    eq(date('Y-m-01'), $opened->query('//input[@name="from"]')->item(0)->getAttribute('value'));
    eq(date('Y-m-t'), $opened->query('//input[@name="to"]')->item(0)->getAttribute('value'));
});

test('monthly table footer equals the sum of the twelve displayed months', function () {
    $xpath = admin_document(render_admin_page('reports.php'));
    $table = $xpath->query('//table[.//th[normalize-space(.)="Month"]]')->item(0);
    eq(true, $table !== null);
    $rows = $xpath->query('.//tbody/tr', $table);
    eq(12, $rows->length);
    $sum = [0, 0, 0, 0];
    foreach ($rows as $row) {
        $cells = $xpath->query('./td', $row);
        eq(5, $cells->length);
        for ($i = 0; $i < 4; $i++) {
            $sum[$i] += (int) trim($cells->item($i + 1)->textContent);
        }
    }
    $footer = $xpath->query('.//tfoot/tr/td', $table);
    eq(4, $footer->length);
    eq($sum, array_map(static fn(DOMNode $cell): int => (int) trim($cell->textContent), iterator_to_array($footer)));
});

test('messages show safe initials avatars in both inbox and reader without external avatar requests', function () use ($messageId) {
    $inbox = admin_document(render_admin_page('messages.php'));
    eq(0, $inbox->query('//table')->length);
    $avatars = $inbox->query('//*[@data-message-list]//*[@data-sender-avatar]');
    eq(1, $avatars->length);
    eq('UT', trim($avatars->item(0)->textContent));
    eq('true', $avatars->item(0)->getAttribute('aria-hidden'));
    $reader = admin_document(render_admin_page('messages.php', ['get' => ['id' => $messageId]]));
    eq(true, $reader->query('//*[@aria-label="Message reader"]//*[@data-sender-avatar]')->length >= 1);
    eq(0, $reader->query('//img[contains(@src,"gravatar") or contains(@src,"avatar.")]')->length);
});

test('messages workspace renders filter chips, search input, empty reader state, and reader controls', function () use ($messageId) {
    $inbox = admin_document(render_admin_page('messages.php'));
    eq(1, $inbox->query('//*[@data-msg-filter="all"]')->length);
    eq(1, $inbox->query('//*[@data-msg-filter="unread"]')->length);
    eq(1, $inbox->query('//*[@id="messages-search"]')->length);
    eq(1, $inbox->query('//*[@aria-label="Message reader"]//*[@data-msg-empty-reader]')->length);

    $reader = admin_document(render_admin_page('messages.php', ['get' => ['id' => $messageId]]));
    eq(0, $reader->query('//*[@data-msg-empty-reader]')->length);
    eq(1, $reader->query('//form[.//input[@name="action" and @value="unread"]]')->length);
    eq(1, $reader->query('//form[.//input[@name="action" and @value="delete"]]')->length);
    eq(1, $reader->query('//*[@data-copy-text="ui-sender@example.com"]')->length);

    $modal = $reader->query('//*[@id="adm-confirm-modal"]')->item(0);
    eq(true, $modal !== null);
    eq('alertdialog', $modal->getAttribute('role'));
    eq(true, $modal->hasAttribute('hidden'));
});

test('message reply composer uses stored recipient and retains invalid draft inside its popup', function () use ($messageId) {
    $closed = admin_document(render_admin_page('messages.php', ['get' => ['id' => $messageId]]));
    eq(1, $closed->query('//*[@id="message-reply-modal" and @hidden]')->length);
    eq(1, $closed->query('//*[@data-modal-open="message-reply-modal"]')->length);
    $open = admin_document(render_admin_page('messages.php', ['get' => ['id' => $messageId, 'reply' => '1']]));
    eq(1, $open->query('//*[@id="message-reply-modal" and not(@hidden)]')->length);
    eq(1, $open->query('//*[@id="message-reply-modal"]//form[@method="POST" and @action="messages.php"]')->length);
    eq(1, $open->query('//*[@id="message-reply-modal"]//input[@name="request_token" and string-length(@value)=64]')->length);
    eq(0, $open->query('//*[@id="message-reply-modal"]//input[@name="to" or @name="email"]')->length);
    $invalid = admin_document(render_admin_page('messages.php', ['get' => ['id' => $messageId], 'post' => [
        'action' => 'reply', 'id' => (string) $messageId, 'subject' => '', 'body' => 'Please keep <my draft>',
        'request_token' => str_repeat('a', 64),
    ]]));
    eq(1, $invalid->query('//*[@id="message-reply-modal" and not(@hidden)]')->length);
    eq(1, $invalid->query('//*[@id="err-reply-subject"]')->length);
    eq('Please keep <my draft>', $invalid->query('//textarea[@name="body"]')->item(0)->textContent);
    eq(0, $invalid->query('//my')->length);
});

test('all six admin tabs render cleanly with empty test collections', function () {
    // db_bootstrap.php pins this process and each child to lagalag_test.
    foreach (['reservations', 'messages', 'gallery_photos', 'units'] as $table) {
        db()->query('DELETE FROM ' . $table);
    }
    foreach (['dashboard.php', 'reports.php', 'reservations.php', 'accommodations.php', 'gallery.php', 'messages.php'] as $page) {
        render_admin_page($page);
    }
    render_admin_page('reservations.php', ['get' => ['q' => 'no-match', 'status' => 'pending']]);
});
