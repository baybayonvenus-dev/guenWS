<?php
declare(strict_types=1);

require_once __DIR__ . '/_layout.php';

$admin = require_admin();
$profileError = null;
$passwordError = null;
$form = ['display_name' => $admin['display_name'], 'username' => $admin['username']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = input_str($_POST, 'action');
    if ($action === 'profile') {
        $form = ['display_name' => input_str($_POST, 'display_name'), 'username' => input_str($_POST, 'username')];
        $profileError = update_admin_profile((int) $admin['id'], $form['display_name'], $form['username']);
        if ($profileError === null) {
            flash('success', 'Profile saved.');
            redirect('settings.php');
        }
    } elseif ($action === 'password') {
        $new = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        if ($new !== ($_POST['confirm_password'] ?? null)) {
            $passwordError = 'The new passwords do not match.';
        } else {
            $passwordError = change_admin_password((int) $admin['id'], is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '', $new);
            if ($passwordError === null) {
                session_regenerate_id(true);
                flash('success', 'Password changed.');
                redirect('settings.php');
            }
        }
    }
}

$initials = strtoupper(implode('', array_map(static fn(string $w): string => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($admin['display_name'])), 0, 2))));

admin_page_start('Settings', 'settings', $admin);
admin_page_head('fa-gear', 'Settings', 'Your admin name, sign-in email and password');
?>
<div class="adm-settings">
  <section class="adm-settings-hero">
    <span class="adm-settings-avatar" aria-hidden="true"><?= h($initials) ?></span>
    <div>
      <h2><?= h($admin['display_name']) ?></h2>
      <p><i class="fas fa-envelope" aria-hidden="true"></i> <?= h($admin['username']) ?> · <i class="fas fa-shield-halved" aria-hidden="true"></i> Administrator</p>
    </div>
  </section>

  <div class="adm-settings-grid">
    <section class="panel-card">
      <header class="panel-head"><h2><i class="fas fa-id-card" aria-hidden="true"></i> Profile</h2></header>
      <p class="adm-muted adm-settings-lead">The name shows in the top bar. The email is what you type to sign in.</p>
      <?php if ($profileError !== null): ?><div class="alert alert-error" role="alert"><i class="fas fa-circle-exclamation" aria-hidden="true"></i><span id="err-profile"><?= h($profileError) ?></span></div><?php endif; ?>
      <form method="POST" action="settings.php" class="adm-form-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="profile">
        <div class="adm-field span-all">
          <label for="display_name">Display name</label>
          <input id="display_name" name="display_name" required maxlength="100" value="<?= h($form['display_name']) ?>" autocomplete="name"<?= $profileError !== null ? ' aria-describedby="err-profile"' : '' ?>>
        </div>
        <div class="adm-field span-all">
          <label for="username">Sign-in email</label>
          <input id="username" name="username" type="email" required maxlength="50" value="<?= h($form['username']) ?>" autocomplete="email"<?= $profileError !== null ? ' aria-describedby="err-profile"' : '' ?>>
        </div>
        <div class="span-all"><button type="submit" class="btn-solid"><i class="fas fa-floppy-disk" aria-hidden="true"></i> Save profile</button></div>
      </form>
    </section>

    <section class="panel-card">
      <header class="panel-head"><h2><i class="fas fa-key" aria-hidden="true"></i> Password</h2></header>
      <p class="adm-muted adm-settings-lead">Enter your current password, then the new one twice. At least 8 characters.</p>
      <?php if ($passwordError !== null): ?><div class="alert alert-error" role="alert"><i class="fas fa-circle-exclamation" aria-hidden="true"></i><span id="err-password"><?= h($passwordError) ?></span></div><?php endif; ?>
      <form method="POST" action="settings.php" class="adm-form-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password">
        <div class="adm-field span-all">
          <label for="current_password">Current password</label>
          <input id="current_password" name="current_password" type="password" required autocomplete="current-password"<?= $passwordError !== null ? ' aria-describedby="err-password"' : '' ?>>
        </div>
        <div class="adm-field">
          <label for="new_password">New password</label>
          <input id="new_password" name="new_password" type="password" required minlength="8" autocomplete="new-password">
        </div>
        <div class="adm-field">
          <label for="confirm_password">Confirm new password</label>
          <input id="confirm_password" name="confirm_password" type="password" required minlength="8" autocomplete="new-password">
        </div>
        <div class="span-all"><button type="submit" class="btn-solid"><i class="fas fa-lock" aria-hidden="true"></i> Change password</button></div>
      </form>
    </section>
  </div>
</div>
<?php admin_page_end();
