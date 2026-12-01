<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_layout.php';

$email = '';
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(input_str($_POST, 'email'));
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $error = 'Enter a valid email address.';
    } else {
        $guest = find_guest_by_email($email);
        $known = $guest !== null && $guest['email_verified_at'] !== null;
        if ($known && code_wait((int) $guest['id']) === 0) {
            send_code_email($guest, issue_code((int) $guest['id'], 'reset'), 'reset');
        }
        // Same answer whether or not the account exists, so this page does not reveal who has an account.
        start_session();
        $_SESSION['pending_code'] = ['guest_id' => $known ? (int) $guest['id'] : 0, 'purpose' => 'reset', 'next' => 'my-bookings.php', 'email' => $email];
        flash('success', mail_is_configured() ? 'If an account uses that email, we sent it a 6-digit code.'
            : 'Demo mode: if an account uses that email, its code was saved to storage/mail-outbox.log.');
        redirect('reset.php');
    }
}

auth_page_start('Forgot password', 'login.php');
?>
          <span class="w-14 h-14 rounded-2xl bg-emerald-50 text-emerald-700 grid place-items-center text-2xl mb-5"><i class="fas fa-key" aria-hidden="true"></i></span>
          <h1 class="serif text-3xl font-bold text-gray-900">Forgot your password?</h1>
          <p class="mt-2 text-gray-500">Enter your account email. We will send a 6-digit code so you can choose a new password.</p>
          <form method="POST" action="forgot.php" class="mt-7 space-y-4" novalidate data-busy>
            <?= csrf_field() ?>
            <div>
              <label for="email" class="<?= AUTH_LABEL ?>">Email</label>
              <input id="email" name="email" type="email" required autocomplete="email" placeholder="you@example.com" value="<?= h($email) ?>" class="<?= AUTH_INPUT ?> <?= $error ? 'border-red-400' : 'border-gray-200' ?>" autofocus>
              <?php if ($error !== null): ?><p class="mt-1.5 text-sm text-red-600"><i class="fas fa-circle-exclamation" aria-hidden="true"></i> <?= h($error) ?></p><?php endif; ?>
            </div>
            <button type="submit" class="<?= AUTH_BUTTON ?>"><i class="fas fa-paper-plane" aria-hidden="true"></i> Send code</button>
          </form>
          <p class="mt-6 text-center text-sm text-gray-500">Remembered it? <a href="login.php" class="font-bold text-emerald-700 hover:underline">Sign in</a></p>
<?php auth_page_end();
