<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/public_header.php';
require_once __DIR__ . '/../includes/accounts.php';
require_once __DIR__ . '/../includes/booking.php';
require_once __DIR__ . '/../includes/units.php';

$guest = require_guest('my-bookings.php');
$bookings = guest_reservations((int) $guest['id']);
$flash = take_flash();
$today = date('Y-m-d');
$firstName = explode(' ', trim($guest['name']))[0];
$initials = mb_strtoupper(implode('', array_map(static fn(string $w): string => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($guest['name'])) ?: [], 0, 2))));

// Trips like a booking site: confirmed stays still ahead, requests waiting for the resort, and history.
$upcoming = $pending = $past = [];
foreach ($bookings as $b) {
    if ($b['status'] === 'pending') {
        $pending[] = $b;
    } elseif ($b['status'] === 'confirmed' && max($b['start_date'], $b['end_date']) >= $today) {
        $upcoming[] = $b;
    } else {
        $past[] = $b;
    }
}
usort($upcoming, static fn(array $a, array $b): int => strcmp($a['start_date'], $b['start_date']));
$spent = array_sum(array_map(static fn(array $b): float => $b['status'] === 'confirmed' ? (float) $b['total'] : 0.0, $bookings));
$stays = array_slice(active_units(), 0, 3);

$pills = [
    'pending' => ['Awaiting approval', 'fa-hourglass-half', 'bg-amber-100 text-amber-900'],
    'confirmed' => ['Confirmed', 'fa-circle-check', 'bg-emerald-100 text-emerald-900'],
    'declined' => ['Declined', 'fa-circle-xmark', 'bg-rose-100 text-rose-900'],
];

/** One trip card: photo, status, dates as check-in / check-out tiles, guests and total. */
$card = static function (array $b) use ($pills, $today): void {
    [$label, $icon, $pillClass] = $pills[$b['status']];
    $isRoom = $b['unit_type'] === 'room';
    $start = strtotime($b['start_date']);
    $end = strtotime($b['end_date']);
    $nights = $isRoom ? max(1, (int) round(($end - $start) / 86400)) : 0;
    $guests = (int) $b['adults'] + (int) $b['kids'];
    $when = '';
    if ($b['status'] === 'confirmed' && max($b['start_date'], $b['end_date']) >= $today) {
        $days = (int) round(($start - strtotime($today)) / 86400);
        $when = $days > 1 ? "In {$days} days" : ($days === 1 ? 'Tomorrow' : ($days === 0 ? 'Today' : 'Staying now'));
    }
    $muted = $b['status'] === 'declined' || max($b['start_date'], $b['end_date']) < $today;
    ?>
        <a href="status.php?token=<?= h($b['token']) ?>" class="group grid sm:grid-cols-[220px_1fr] bg-white rounded-3xl border border-emerald-900/10 overflow-hidden shadow-sm hover:shadow-lg hover:border-emerald-900/20 transition<?= $muted ? ' opacity-90' : '' ?>">
          <div class="relative aspect-[16/10] sm:aspect-auto sm:min-h-[200px] bg-emerald-50">
            <img src="../<?= h($b['unit_photo'] ?: 'images/cottage4.webp') ?>" alt="<?= h($b['unit_name']) ?>" loading="lazy" decoding="async" class="absolute inset-0 w-full h-full object-cover<?= $muted ? ' grayscale-[40%]' : '' ?>">
            <span class="absolute top-3 left-3 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold shadow-sm <?= $pillClass ?>"><i class="fas <?= $icon ?>" aria-hidden="true"></i><?= $label ?></span>
          </div>
          <div class="p-5 sm:p-6 flex flex-col gap-4 min-w-0">
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div class="min-w-0">
                <p class="text-xs font-bold tracking-wider text-gray-400 uppercase"><?= h(reference_code((int) $b['id'])) ?> · <?= $isRoom ? 'Room' : 'Cottage' ?></p>
                <h3 class="serif text-2xl font-bold text-gray-900 mt-1 sm:truncate"><?= h($b['unit_name']) ?></h3>
              </div>
              <?php if ($when !== ''): ?>
              <span class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-emerald-700 text-white text-xs font-bold"><i class="fas fa-plane-departure" aria-hidden="true"></i><?= $when ?></span>
              <?php endif; ?>
            </div>
            <div class="grid grid-cols-2 rounded-2xl border border-gray-100 bg-gray-50/60 divide-x divide-gray-100">
              <div class="px-4 py-3">
                <p class="text-[11px] font-bold uppercase tracking-wider text-gray-400"><?= $isRoom ? 'Check-in' : 'Visit' ?></p>
                <p class="font-bold text-gray-900 mt-0.5"><?= h(date('D, M j', $start)) ?></p>
                <p class="text-xs text-gray-500"><?= h(date('Y', $start)) ?><?= $isRoom ? '' : ' · day use' ?></p>
              </div>
              <div class="px-4 py-3">
                <p class="text-[11px] font-bold uppercase tracking-wider text-gray-400"><?= $isRoom ? 'Check-out' : 'Hours' ?></p>
                <?php if ($isRoom): ?>
                <p class="font-bold text-gray-900 mt-0.5"><?= h(date('D, M j', $end)) ?></p>
                <p class="text-xs text-gray-500"><?= h(date('Y', $end)) ?></p>
                <?php else: ?>
                <p class="font-bold text-gray-900 mt-0.5">Day trip</p>
                <p class="text-xs text-gray-500">Same-day visit</p>
                <?php endif; ?>
              </div>
            </div>
            <div class="flex flex-wrap items-end justify-between gap-3 mt-auto">
              <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-gray-600">
                <span><i class="fas fa-user-group text-emerald-600 mr-1.5" aria-hidden="true"></i><?= $guests ?> guest<?= $guests === 1 ? '' : 's' ?></span>
                <?php if ($isRoom): ?><span><i class="fas fa-moon text-emerald-600 mr-1.5" aria-hidden="true"></i><?= $nights ?> night<?= $nights === 1 ? '' : 's' ?></span><?php endif; ?>
              </div>
              <div class="text-right">
                <p class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Total</p>
                <p class="text-xl font-bold text-emerald-800"><?= h(money((float) $b['total'])) ?></p>
              </div>
            </div>
            <span class="inline-flex items-center gap-2 text-sm font-bold text-emerald-700 group-hover:gap-3 transition-all">View booking <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i></span>
          </div>
        </a>
<?php
};

$section = static function (string $title, string $icon, array $rows) use ($card): void {
    if ($rows === []) {
        return;
    }
    ?>
      <section class="space-y-4">
        <h2 class="flex items-center gap-3 text-lg font-bold text-gray-900">
          <span class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-800 grid place-items-center text-sm"><i class="fas <?= $icon ?>" aria-hidden="true"></i></span>
          <?= h($title) ?> <span class="text-sm font-semibold text-gray-400"><?= count($rows) ?></span>
        </h2>
        <?php foreach ($rows as $row) { $card($row); } ?>
      </section>
<?php
};

public_header('My bookings', 'book');
?>
  <section class="bg-emerald-950 text-white">
    <div class="max-w-6xl mx-auto px-6 pt-10 pb-24 lg:pt-14">
      <div class="flex flex-wrap items-center justify-between gap-6">
        <div class="flex items-center gap-5 min-w-0">
          <span class="w-16 h-16 md:w-20 md:h-20 shrink-0 rounded-full bg-emerald-400 text-emerald-950 grid place-items-center text-2xl md:text-3xl font-extrabold ring-4 ring-white/10" aria-hidden="true"><?= h($initials) ?></span>
          <div class="min-w-0">
            <p class="uppercase tracking-[0.3em] text-emerald-300 text-xs font-bold">My trips</p>
            <h1 class="serif text-3xl md:text-5xl font-bold mt-1">Hi, <?= h($firstName) ?></h1>
            <p class="mt-2 text-sm text-emerald-100/80 flex flex-wrap gap-x-4 gap-y-1">
              <span><i class="fas fa-envelope mr-1.5 text-emerald-300" aria-hidden="true"></i><?= h($guest['email']) ?></span>
              <span><i class="fas fa-phone mr-1.5 text-emerald-300" aria-hidden="true"></i><?= h($guest['phone']) ?></span>
            </p>
          </div>
        </div>
        <div class="flex flex-wrap gap-3">
          <a href="book.php" class="inline-flex items-center gap-2 min-h-[48px] px-6 rounded-full bg-white text-emerald-900 font-bold shadow-sm hover:bg-emerald-50"><i class="fas fa-calendar-plus" aria-hidden="true"></i> Book a stay</a>
          <form method="POST" action="logout.php" data-confirm="Sign out?" data-confirm-text="You can sign in again any time." data-confirm-button="Sign out"><?= csrf_field() ?>
            <button type="submit" class="inline-flex items-center gap-2 min-h-[48px] px-5 rounded-full border border-white/25 font-semibold hover:bg-white/10"><i class="fas fa-right-from-bracket" aria-hidden="true"></i> Sign out</button>
          </form>
        </div>
      </div>
    </div>
  </section>

  <div class="max-w-6xl mx-auto px-6 -mt-14 relative">
    <div class="grid grid-cols-3 gap-3 sm:gap-4">
      <?php foreach ([['Upcoming', 'fa-suitcase-rolling', count($upcoming)], ['Awaiting', 'fa-hourglass-half', count($pending)], ['Confirmed', 'fa-wallet', '₱' . number_format($spent)]] as [$statLabel, $statIcon, $statValue]): ?>
      <div class="bg-white rounded-2xl border border-emerald-900/10 shadow-md p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center gap-3">
        <span class="w-11 h-11 shrink-0 rounded-xl bg-emerald-50 text-emerald-700 grid place-items-center"><i class="fas <?= $statIcon ?>" aria-hidden="true"></i></span>
        <div class="min-w-0">
          <p class="text-lg sm:text-2xl font-bold text-gray-900 break-words"><?= h((string) $statValue) ?></p>
          <p class="text-[11px] sm:text-xs font-bold uppercase tracking-wider text-gray-400"><?= $statLabel ?></p>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <?php public_flash($flash); ?>

  <div class="max-w-6xl mx-auto px-6 py-10 lg:py-12 grid lg:grid-cols-[1fr_300px] gap-8 items-start">
    <div class="space-y-10 min-w-0">
      <?php if ($bookings === []): ?>
      <div class="text-center bg-white border border-emerald-900/10 rounded-3xl px-6 py-14 shadow-sm">
        <span class="w-16 h-16 mx-auto rounded-2xl bg-emerald-50 text-emerald-700 grid place-items-center text-2xl mb-5"><i class="fas fa-suitcase-rolling" aria-hidden="true"></i></span>
        <h2 class="serif text-2xl font-bold text-gray-900">No trips yet</h2>
        <p class="text-gray-500 mt-2">Pick a room or cottage and send your first request.</p>
        <a href="book.php" class="inline-flex items-center gap-2 mt-6 min-h-[48px] px-7 rounded-full bg-emerald-700 text-white font-bold hover:bg-emerald-800">Start booking <i class="fas fa-arrow-right text-sm" aria-hidden="true"></i></a>
      </div>
      <?php else: ?>
      <?php $section('Upcoming stays', 'fa-suitcase-rolling', $upcoming); ?>
      <?php $section('Awaiting approval', 'fa-hourglass-half', $pending); ?>
      <?php $section('Past & declined', 'fa-clock-rotate-left', $past); ?>
      <?php endif; ?>

      <?php if ($stays !== []): ?>
      <section>
        <div class="flex items-end justify-between gap-4 mb-4">
          <h2 class="flex items-center gap-3 text-lg font-bold text-gray-900">
            <span class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-800 grid place-items-center text-sm"><i class="fas fa-mountain-sun" aria-hidden="true"></i></span>
            Plan your next stay
          </h2>
          <a href="book.php" class="text-sm font-bold text-emerald-700 hover:underline whitespace-nowrap">See all <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i></a>
        </div>
        <div class="grid sm:grid-cols-3 gap-4">
          <?php foreach ($stays as $u): ?>
          <a href="book.php?unit=<?= (int) $u['id'] ?>" class="group bg-white rounded-3xl border border-emerald-900/10 overflow-hidden shadow-sm hover:shadow-lg transition">
            <div class="aspect-[4/3] overflow-hidden bg-emerald-50">
              <img src="../<?= h($u['photo'] ?: 'images/cottage4.webp') ?>" alt="<?= h($u['name']) ?>" loading="lazy" decoding="async" class="w-full h-full object-cover group-hover:scale-105 transition duration-500">
            </div>
            <div class="p-4">
              <p class="font-bold text-gray-900 truncate"><?= h($u['name']) ?></p>
              <p class="text-xs text-gray-500 mt-0.5"><i class="fas fa-user-group mr-1" aria-hidden="true"></i>Up to <?= (int) $u['capacity'] ?> · <?= $u['type'] === 'room' ? 'Room' : 'Cottage' ?></p>
              <p class="mt-3 text-emerald-800"><span class="text-lg font-bold"><?= h(money((float) $u['rate'])) ?></span> <span class="text-xs text-gray-500">/ <?= $u['rate_basis'] === 'night' ? 'night' : 'day' ?></span></p>
            </div>
          </a>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>
    </div>

    <aside class="space-y-4 lg:sticky lg:top-28">
      <div class="bg-white rounded-3xl border border-emerald-900/10 shadow-sm p-6">
        <h2 class="text-sm font-bold uppercase tracking-wider text-gray-400 mb-4">How it works</h2>
        <ol class="space-y-4">
          <?php foreach ([['fa-paper-plane', 'Send a request', 'Pick dates and guests.'], ['fa-user-check', 'We review it', 'The resort checks the dates.'], ['fa-envelope-circle-check', 'Get confirmed', 'Email and a notification.']] as $i => [$stepIcon, $stepTitle, $stepText]): ?>
          <li class="flex gap-3">
            <span class="w-9 h-9 shrink-0 rounded-full bg-emerald-50 text-emerald-700 grid place-items-center text-sm"><i class="fas <?= $stepIcon ?>" aria-hidden="true"></i></span>
            <div><p class="font-bold text-gray-900 text-sm"><?= $i + 1 ?>. <?= $stepTitle ?></p><p class="text-xs text-gray-500"><?= $stepText ?></p></div>
          </li>
          <?php endforeach; ?>
        </ol>
      </div>
      <div class="bg-emerald-900 text-white rounded-3xl p-6">
        <span class="w-11 h-11 rounded-xl bg-white/10 grid place-items-center mb-4"><i class="fas fa-headset" aria-hidden="true"></i></span>
        <p class="font-bold text-lg">Need help?</p>
        <p class="text-sm text-emerald-100/80 mt-1">Questions about a booking or directions.</p>
        <a href="contact.php" class="inline-flex items-center gap-2 mt-5 min-h-[44px] px-5 rounded-full bg-white text-emerald-900 text-sm font-bold hover:bg-emerald-50">Contact us <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i></a>
      </div>
    </aside>
  </div>
<?php public_footer();
