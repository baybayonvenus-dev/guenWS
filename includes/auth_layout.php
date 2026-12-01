<?php
declare(strict_types=1);

// Layout for the booker account pages (sign up, code, sign in, password reset): photo panel + form card.
require_once __DIR__ . '/accounts.php';

const AUTH_INPUT = 'w-full min-h-[50px] px-4 py-3 rounded-xl border bg-white text-gray-900 placeholder:text-gray-400 focus:outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-500/15 transition';
const AUTH_LABEL = 'block text-sm font-semibold text-gray-700 mb-1.5';
const AUTH_BUTTON = 'w-full min-h-[52px] inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-700 text-white font-bold tracking-wide hover:bg-emerald-800 active:scale-[0.99] transition shadow-lg shadow-emerald-900/20';

function auth_page_start(string $title, string $back = 'book.php'): void
{
    header('Cache-Control: no-store');
    $flash = take_flash();
    $photo = is_file(__DIR__ . '/../images/page-book.webp') ? '../images/page-book.webp' : '../images/ai-sea-of-clouds.webp';
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= h($title) ?> - Lagalag Mountain Resort</title>
  <link rel="icon" type="image/svg+xml" href="../images/logo-mark.svg">
  <link rel="stylesheet" href="../assets/site.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Inter:wght@400;500;600;700&family=Montserrat:ital,wght@1,800&display=swap" rel="stylesheet">
  <script src="../assets/vendor/sweetalert2.all.min.js" defer></script>
  <script src="../assets/ui.js" defer></script>
  <style>
    body { font-family: 'Inter', sans-serif; }
    .lg-swal-toast { font-family: 'Inter', sans-serif !important; border-radius: 16px !important; box-shadow: 0 18px 40px -12px rgba(6, 78, 59, .35) !important; }
    .lg-swal-toast .swal2-title { font-size: 14px !important; font-weight: 600 !important; color: #064e3b !important; }
    .lg-swal-toast .swal2-timer-progress-bar { background: #10b981 !important; }
    .lg-swal-dialog { font-family: 'Inter', sans-serif !important; border-radius: 24px !important; }
    .lg-swal-dialog .swal2-confirm, .lg-swal-dialog .swal2-cancel { border-radius: 9999px !important; padding: 10px 22px !important; font-weight: 700 !important; }
    .serif { font-family: 'Playfair Display', serif; }
    .logo-word { font-family: 'Montserrat', 'Inter', sans-serif; font-style: italic; font-weight: 800; letter-spacing: -0.01em; }
    .auth-photo { animation: slowZoom 24s ease-in-out infinite alternate; }
    @keyframes slowZoom { from { transform: scale(1); } to { transform: scale(1.08); } }
    .auth-card { animation: rise .6s cubic-bezier(.22, 1, .36, 1) both; }
    @keyframes rise { from { opacity: 0; transform: translateY(18px); } to { opacity: 1; transform: none; } }
    .otp-input { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; letter-spacing: .55em; text-indent: .55em; }
    @media (prefers-reduced-motion: reduce) { .auth-photo, .auth-card { animation: none; } }
  </style>
</head>
<body class="min-h-screen bg-[#f6f4ec] text-gray-800">
  <div class="min-h-screen grid lg:grid-cols-2">
    <aside class="relative hidden lg:block overflow-hidden">
      <img src="<?= h($photo) ?>" alt="" class="auth-photo absolute inset-0 w-full h-full object-cover">
      <div class="absolute inset-0 bg-gradient-to-t from-emerald-950/90 via-emerald-900/40 to-emerald-900/10"></div>
      <div class="relative h-full flex flex-col justify-between p-12 text-white">
        <a href="../index.html" class="inline-flex items-center gap-3 w-fit">
          <img src="../images/logo-mark.svg" alt="" class="w-11 h-11 rounded-xl shadow-lg">
          <span class="leading-none"><span class="logo-word block text-2xl tracking-tight">LAGALAG</span><span class="block text-[10px] uppercase tracking-[0.3em] text-emerald-200 mt-1">Mountain Resort</span></span>
        </a>
        <div class="max-w-md">
          <p class="serif text-4xl font-bold leading-tight">Your mountain escape starts here.</p>
          <p class="mt-4 text-emerald-50/85 leading-relaxed">Create an account to send booking requests, follow their status, and keep every stay in one place.</p>
          <ul class="mt-8 space-y-3 text-sm text-emerald-50/90">
            <li class="flex items-center gap-3"><span class="w-8 h-8 rounded-full bg-white/15 grid place-items-center"><i class="fas fa-envelope-circle-check" aria-hidden="true"></i></span>Verified with a 6-digit email code</li>
            <li class="flex items-center gap-3"><span class="w-8 h-8 rounded-full bg-white/15 grid place-items-center"><i class="fas fa-calendar-check" aria-hidden="true"></i></span>See every booking and its status</li>
            <li class="flex items-center gap-3"><span class="w-8 h-8 rounded-full bg-white/15 grid place-items-center"><i class="fas fa-shield-halved" aria-hidden="true"></i></span>No payment taken online</li>
          </ul>
        </div>
      </div>
    </aside>

    <main class="relative flex flex-col items-center justify-center px-5 py-10 sm:px-10">
      <a href="<?= h($back) ?>" class="absolute top-5 left-5 inline-flex items-center gap-2 min-h-[44px] px-3 text-sm font-semibold text-gray-500 hover:text-emerald-700"><i class="fas fa-arrow-left" aria-hidden="true"></i>Back</a>
      <a href="../index.html" class="lg:hidden inline-flex items-center gap-3 mb-8">
        <img src="../images/logo-mark.svg" alt="" class="w-10 h-10 rounded-xl shadow">
        <span class="leading-none"><span class="logo-word block text-xl tracking-tight text-emerald-900">LAGALAG</span><span class="block text-[9px] uppercase tracking-[0.3em] text-emerald-700 mt-1">Mountain Resort</span></span>
      </a>
      <div class="auth-card w-full max-w-md">
        <?php if ($flash !== null): $ok = $flash['type'] === 'success'; ?>
        <div data-flash="<?= $ok ? 'success' : 'error' ?>" data-msg="<?= h($flash['msg']) ?>" role="<?= $ok ? 'status' : 'alert' ?>" class="mb-5 flex items-start gap-3 rounded-2xl px-4 py-3 text-sm border <?= $ok ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-red-50 border-red-200 text-red-800' ?>">
          <i class="fas <?= $ok ? 'fa-circle-check' : 'fa-circle-exclamation' ?> mt-0.5" aria-hidden="true"></i><span><?= h($flash['msg']) ?></span>
        </div>
        <?php endif; ?>
        <div class="bg-white rounded-3xl border border-emerald-900/10 shadow-xl shadow-emerald-900/5 p-7 sm:p-9">
<?php
}

function auth_page_end(): void
{
    ?>
        </div>
      </div>
    </main>
  </div>
  <script>
    document.querySelectorAll('[data-password-toggle]').forEach(btn => btn.addEventListener('click', () => {
      const input = btn.parentElement.querySelector('input');
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.setAttribute('aria-pressed', String(show));
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      btn.querySelector('i').className = show ? 'fas fa-eye-slash' : 'fas fa-eye';
    }));
    document.querySelectorAll('[data-otp]').forEach(input => input.addEventListener('input', () => {
      input.value = input.value.replace(/\D/g, '').slice(0, 6);
      if (input.value.length === 6 && input.form.dataset.autosubmit !== undefined) input.form.requestSubmit();
    }));
    document.querySelectorAll('[data-countdown]').forEach(button => {
      let seconds = Number(button.dataset.countdown);
      const label = button.querySelector('span');
      const original = label.textContent;
      const tick = () => {
        if (seconds <= 0) { button.disabled = false; label.textContent = original; return; }
        button.disabled = true;
        label.textContent = original + ' (' + seconds + 's)';
        seconds -= 1;
        setTimeout(tick, 1000);
      };
      tick();
    });
    document.querySelectorAll('form[data-busy]').forEach(form => form.addEventListener('submit', () => {
      const btn = form.querySelector('button[type="submit"]');
      if (btn) { btn.disabled = true; btn.insertAdjacentHTML('afterbegin', '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i>'); }
    }));
  </script>
</body>
</html>
<?php
}

function auth_field_error(array $errors, string $key): string
{
    return isset($errors[$key])
        ? '<p id="err-' . h($key) . '" class="mt-1.5 text-sm text-red-600 flex items-start gap-1.5"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i>' . h($errors[$key]) . '</p>'
        : '';
}

function auth_password_input(string $id, string $placeholder, string $autocomplete, bool $invalid): string
{
    return '<div class="relative"><input id="' . h($id) . '" name="' . h($id) . '" type="password" required minlength="8" placeholder="' . h($placeholder) . '" autocomplete="' . h($autocomplete) . '" class="' . AUTH_INPUT . ' pr-12 ' . ($invalid ? 'border-red-400' : 'border-gray-200') . '"' . ($invalid ? ' aria-invalid="true" aria-describedby="err-' . h($id) . '"' : '') . '>'
        . '<button type="button" data-password-toggle aria-label="Show password" aria-pressed="false" class="absolute right-1.5 top-1/2 -translate-y-1/2 w-11 h-11 grid place-items-center text-gray-400 hover:text-emerald-700"><i class="fas fa-eye" aria-hidden="true"></i></button></div>';
}
