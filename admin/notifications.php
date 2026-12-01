<?php
declare(strict_types=1);

require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/notification_ui.php';

$admin = require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    handle_notification_post('admin', (int) $admin['id']);
}

admin_page_start('Notifications', 'notifications', $admin);
admin_page_head('fa-bell', 'Notifications', 'New booking requests and contact inquiries');
echo render_notification_center('admin', (int) $admin['id'], 'admin');
admin_page_end();
