<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_layout.php';

start_session();
$pending = $_SESSION['pending_code'] ?? null;
if (!is_array($pending) || $pending['purpose'] !== 'reset') {
    redirect('forgot.php');
}
$guest = (int) $pending['guest_id'] > 0 ? find_guest((int) $pending['guest_id']) : null;
$shownEmail = $guest !== null ? mask_email($guest['email']) : mask_email((string) ($pending['email'] ?? ''));

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (input_str($_POST, 'action') === 'resend') {
        if ($guest === null) {
            flash('success', 'If an account uses that email, we sent it a new code.');
        } elseif (($wait = code_wait((int) $guest['id'])) > 0) {
            flash('error', "Wait {$wait} seconds before asking for a new code.");
        } elseif (send_code_email($guest, issue_code((int) $guest['id'], 'reset'), 'reset')) {
            flash('success', mail_is_configured() ? 'New code sent to ' . mask_email($guest['email']) . '.' : 'Demo mode: the new code was saved to storage/mail-outbox.log.');
        } else {
            flash('error', 'We could not send the email. Try again in a minute.');
        }
        redirect('reset.php');
    }
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (strlen($password) < 8) {
        $errors['password'] = 'Use at least 8 characters for the password.';
    } elseif ($password !== ($_POST['password_confirm'] ?? null)) {
        $errors['password_confirm'] = 'The passwords do not match.';
    } else {
        $codeError = $guest === null ? 'Wrong code. Check your email and try again.'
            : check_code((int) $guest['id'], (string) preg_replace('/\D/', '', input_str($_POST, 'code')), 'reset');
        if ($codeError === '') {
            set_guest_password((int) $guest['id'], $password);
            login_guest((int) $guest['id']);
            flash('success', 'Password changed. You are signed in.');
            redirect($pending['next']);
        }
        $errors['code'] = $codeError;
    }
}

auth_page_start('Reset password', 'forgot.php');
?>
          <span class="w-14 h-14 rounded-2xl bg-emerald-50 text-emerald-700 grid place-items-center text-2xl mb-5"><i class="fas fa-lock-open" aria-hidden="true"></i></span>
          <h1 class="serif text-3xl font-bold text-gray-900">Choose a new password</h1>
          <p class="mt-2 text-gray-500">Enter the 6-digit code sent to <strong class="text-gray-900"><?= h($shownEmail) ?></strong>, then your new password.</p>
          <form method="POST" action="reset.php" class="mt-7 space-y-4" novalidate data-busy>
            <?= csrf_field() ?>
            <div>
              <label for="code" class="<?= AUTH_LABEL ?>">Code from your email</label>
              <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="\d{6}" maxlength="6" placeholder="000000" required autofocus data-otp
                class="otp-input <?= AUTH_INPUT ?> <?= isset($errors['code']) ? 'border-red-400' : 'border-gray-200' ?> text-center text-3xl font-bold min-h-[64px]">
              <?= auth_field_error($errors, 'code') ?>
            </div>
            <div>
              <label for="password" class="<?= AUTH_LABEL ?>">New password</label>
              <?= auth_password_input('password', 'At least 8 characters', 'new-password', isset($errors['password'])) ?>
              <?= auth_field_error($errors, 'password') ?>
            </div>
            <div>
              <label for="password_confirm" class="<?= AUTH_LABEL ?>">Confirm new password</label>
              <?= auth_password_input('password_confirm', 'Type it again', 'new-password', isset($errors['password_confirm'])) ?>
              <?= auth_field_error($errors, 'password_confirm') ?>
            </div>
            <button type="submit" class="<?= AUTH_BUTTON ?>"><i class="fas fa-check" aria-hidden="true"></i> Save new password</button>
          </form>
          <form method="POST" action="reset.php" class="mt-5 text-center"><?= csrf_field() ?><input type="hidden" name="action" value="resend">
            <button type="submit" class="min-h-[44px] inline-flex items-center gap-2 text-sm font-bold text-emerald-700 hover:underline disabled:text-gray-400" data-countdown="<?= $guest !== null ? code_wait((int) $guest['id']) : 0 ?>"><i class="fas fa-rotate-right" aria-hidden="true"></i><span>Send new code</span></button></form>
<?php auth_page_end();
