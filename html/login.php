<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_layout.php';

$next = safe_next(input_str($_GET, 'next') ?: input_str($_POST, 'next'), 'my-bookings.php');
if (current_guest() !== null) {
    redirect($next);
}
$error = null;
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(input_str($_POST, 'email'));
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if ($email === '' || $password === '') {
        $error = 'Enter your email and password.';
    } else {
        $result = guest_login($email, $password);
        if (isset($result['unverified'])) {
            start_code_flow($result['unverified'], 'verify', $next); // the email code is needed once
        } elseif (isset($result['guest'])) {
            login_guest((int) $result['guest']['id']);
            flash('success', 'Signed in. Welcome back, ' . explode(' ', $result['guest']['name'])[0] . '!');
            redirect($next);
        }
        $error = $result['error'] ?? 'Wrong email or password.';
    }
}

auth_page_start('Sign in');
?>
          <h1 class="serif text-3xl font-bold text-gray-900">Welcome back</h1>
          <p class="mt-2 text-gray-500">Sign in to book a room or cottage and see your bookings.</p>
          <form method="POST" action="login.php" class="mt-7 space-y-4" novalidate data-busy>
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= h($next) ?>">
            <?php if ($error !== null): ?>
            <div role="alert" data-flash="error" data-msg="<?= h($error) ?>" class="flex items-start gap-2 rounded-xl bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><?= h($error) ?></div>
            <?php endif; ?>
            <div>
              <label for="email" class="<?= AUTH_LABEL ?>">Email</label>
              <input id="email" name="email" type="email" required autocomplete="email" placeholder="you@example.com" value="<?= h($email) ?>" class="<?= AUTH_INPUT ?> border-gray-200" autofocus>
            </div>
            <div>
              <div class="flex items-center justify-between mb-1.5">
                <label for="password" class="text-sm font-semibold text-gray-700">Password</label>
                <a href="forgot.php" class="text-sm font-semibold text-emerald-700 hover:underline">Forgot password?</a>
              </div>
              <?= auth_password_input('password', 'Your password', 'current-password', false) ?>
            </div>
            <button type="submit" class="<?= AUTH_BUTTON ?>"><i class="fas fa-right-to-bracket" aria-hidden="true"></i> Sign in</button>
          </form>
          <div class="my-6 flex items-center gap-3 text-xs uppercase tracking-wider text-gray-400"><span class="flex-1 h-px bg-gray-200"></span>New here?<span class="flex-1 h-px bg-gray-200"></span></div>
          <a href="register.php?next=<?= h(rawurlencode($next)) ?>" class="w-full min-h-[52px] inline-flex items-center justify-center gap-2 rounded-xl border-2 border-emerald-700 text-emerald-800 font-bold hover:bg-emerald-50 transition"><i class="fas fa-user-plus" aria-hidden="true"></i> Create an account</a>
<?php auth_page_end();
