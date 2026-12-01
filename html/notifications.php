<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/public_header.php';
require_once __DIR__ . '/../includes/accounts.php';
require_once __DIR__ . '/../includes/notification_ui.php';

$guest = require_guest('notifications.php');
if ($guest['email_verified_at'] === null) {
    start_code_flow($guest, 'verify', 'notifications.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    handle_notification_post('guest', (int) $guest['id']);
}

$flash = take_flash();
public_header('Notifications', 'notifications');
?>
  <section class="bg-emerald-950 text-white">
    <div class="max-w-5xl mx-auto px-6 py-12 lg:py-16 flex flex-wrap items-end justify-between gap-6">
      <div>
        <p class="uppercase tracking-[0.35em] text-emerald-300 text-xs font-bold mb-3">My account</p>
        <h1 class="serif text-4xl md:text-5xl font-bold">Notifications</h1>
        <p class="mt-3 text-emerald-100/80">Booking updates and resort replies for <?= h($guest['email']) ?>.</p>
      </div>
      <div class="flex flex-wrap gap-3">
        <a href="my-bookings.php" class="inline-flex items-center gap-2 min-h-[48px] px-6 rounded-full bg-white text-emerald-900 font-bold hover:bg-emerald-50"><i class="fas fa-suitcase-rolling" aria-hidden="true"></i> My bookings</a>
        <a href="book.php" class="inline-flex items-center gap-2 min-h-[48px] px-6 rounded-full border-2 border-white/30 font-bold hover:bg-white/10"><i class="fas fa-plus" aria-hidden="true"></i> New booking</a>
      </div>
    </div>
  </section>

  <?php public_flash($flash); ?>

  <section class="py-12 px-6">
    <div class="max-w-5xl mx-auto">
      <?= render_notification_center('guest', (int) $guest['id'], 'public') ?>
    </div>
  </section>
<?php public_footer();
