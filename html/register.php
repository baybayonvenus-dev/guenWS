<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_layout.php';

$next = safe_next(input_str($_GET, 'next') ?: input_str($_POST, 'next'), 'my-bookings.php');
if (current_guest() !== null) {
    redirect($next);
}
$errors = [];
$old = ['name' => '', 'email' => '', 'phone' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $old = ['name' => input_str($_POST, 'name'), 'email' => strtolower(input_str($_POST, 'email')), 'phone' => input_str($_POST, 'phone')];
    $in = $old + ['password' => is_string($_POST['password'] ?? null) ? $_POST['password'] : '',
        'password_confirm' => is_string($_POST['password_confirm'] ?? null) ? $_POST['password_confirm'] : ''];
    $errors = register_errors($in);
    if ($errors === []) {
        $saved = save_unverified_guest($in);
        if ($saved['error'] !== null) {
            $errors['email'] = $saved['error'];
        } else {
            start_code_flow(find_guest((int) $saved['id']), 'verify', $next);
        }
    }
}
$bad = static fn(string $k): string => isset($errors[$k]) ? 'border-red-400" aria-invalid="true" aria-describedby="err-' . $k : 'border-gray-200';

auth_page_start('Create account');
?>
          <h1 class="serif text-3xl font-bold text-gray-900">Create your account</h1>
          <p class="mt-2 text-gray-500">Book stays, follow every request, and keep your details ready for next time.</p>
          <form method="POST" action="register.php" class="mt-7 space-y-4" novalidate data-busy>
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= h($next) ?>">
            <div>
              <label for="name" class="<?= AUTH_LABEL ?>">Full name</label>
              <input id="name" name="name" type="text" required maxlength="100" autocomplete="name" placeholder="Juan Dela Cruz" value="<?= h($old['name']) ?>" class="<?= AUTH_INPUT ?> <?= $bad('name') ?>">
              <?= auth_field_error($errors, 'name') ?>
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
              <div>
                <label for="email" class="<?= AUTH_LABEL ?>">Email</label>
                <input id="email" name="email" type="email" required maxlength="150" autocomplete="email" placeholder="you@example.com" value="<?= h($old['email']) ?>" class="<?= AUTH_INPUT ?> <?= $bad('email') ?>">
                <?= auth_field_error($errors, 'email') ?>
              </div>
              <div>
                <label for="phone" class="<?= AUTH_LABEL ?>">Mobile number</label>
                <input id="phone" name="phone" type="tel" required maxlength="20" autocomplete="tel" placeholder="09XX XXX XXXX" value="<?= h($old['phone']) ?>" class="<?= AUTH_INPUT ?> <?= $bad('phone') ?>">
                <?= auth_field_error($errors, 'phone') ?>
              </div>
            </div>
            <p class="text-xs text-gray-500 -mt-1"><i class="fas fa-envelope text-emerald-600 mr-1" aria-hidden="true"></i>We send a 6-digit code to your email to verify it.</p>
            <div class="grid sm:grid-cols-2 gap-4">
              <div>
                <label for="password" class="<?= AUTH_LABEL ?>">Password</label>
                <?= auth_password_input('password', 'At least 8 characters', 'new-password', isset($errors['password'])) ?>
                <?= auth_field_error($errors, 'password') ?>
              </div>
              <div>
                <label for="password_confirm" class="<?= AUTH_LABEL ?>">Confirm password</label>
                <?= auth_password_input('password_confirm', 'Type it again', 'new-password', isset($errors['password_confirm'])) ?>
                <?= auth_field_error($errors, 'password_confirm') ?>
              </div>
            </div>
            <button type="submit" class="<?= AUTH_BUTTON ?>"><i class="fas fa-paper-plane" aria-hidden="true"></i> Create account</button>
          </form>
          <p class="mt-6 text-center text-sm text-gray-500">Have an account? <a href="login.php?next=<?= h(rawurlencode($next)) ?>" class="font-bold text-emerald-700 hover:underline">Sign in</a></p>
<?php auth_page_end();
