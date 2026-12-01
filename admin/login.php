<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

start_session();
if (!empty($_SESSION['admin_id'])) {
    redirect('dashboard.php');
}

$error = null;
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if ($username === '' || $password === '') {
        $error = 'Enter both email and password.';
    } else {
        $result = check_admin_login($username, $password, date('Y-m-d H:i:s'));
        if (isset($result['admin'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int) $result['admin']['id'];
            redirect('dashboard.php');
        }
        $error = $result['error'];
    }
}
$flash = take_flash();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Admin Login · Lagalag Mountain Resort</title>
  <link rel="icon" type="image/svg+xml" href="../images/logo-mark.svg">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="assets/admin.css">
</head>
<body class="admin-login-page">
  <main class="login-shell">
    <div class="login-card">
      <div class="login-brand">
        <img src="../images/logo-full.webp" alt="Lagalag Mountain Resort">
      </div>
      <h1>Admin sign in</h1>
      <p class="login-copy">Manage reservations, rooms and cottages, gallery photos and guest messages.</p>

      <?php if ($error !== null): ?>
      <div class="alert alert-error" role="alert"><i class="fas fa-circle-exclamation" aria-hidden="true"></i> <?= h($error) ?></div>
      <?php elseif ($flash !== null): ?>
      <div class="alert <?= $flash['type'] === 'success' ? 'alert-success' : 'alert-error' ?>" role="status"><i class="fas fa-circle-info" aria-hidden="true"></i> <?= h($flash['msg']) ?></div>
      <?php endif; ?>

      <form class="login-form" method="POST" action="login.php">
        <?= csrf_field() ?>
        <label for="username">Email or username</label>
        <div class="field-wrap">
          <i class="fas fa-user" aria-hidden="true"></i>
          <input type="text" id="username" name="username" autocomplete="username" required value="<?= h($username) ?>" autofocus>
        </div>
        <label for="password">Password</label>
        <div class="field-wrap">
          <i class="fas fa-lock" aria-hidden="true"></i>
          <input type="password" id="password" name="password" autocomplete="current-password" required>
          <button type="button" class="password-toggle" aria-label="Show password" onclick="const p=document.getElementById('password');const show=p.type==='password';p.type=show?'text':'password';this.setAttribute('aria-label',show?'Hide password':'Show password');this.firstElementChild.className=show?'fas fa-eye-slash':'fas fa-eye';"><i class="fas fa-eye" aria-hidden="true"></i></button>
        </div>
        <button type="submit" class="btn-solid btn-large" style="margin-top:8px;width:100%"><i class="fas fa-right-to-bracket" aria-hidden="true"></i> Sign in</button>
      </form>
      <p class="login-copy" style="margin-top:18px"><a href="../index.html" style="color:var(--brand-700);font-weight:700"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back to website</a></p>
    </div>
  </main>
</body>
</html>
