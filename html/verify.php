<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_layout.php';

start_session();
$pending = $_SESSION['pending_code'] ?? null;
$guest = is_array($pending) && $pending['purpose'] === 'verify' ? find_guest((int) $pending['guest_id']) : null;
if ($guest === null) {
    unset($_SESSION['pending_code']);
    redirect('login.php');
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = input_str($_POST, 'action');
    if ($action === 'restart') {
        unset($_SESSION['pending_code']);
        redirect('register.php');
    }
    if ($action === 'resend') {
        $wait = code_wait((int) $guest['id']);
        if ($wait > 0) {
            flash('error', "Wait {$wait} seconds before asking for a new code.");
        } elseif (send_code_email($guest, issue_code((int) $guest['id'], 'verify'), 'verify')) {
            flash('success', mail_is_configured() ? 'New code sent to ' . mask_email($guest['email']) . '.' : 'Demo mode: the new code was saved to storage/mail-outbox.log.');
        } else {
            flash('error', 'We could not send the email. Try again in a minute.');
        }
        redirect('verify.php');
    }
    $error = check_code((int) $guest['id'], (string) preg_replace('/\D/', '', input_str($_POST, 'code')), 'verify');
    if ($error === '') {
        $next = $pending['next'];
        login_guest((int) $guest['id']);
        flash('success', 'Email verified. Welcome to Lagalag, ' . explode(' ', $guest['name'])[0] . '!');
        redirect($next); // checked by safe_next() before it was stored
    }
}

auth_page_start('Enter code', 'register.php');
?>
          <span class="w-14 h-14 rounded-2xl bg-emerald-50 text-emerald-700 grid place-items-center text-2xl mb-5"><i class="fas fa-envelope-open-text" aria-hidden="true"></i></span>
          <h1 class="serif text-3xl font-bold text-gray-900">Check your email</h1>
          <p class="mt-2 text-gray-500">Enter the 6-digit code sent to <strong class="text-gray-900"><?= h(mask_email($guest['email'])) ?></strong>.</p>
          <form method="POST" action="verify.php" class="mt-7 space-y-4" data-autosubmit data-busy>
            <?= csrf_field() ?>
            <?php if ($error !== null && $error !== ''): ?>
            <div role="alert" data-flash="error" data-msg="<?= h($error) ?>" class="flex items-start gap-2 rounded-xl bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><?= h($error) ?></div>
            <?php endif; ?>
            <div>
              <label for="code" class="<?= AUTH_LABEL ?>">Verification code</label>
              <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="\d{6}" maxlength="6" placeholder="000000" required autofocus data-otp
                class="otp-input <?= AUTH_INPUT ?> border-gray-200 text-center text-3xl font-bold min-h-[64px]">
              <p class="mt-2 text-xs text-gray-500">Expires in <?= CODE_MINUTES ?> minutes. Check your spam folder if you do not see it.</p>
            </div>
            <button type="submit" class="<?= AUTH_BUTTON ?>"><i class="fas fa-check" aria-hidden="true"></i> Verify email</button>
          </form>
          <div class="mt-6 flex flex-wrap items-center justify-between gap-3 text-sm">
            <form method="POST" action="verify.php"><?= csrf_field() ?><input type="hidden" name="action" value="restart">
              <button type="submit" class="min-h-[44px] text-gray-500 hover:text-emerald-700">Use another email</button></form>
            <form method="POST" action="verify.php"><?= csrf_field() ?><input type="hidden" name="action" value="resend">
              <button type="submit" class="min-h-[44px] inline-flex items-center gap-2 font-bold text-emerald-700 hover:underline disabled:text-gray-400 disabled:no-underline" data-countdown="<?= code_wait((int) $guest['id']) ?>"><i class="fas fa-rotate-right" aria-hidden="true"></i><span>Send new code</span></button></form>
          </div>
<?php auth_page_end();
