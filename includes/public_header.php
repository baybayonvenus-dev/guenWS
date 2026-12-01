<?php
declare(strict_types=1);

// Shared header and footer for the PHP pages in html/. Markup copied from the original static pages.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/accounts.php';
require_once __DIR__ . '/notification_ui.php';

function public_header(string $title, string $active, string $extraHead = ''): void
{
    $nav = ['home' => ['Home', '../index.html'], 'about' => ['About', 'about.html'], 'gallery' => ['Gallery', 'gallery.php'],
        'services' => ['Services', 'services.php'], 'contact' => ['Contact', 'contact.php']];
    $guest = current_guest();
    $verifiedGuest = ($guest !== null && $guest['email_verified_at'] !== null) ? $guest : null;
    $signedIn = $verifiedGuest !== null;
    [$accountLabel, $accountHref, $accountIcon] = $signedIn ? ['My bookings', 'my-bookings.php', 'fa-circle-user'] : ['Sign in', 'login.php', 'fa-right-to-bracket'];
    ?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title><?= h($title) ?> - Lagalag Mountain Resort</title>
  <link rel="icon" type="image/svg+xml" href="../images/logo-mark.svg">
  <link rel="stylesheet" href="../assets/site.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Inter:wght@300;400;500;600;700&family=Montserrat:ital,wght@1,800&display=swap" rel="stylesheet">
  <style>
    .serif { font-family: 'Playfair Display', serif; }
    .logo-word { font-family: 'Montserrat', 'Inter', sans-serif; font-style: italic; font-weight: 800; letter-spacing: -0.01em; }
    body { font-family: 'Inter', sans-serif; }
    .reveal { opacity: 0; transform: translateY(30px); transition: all 0.9s cubic-bezier(0.22, 1, 0.36, 1); }
    .reveal.show { opacity: 1; transform: translateY(0); }
    .service-card { transition: all 0.5s cubic-bezier(0.22, 1, 0.36, 1); }
    .service-card:hover { transform: translateY(-8px); }
    .pricing-row { transition: all 0.3s ease; }
    .pricing-row:hover { background: rgba(6, 78, 59, 0.3); padding-left: 1rem; padding-right: 1rem; border-radius: 0.5rem; }
    #backToTop { opacity: 0; visibility: hidden; transform: translateY(20px) scale(0.8); transition: all 0.4s cubic-bezier(0.34, 1.56, 0.64, 1); }
    #backToTop.visible { opacity: 1; visibility: visible; transform: translateY(0) scale(1); }
    #backToTop:hover { transform: translateY(-4px) scale(1.05); box-shadow: 0 10px 25px -5px rgba(16, 185, 129, 0.4); }
    #backToTop:active { transform: translateY(0) scale(0.95); }
    @media (prefers-reduced-motion: reduce) { .reveal { opacity: 1; transform: none; transition: none; } }
    /* Photo page headers (Codex AI illustrations): slow zoom, dark overlay, light text */
    .photo-hero { position: relative; isolation: isolate; background-color: #064e3b !important; color: #fff; overflow: hidden; }
    .photo-hero::before { content: ''; position: absolute; inset: 0; z-index: -2; background: var(--hero) center / cover no-repeat; animation: heroZoom 18s ease-out both; }
    .photo-hero::after { content: ''; position: absolute; inset: 0; z-index: -1; background: linear-gradient(180deg, rgba(2, 44, 34, .55), rgba(2, 44, 34, .8)); }
    @keyframes heroZoom { from { transform: scale(1.15); } to { transform: scale(1); } }
    .photo-hero h1, .photo-hero h2 { color: #fff !important; }
    .photo-hero p { color: rgba(236, 253, 245, .9) !important; }
    .photo-hero .text-emerald-600, .photo-hero .text-emerald-700, .photo-hero .text-emerald-800, .photo-hero .text-gray-500 { color: #6ee7b7 !important; }
    .photo-hero .hero-note { position: absolute; right: 16px; bottom: 10px; font-size: 11px; color: rgba(255, 255, 255, .55) !important; }
    @media (prefers-reduced-motion: reduce) { .photo-hero::before { animation: none; } }
    .lg-swal-toast { font-family: 'Inter', sans-serif !important; border-radius: 16px !important; box-shadow: 0 18px 40px -12px rgba(6, 78, 59, .35) !important; }
    .lg-swal-toast .swal2-title { font-size: 14px !important; font-weight: 600 !important; color: #064e3b !important; }
    .lg-swal-toast .swal2-timer-progress-bar { background: #10b981 !important; }
    .lg-swal-dialog { font-family: 'Inter', sans-serif !important; border-radius: 24px !important; }
    .lg-swal-dialog .swal2-confirm, .lg-swal-dialog .swal2-cancel { border-radius: 9999px !important; padding: 10px 22px !important; font-weight: 700 !important; }
  </style>
  <link rel="stylesheet" href="../assets/notifications.css">
  <script src="../assets/notifications.js" defer></script>
  <script src="../assets/vendor/sweetalert2.all.min.js" defer></script>
  <script src="../assets/ui.js" defer></script>
  <?= $extraHead ?>
</head>

<body class="bg-[#faf8f2] text-gray-700 leading-relaxed overflow-x-hidden pb-[calc(4.5rem+env(safe-area-inset-bottom))] md:pb-0 selection:bg-emerald-100 selection:text-emerald-950 [&_:focus-visible]:outline [&_:focus-visible]:outline-2 [&_:focus-visible]:outline-offset-4 [&_:focus-visible]:outline-emerald-600 [&_input]:min-h-[48px] [&_input]:rounded-xl [&_textarea]:rounded-xl">

  <header class="sticky top-0 z-50 bg-emerald-800/95 backdrop-blur-md shadow-sm shadow-emerald-900/20 transition-all duration-300 [&_:focus-visible]:!outline-white" id="main-header">
    <div class="max-w-7xl mx-auto px-5 sm:px-6 lg:px-8">
      <div class="flex items-center justify-between gap-4 h-16 sm:h-20">
        <a href="../index.html" class="flex min-h-[44px] shrink-0 items-center gap-3 group rounded-xl">
          <img src="../images/logo-mark.svg" alt="" class="w-9 h-9 rounded-lg shadow-sm group-hover:scale-105 transition-transform duration-300">
          <div class="flex flex-col">
            <span class="logo-word text-xl text-white tracking-tight leading-none">LAGALAG</span>
            <span class="text-[9px] text-emerald-200/70 uppercase tracking-[0.25em] font-medium">Mountain Resort</span>
          </div>
        </a>

        <nav class="hidden lg:flex items-center gap-1" aria-label="Main">
          <?php foreach ($nav as $key => [$label, $href]): $on = $key === $active; ?>
          <a href="<?= h($href) ?>"<?= $on ? ' aria-current="page"' : '' ?>
            class="inline-flex min-h-[44px] items-center px-4 py-2 text-[11px] uppercase font-bold tracking-[0.2em] <?= $on ? 'text-white/90' : 'text-white/70' ?> hover:text-white rounded-xl hover:bg-white/10 transition-colors duration-200 relative group">
            <?= h($label) ?>
            <span class="absolute bottom-1 left-1/2 -translate-x-1/2 <?= $on ? 'w-4/5' : 'w-0 group-hover:w-4/5' ?> h-0.5 rounded-full bg-white transition-all duration-300"></span>
          </a>
          <?php endforeach; ?>
        </nav>

        <div class="flex shrink-0 items-center gap-3">
          <?php if ($verifiedGuest !== null): ?>
            <?= render_notification_bell('guest', (int) $verifiedGuest['id'], 'notifications.php', 'public') ?>
          <?php endif; ?>
          <a href="<?= $accountHref ?>" class="hidden sm:inline-flex min-h-[44px] items-center gap-2 px-3 text-xs font-bold uppercase tracking-wider text-white/85 hover:text-white rounded-xl hover:bg-white/10 transition-colors"><i class="fas <?= $accountIcon ?>" aria-hidden="true"></i><?= $accountLabel ?></a>
          <a href="book.php"
            class="hidden sm:inline-flex min-h-[44px] items-center justify-center gap-2 px-5 py-2.5 bg-white text-emerald-800 text-xs font-bold uppercase tracking-wider rounded-xl hover:bg-emerald-50 active:scale-[0.98] transition-all duration-200 shadow-sm">
            <i class="fas fa-calendar-check text-xs" aria-hidden="true"></i>
            Book Now
          </a>
          <button id="mobile-menu-btn" class="lg:hidden w-11 h-11 rounded-xl bg-white/10 flex items-center justify-center text-white hover:bg-white/20 transition-colors"
            aria-label="Toggle menu" aria-expanded="false">
            <i class="fas fa-bars" aria-hidden="true"></i>
          </button>
        </div>
      </div>
    </div>

    <div id="mobile-menu" class="lg:hidden hidden bg-emerald-800/98 backdrop-blur-lg border-t border-white/10">
      <div class="px-6 py-4 space-y-1">
        <?php foreach ($nav as $key => [$label, $href]): ?>
        <a href="<?= h($href) ?>" class="block px-4 py-3 text-sm uppercase font-bold tracking-wider <?= $key === $active ? 'text-white bg-white/10' : 'text-white/70 hover:text-white hover:bg-white/5' ?> rounded-lg transition-colors"><?= h($label) ?></a>
        <?php endforeach; ?>
        <a href="<?= $accountHref ?>" class="block px-4 py-3 text-sm uppercase font-bold tracking-wider text-white/70 hover:text-white hover:bg-white/5 rounded-lg transition-colors"><i class="fas <?= $accountIcon ?> mr-2" aria-hidden="true"></i><?= $accountLabel ?></a>
        <a href="book.php" class="block px-4 py-3 mt-2 text-sm uppercase font-bold tracking-wider text-emerald-800 bg-white rounded-lg text-center">Book Now</a>
      </div>
    </div>
  </header>
<?php
}

function public_footer(): void
{
    $links = ['Home' => '../index.html', 'About' => 'about.html', 'Gallery' => 'gallery.php', 'Services' => 'services.php', 'Contact' => 'contact.php'];
    ?>
  <footer class="bg-[#0a0f1a] text-slate-400 relative overflow-hidden [&_:focus-visible]:!outline-emerald-300">
    <div class="h-[2px] w-full bg-gradient-to-r from-transparent via-emerald-500/40 to-transparent"></div>
    <div class="max-w-7xl mx-auto px-6 sm:px-8 lg:px-12 py-16 lg:py-20 relative z-10">
      <div class="grid grid-cols-1 md:grid-cols-3 gap-10 lg:gap-16 mb-14">
        <div class="text-center md:text-left">
          <h3 class="text-white font-bold text-base tracking-[0.15em] uppercase mb-4">Lagalag Mountain Resort</h3>
          <p class="text-sm leading-relaxed text-slate-400 mb-6 max-w-xs mx-auto md:mx-0">Escape to the pristine mountains of Antique. Where nature meets tranquility.</p>
          <div class="flex justify-center md:justify-start gap-3">
            <a href="https://www.facebook.com/profile.php?id=100090278124690" aria-label="Facebook"
              class="w-11 h-11 rounded-full bg-slate-800/80 hover:bg-emerald-600/90 text-slate-300 hover:text-white flex items-center justify-center transition-colors duration-200"><i class="fab fa-facebook-f" aria-hidden="true"></i></a>
            <a href="https://www.instagram.com/lagalagmountainresort/" aria-label="Instagram"
              class="w-11 h-11 rounded-full bg-slate-800/80 hover:bg-emerald-600/90 text-slate-300 hover:text-white flex items-center justify-center transition-colors duration-200"><i class="fab fa-instagram" aria-hidden="true"></i></a>
          </div>
        </div>
        <div class="text-center">
          <h4 class="text-white font-semibold text-xs uppercase tracking-[0.2em] mb-5">Quick Links</h4>
          <ul class="space-y-1 text-sm">
            <?php foreach ($links as $label => $href): ?>
            <li><a href="<?= h($href) ?>" class="inline-flex min-h-[44px] items-center px-3 rounded-lg text-slate-300 hover:text-emerald-400 transition-colors duration-200"><?= h($label) ?></a></li>
            <?php endforeach; ?>
          </ul>
        </div>
        <div class="text-center md:text-right">
          <h4 class="text-white font-semibold text-xs uppercase tracking-[0.2em] mb-5">Contact</h4>
          <ul class="space-y-3 text-sm">
            <li><i class="fas fa-location-dot text-emerald-500/60 mr-2" aria-hidden="true"></i>Bongbongan II, Hamtic, Antique</li>
            <li><a href="mailto:lagalagmountainresort@gmail.com" class="inline-flex min-h-[44px] items-center gap-2 max-w-full break-all rounded-lg text-slate-300 hover:text-emerald-400 transition-colors"><i class="fas fa-envelope shrink-0 text-emerald-500/60" aria-hidden="true"></i>lagalagmountainresort@gmail.com</a></li>
            <li><a href="tel:+631234567890" class="inline-flex min-h-[44px] items-center rounded-lg text-slate-300 hover:text-emerald-400 transition-colors"><i class="fas fa-phone text-emerald-500/60 mr-2" aria-hidden="true"></i>+63 123 456 7890</a></li>
          </ul>
        </div>
      </div>
      <div class="h-px w-full bg-gradient-to-r from-transparent via-slate-700/50 to-transparent mb-8"></div>
      <p class="text-xs text-slate-500 text-center sm:text-left">&copy; 2026 Lagalag Mountain Resort. All rights reserved.</p>
    </div>
  </footer>

  <?php $reserveBar = !in_array(basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')), ['book.php', 'my-bookings.php', 'status.php'], true); // pages that already lead the booking ?>
  <?php if ($reserveBar): ?>
  <!-- Phone reserve bar: full width, clear of the iPhone home bar -->
  <div id="reserve-bar" class="md:hidden fixed inset-x-0 bottom-0 z-40 bg-white/95 backdrop-blur-md border-t border-slate-200 shadow-[0_-8px_24px_-12px_rgba(6,78,59,0.3)] pb-[env(safe-area-inset-bottom)]">
    <div class="flex items-center gap-3 px-4 py-3">
      <div class="hidden min-[360px]:block min-w-0 flex-1 leading-tight">
        <p class="text-sm font-bold text-slate-900 truncate">Rooms &amp; cottages</p>
        <p class="text-xs text-slate-500 truncate">Book in 3 quick steps</p>
      </div>
      <a href="book.php" class="inline-flex flex-1 min-[360px]:flex-none items-center justify-center gap-2 min-h-[48px] px-6 rounded-full bg-emerald-700 text-white text-sm font-bold shadow-md shadow-emerald-900/20 hover:bg-emerald-800 active:scale-95 transition">
        <i class="fas fa-calendar-check" aria-hidden="true"></i> Reserve now
      </a>
    </div>
  </div>
  <?php endif; ?>

  <button id="backToTop" aria-label="Back to top"
    class="fixed right-4 <?= $reserveBar ? 'bottom-[calc(5.5rem+env(safe-area-inset-bottom))]' : 'bottom-[calc(1rem+env(safe-area-inset-bottom))]' ?> md:bottom-6 md:right-6 z-50 w-12 h-12 rounded-full bg-emerald-700 text-white shadow-lg shadow-emerald-900/30 flex items-center justify-center cursor-pointer border border-emerald-600/50">
    <i class="fas fa-chevron-up" aria-hidden="true"></i>
  </button>

  <script>
    function reveal() {
      document.querySelectorAll('.reveal').forEach(el => {
        if (el.getBoundingClientRect().top < window.innerHeight - 100) el.classList.add('show');
      });
    }
    window.addEventListener('scroll', reveal);
    window.addEventListener('load', reveal);

    const menuBtn = document.getElementById('mobile-menu-btn');
    const mobileMenu = document.getElementById('mobile-menu');
    menuBtn.addEventListener('click', () => {
      const isOpen = !mobileMenu.classList.contains('hidden');
      mobileMenu.classList.toggle('hidden');
      menuBtn.setAttribute('aria-expanded', String(!isOpen));
    });

    const mainHeader = document.getElementById('main-header');
    const backToTopBtn = document.getElementById('backToTop');
    window.addEventListener('scroll', () => {
      const y = window.pageYOffset;
      mainHeader.classList.toggle('shadow-xl', y > 50);
      mainHeader.classList.toggle('bg-emerald-900/95', y > 50);
      mainHeader.classList.toggle('bg-emerald-800/95', y <= 50);
      backToTopBtn.classList.toggle('visible', y > 400);
    });
    backToTopBtn.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
  </script>
</body>
</html>
<?php
}

/** Flash banner shared by the public PHP pages. */
function public_flash(?array $flash): void
{
    if ($flash === null) {
        return;
    }
    $ok = $flash['type'] === 'success';
    ?>
  <div role="<?= $ok ? 'status' : 'alert' ?>" class="max-w-3xl mx-auto mt-6 px-6" data-flash="<?= $ok ? 'success' : 'error' ?>" data-msg="<?= h($flash['msg']) ?>">
    <div class="flex items-start gap-3 rounded-2xl px-5 py-4 border <?= $ok ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-red-50 border-red-200 text-red-800' ?>">
      <i class="fas <?= $ok ? 'fa-circle-check' : 'fa-circle-exclamation' ?> mt-0.5" aria-hidden="true"></i>
      <p class="text-sm font-medium"><?= h($flash['msg']) ?></p>
    </div>
  </div>
<?php
}
