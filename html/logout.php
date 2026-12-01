<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/accounts.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('my-bookings.php');
}
csrf_check();
start_session();
unset($_SESSION['guest_id'], $_SESSION['booking'], $_SESSION['pending_code']);
session_regenerate_id(true);
flash('success', 'You are signed out.');
redirect('login.php');
