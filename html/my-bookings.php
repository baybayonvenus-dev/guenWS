<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/public_header.php';
require_once __DIR__ . '/../includes/accounts.php';
require_once __DIR__ . '/../includes/booking.php';

$guest = require_guest('my-bookings.php');
$bookings = guest_reservations((int) $guest['id']);
$flash = take_flash();
$badges = [
    'pending' => ['Pending', 'fa-clock', 'bg-amber-50 text-amber-800 border-amber-200'],
    'confirmed' => ['Confirmed', 'fa-circle-check', 'bg-emerald-50 text-emerald-800 border-emerald-200'],
    'declined' => ['Declined', 'fa-circle-xmark', 'bg-red-50 text-red-800 border-red-200'],
];

public_header('My bookings', 'book');
?>
  <section class="bg-emerald-950 text-white">
    <div class="max-w-5xl mx-auto px-6 py-12 lg:py-16 flex flex-wrap items-end justify-between gap-6">
      <div>
        <p class="uppercase tracking-[0.35em] text-emerald-300 text-xs font-bold mb-3">My account</p>
        <h1 class="serif text-4xl md:text-5xl font-bold">Hi, <?= h(explode(' ', $guest['name'])[0]) ?></h1>
        <p class="mt-3 text-emerald-100/80"><?= h($guest['email']) ?> · <?= h($guest['phone']) ?></p>
      </div>
      <div class="flex flex-wrap gap-3">
        <a href="book.php" class="inline-flex items-center gap-2 min-h-[48px] px-6 rounded-full bg-white text-emerald-900 font-bold hover:bg-emerald-50"><i class="fas fa-plus" aria-hidden="true"></i> New booking</a>
        <form method="POST" action="logout.php"><?= csrf_field() ?>
          <button type="submit" class="inline-flex items-center gap-2 min-h-[48px] px-6 rounded-full border-2 border-white/30 font-bold hover:bg-white/10"><i class="fas fa-right-from-bracket" aria-hidden="true"></i> Sign out</button>
        </form>
      </div>
    </div>
  </section>

  <?php public_flash($flash); ?>

  <section class="py-12 px-6">
    <div class="max-w-5xl mx-auto">
      <h2 class="text-sm font-bold uppercase tracking-wider text-gray-500 mb-5">My bookings</h2>
      <?php if ($bookings === []): ?>
      <div class="text-center bg-white border border-emerald-900/10 rounded-3xl p-12 shadow-sm">
        <span class="w-16 h-16 mx-auto rounded-2xl bg-emerald-50 text-emerald-700 grid place-items-center text-2xl mb-4"><i class="fas fa-suitcase-rolling" aria-hidden="true"></i></span>
        <p class="font-bold text-gray-900 text-lg">No bookings yet</p>
        <p class="text-gray-500 mt-1">Pick a room or cottage and send your first request.</p>
        <a href="book.php" class="inline-flex items-center gap-2 mt-6 min-h-[48px] px-6 rounded-full bg-emerald-700 text-white font-bold hover:bg-emerald-800">Book a stay <i class="fas fa-arrow-right text-sm" aria-hidden="true"></i></a>
      </div>
      <?php else: ?>
      <div class="grid gap-4">
        <?php foreach ($bookings as $b):
            [$label, $icon, $classes] = $badges[$b['status']];
            $isRoom = $b['unit_type'] === 'room'; ?>
        <a href="status.php?token=<?= h($b['token']) ?>" class="group flex flex-col sm:flex-row gap-5 bg-white border border-emerald-900/10 rounded-3xl p-4 shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition">
          <img src="../<?= h($b['unit_photo'] ?: 'images/cottage4.webp') ?>" alt="" class="w-full sm:w-40 h-32 object-cover rounded-2xl">
          <div class="flex-1 min-w-0 py-1">
            <div class="flex flex-wrap items-center gap-3">
              <span class="text-xs font-bold text-gray-400 tracking-wider"><?= h(reference_code((int) $b['id'])) ?></span>
              <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full border text-xs font-bold <?= $classes ?>"><i class="fas <?= $icon ?>" aria-hidden="true"></i><?= $label ?></span>
            </div>
            <p class="serif text-2xl font-bold text-gray-900 mt-2"><?= h($b['unit_name']) ?></p>
            <p class="text-sm text-gray-500 mt-1"><i class="fas fa-calendar text-emerald-600 mr-1" aria-hidden="true"></i>
              <?= h(date('M j, Y', strtotime($b['start_date']))) ?><?= $isRoom ? ' – ' . h(date('M j, Y', strtotime($b['end_date']))) : ' (day use)' ?>
              · <?= (int) $b['adults'] + (int) $b['kids'] ?> guest(s)</p>
          </div>
          <div class="flex sm:flex-col items-center sm:items-end justify-between gap-2 sm:py-1">
            <span class="text-xl font-bold text-emerald-700"><?= h(money((float) $b['total'])) ?></span>
            <span class="text-sm font-semibold text-emerald-700 group-hover:underline">View details <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i></span>
          </div>
        </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </section>
<?php public_footer();
