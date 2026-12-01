<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}
csrf_check();
$_SESSION = [];
session_destroy();
start_session();
session_regenerate_id(true);
flash('success', 'You were logged out.');
redirect('login.php');
