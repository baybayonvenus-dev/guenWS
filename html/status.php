<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/public_header.php';
require_once __DIR__ . '/../includes/reservations.php';

// Private booking status page. Bookings are looked up by their 128-bit token only.
$token = (string) ($_GET['token'] ?? '');
$booking = reservation_by_token($token);
if ($booking === null) {
    http_response_code(404);
}
$isNew = isset($_GET['new']);

$badges = [
    'pending' => ['Pending', 'fa-clock', 'bg-amber-50 text-amber-800 border-amber-200', 'The resort is reviewing your request. Check back here for updates.'],
    'confirmed' => ['Confirmed', 'fa-circle-check', 'bg-emerald-50 text-emerald-800 border-emerald-200', 'Your stay is confirmed. See you in the mountains!'],
    'declined' => ['Declined', 'fa-circle-xmark', 'bg-red-50 text-red-800 border-red-200', 'Sorry, the resort could not accept this request.'],
];

public_header('Booking Status', 'book');
?>

  <section class="py-10 sm:py-14 lg:py-20 px-5 sm:px-6 bg-[#faf8f2] min-h-[60vh]">
    <div class="max-w-3xl mx-auto">
    <?php if ($booking === null): ?>
      <div class="text-center bg-white rounded-3xl border border-emerald-900/10 shadow-sm px-6 py-10 sm:p-12">
        <i class="fas fa-magnifying-glass text-4xl text-emerald-600 mb-5" aria-hidden="true"></i>
        <h1 class="serif text-3xl font-bold text-gray-900">Booking not found</h1>
        <p class="text-gray-600 mt-4 leading-relaxed">Check that you copied the whole link. If you need help, <a href="contact.php" class="inline-flex min-h-[44px] items-center text-emerald-700 font-semibold underline underline-offset-4">contact us</a>.</p>
        <a href="book.php" class="inline-flex items-center gap-2 mt-8 min-h-[48px] px-6 bg-emerald-700 text-white font-bold uppercase tracking-wider rounded-full hover:bg-emerald-800">Make a booking</a>
      </div>
    <?php else:
        [$label, $icon, $classes, $hint] = $badges[$booking['status']];
        $isRoom = $booking['unit_type'] === 'room';
        $days = stay_days($booking['start_date'], $booking['end_date']); ?>
      <?php if ($isNew): ?>
      <div role="status" class="mb-6 flex items-start gap-4 rounded-2xl bg-emerald-800 text-white p-5 sm:p-6 shadow-sm">
        <i class="fas fa-paper-plane mt-1 shrink-0" aria-hidden="true"></i>
        <div>
          <p class="font-bold">Request sent!</p>
          <p class="text-sm text-emerald-50 mt-1 leading-relaxed">Save this page's link to check your booking later. It is the only way to see this booking.</p>
        </div>
      </div>
      <?php endif; ?>

      <article class="bg-white rounded-3xl border border-emerald-900/10 shadow-sm overflow-hidden">
        <header class="p-5 sm:p-8 lg:px-10 bg-[#f3f5eb] border-b border-emerald-900/10 flex flex-wrap items-center justify-between gap-5">
          <div>
            <p class="text-xs font-bold uppercase tracking-wider text-emerald-800">Booking reference</p>
            <h1 class="text-3xl sm:text-4xl font-bold text-gray-900 tracking-tight tabular-nums mt-2"><?= h(reference_code((int) $booking['id'])) ?></h1>
          </div>
          <span class="inline-flex shrink-0 items-center gap-2.5 px-4 py-2.5 rounded-full border text-sm font-bold shadow-sm <?= $classes ?>">
            <i class="fas <?= $icon ?>" aria-hidden="true"></i><?= $label ?>
          </span>
        </header>
        <div class="p-5 sm:p-8 lg:p-10 space-y-7">
          <p class="text-gray-600 leading-relaxed"><?= h($hint) ?></p>
          <?php if (!empty($booking['admin_note'])): ?>
          <div class="rounded-2xl bg-[#faf8f2] border border-emerald-900/10 p-5">
            <p class="text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Message from the resort</p>
            <p class="text-gray-800 whitespace-pre-line"><?= h($booking['admin_note']) ?></p>
          </div>
          <?php endif; ?>
          <dl class="grid sm:grid-cols-2 gap-x-8 gap-y-6 text-sm [&_dt]:text-gray-500 [&_dd]:mt-2 [&_dd]:leading-relaxed [&_dd]:break-words">
            <div><dt class="text-gray-400 text-xs uppercase tracking-wider">Accommodation</dt><dd class="font-bold text-gray-900 mt-1"><?= h($booking['unit_name']) ?></dd></div>
            <div><dt class="text-gray-400 text-xs uppercase tracking-wider"><?= $isRoom ? 'Dates' : 'Date' ?></dt><dd class="font-bold text-gray-900 mt-1"><?= h(date('M j, Y', strtotime($booking['start_date']))) ?><?= $isRoom ? ' – ' . h(date('M j, Y', strtotime($booking['end_date']))) : '' ?></dd></div>
            <div><dt class="text-gray-400 text-xs uppercase tracking-wider">Guest</dt><dd class="font-bold text-gray-900 mt-1"><?= h($booking['guest_name']) ?></dd></div>
            <div><dt class="text-gray-400 text-xs uppercase tracking-wider">Guests</dt><dd class="font-bold text-gray-900 mt-1"><?= (int) $booking['adults'] ?> adult(s), <?= (int) $booking['kids'] ?> kid(s)</dd></div>
          </dl>
          <table class="w-full text-sm tabular-nums [&_td:last-child]:whitespace-nowrap [&_td:last-child]:pl-4">
            <caption class="text-left text-xs font-bold uppercase tracking-wider text-emerald-800 mb-3 pt-6 border-t border-emerald-900/10">Price breakdown</caption>
            <tbody class="divide-y divide-gray-100">
              <tr><td class="py-3 text-gray-600"><?= $isRoom ? $days . ' night' . ($days === 1 ? '' : 's') : 'Day use' ?></td><td class="py-3 text-right font-semibold"><?= h(money((float) $booking['unit_total'])) ?></td></tr>
              <tr><td class="py-3 text-gray-600">Entrance fees</td><td class="py-3 text-right font-semibold"><?= h(money((float) $booking['entrance_total'])) ?></td></tr>
            </tbody>
            <tfoot><tr class="border-t-2 border-emerald-100"><td class="pt-5 font-bold text-gray-900">Total</td><td class="pt-5 text-right text-3xl tracking-tight font-bold text-emerald-700"><?= h(money((float) $booking['total'])) ?></td></tr></tfoot>
          </table>
        </div>
        <footer class="bg-[#f3f5eb] border-t border-emerald-900/10 p-5 sm:p-8 flex flex-col sm:flex-row gap-3">
          <button type="button" id="copy-link" class="flex-1 min-h-[52px] px-5 inline-flex items-center justify-center gap-2 bg-emerald-700 text-white text-sm font-bold uppercase tracking-wider rounded-xl hover:bg-emerald-800 transition-colors">
            <i class="fas fa-link" aria-hidden="true"></i><span>Copy link</span>
          </button>
          <a href="book.php" class="flex-1 min-h-[52px] px-5 inline-flex items-center justify-center border-2 border-emerald-900/15 text-emerald-800 text-sm font-bold uppercase tracking-wider rounded-xl hover:bg-white transition-colors">New booking</a>
        </footer>
      </article>
      <script>
        document.getElementById('copy-link').addEventListener('click', async e => {
          const label = e.currentTarget.querySelector('span');
          const url = location.href.replace(/&new=1$/, '');
          try { await navigator.clipboard.writeText(url); label.textContent = 'Link copied'; }
          catch (err) { window.prompt('Copy this link:', url); }
        });
      </script>
    <?php endif; ?>
    </div>
  </section>

<?php public_footer(); ?>
