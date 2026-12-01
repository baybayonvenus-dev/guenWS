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
    'pending' => ['Pending', 'fa-hourglass-half', 'bg-amber-100 text-amber-900', 'The resort is reviewing your request. Check back here for updates.'],
    'confirmed' => ['Confirmed', 'fa-circle-check', 'bg-emerald-100 text-emerald-900', 'Your stay is confirmed. See you in the mountains!'],
    'declined' => ['Declined', 'fa-circle-xmark', 'bg-rose-100 text-rose-900', 'Sorry, the resort could not accept this request.'],
];

// Booking voucher: print/save-as-PDF shows only the voucher card.
$print = '<style>
    .voucher-cut { position: relative; border-top: 2px dashed rgba(6, 78, 59, .18); }
    .voucher-cut::before, .voucher-cut::after { content: ""; position: absolute; top: -13px; width: 24px; height: 24px; border-radius: 9999px; background: #faf8f2; }
    .voucher-cut::before { left: -13px; } .voucher-cut::after { right: -13px; }
    @media print {
      @page { margin: 12mm; }
      body { background: #fff !important; }
      #main-header, footer, #backToTop, .no-print, .swal2-container, [data-notification-bell] { display: none !important; }
      .print-area { padding: 0 !important; background: #fff !important; }
      .voucher { box-shadow: none !important; border-color: #d1d5db !important; }
      .voucher-cut::before, .voucher-cut::after { background: #fff; }
      * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
  </style>';

public_header('Booking Status', 'book', $print);
?>

  <section class="print-area py-8 sm:py-12 lg:py-16 px-4 sm:px-6 bg-[#faf8f2] min-h-[60vh]">
    <div class="max-w-3xl mx-auto">
    <?php if ($booking === null): ?>
      <div class="text-center bg-white rounded-3xl border border-emerald-900/10 shadow-sm px-6 py-10 sm:p-12">
        <span class="w-16 h-16 mx-auto rounded-2xl bg-emerald-50 text-emerald-700 grid place-items-center text-2xl mb-5"><i class="fas fa-magnifying-glass" aria-hidden="true"></i></span>
        <h1 class="serif text-3xl font-bold text-gray-900">Booking not found</h1>
        <p class="text-gray-600 mt-4 leading-relaxed">Check that you copied the whole link. If you need help, <a href="contact.php" class="inline-flex min-h-[44px] items-center text-emerald-700 font-semibold underline underline-offset-4">contact us</a>.</p>
        <a href="book.php" class="inline-flex items-center gap-2 mt-8 min-h-[48px] px-6 bg-emerald-700 text-white font-bold uppercase tracking-wider rounded-full hover:bg-emerald-800">Make a booking</a>
      </div>
    <?php else:
        [$label, $icon, $pill, $hint] = $badges[$booking['status']];
        $isRoom = $booking['unit_type'] === 'room';
        $days = stay_days($booking['start_date'], $booking['end_date']);
        $guests = (int) $booking['adults'] + (int) $booking['kids'];
        $steps = [
            ['Request sent', 'fa-paper-plane', true],
            ['Under review', 'fa-magnifying-glass', true],
            [$booking['status'] === 'declined' ? 'Declined' : 'Confirmed', $booking['status'] === 'declined' ? 'fa-circle-xmark' : 'fa-circle-check', $booking['status'] !== 'pending'],
        ]; ?>
      <?php if ($isNew): ?>
      <div role="status" data-flash="success" data-flash-mode="modal" data-title="Request sent!" data-msg="Save this page's link to check your booking later. It is the only way to see this booking." class="no-print mb-6 flex items-start gap-4 rounded-2xl bg-emerald-800 text-white p-5 sm:p-6 shadow-sm">
        <i class="fas fa-paper-plane mt-1 shrink-0" aria-hidden="true"></i>
        <div>
          <p class="font-bold">Request sent!</p>
          <p class="text-sm text-emerald-50 mt-1 leading-relaxed">Save this page's link to check your booking later. It is the only way to see this booking.</p>
        </div>
      </div>
      <?php endif; ?>

      <ol class="no-print grid grid-cols-3 gap-2 mb-6" aria-label="Booking progress">
        <?php foreach ($steps as $i => [$stepLabel, $stepIcon, $done]):
            $declined = $stepLabel === 'Declined'; ?>
        <li class="flex flex-col items-center text-center gap-2">
          <span class="w-11 h-11 rounded-full grid place-items-center text-sm shadow-sm <?= $done ? ($declined ? 'bg-rose-600 text-white' : 'bg-emerald-700 text-white') : 'bg-white border-2 border-dashed border-emerald-900/20 text-emerald-900/40' ?>"><i class="fas <?= $stepIcon ?>" aria-hidden="true"></i></span>
          <span class="text-xs font-bold <?= $done ? 'text-gray-900' : 'text-gray-400' ?>"><?= $stepLabel ?></span>
        </li>
        <?php endforeach; ?>
      </ol>

      <article class="voucher bg-white rounded-3xl border border-emerald-900/10 shadow-lg overflow-hidden" data-filename="Lagalag-<?= h(reference_code((int) $booking['id'])) ?>.pdf">
        <header class="bg-emerald-900 text-white px-5 sm:px-8 py-6 flex flex-wrap items-center justify-between gap-5">
          <div class="flex items-center gap-3">
            <img src="../images/logo-mark.png" alt="" width="48" height="48" class="w-12 h-12 rounded-xl bg-white p-1">
            <span class="leading-none"><span class="logo-word block text-xl tracking-tight">LAGALAG</span><span class="block text-[10px] uppercase tracking-[0.3em] text-emerald-200 mt-1">Mountain Resort</span></span>
          </div>
          <span class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-sm font-bold <?= $pill ?>"><i class="fas <?= $icon ?>" aria-hidden="true"></i><?= $label ?></span>
        </header>

        <div class="relative h-40 sm:h-52 bg-emerald-50">
          <img src="../<?= h($booking['unit_photo'] ?: 'images/cottage4.webp') ?>" alt="<?= h($booking['unit_name']) ?>" class="absolute inset-0 w-full h-full object-cover">
          <div class="absolute inset-x-0 bottom-0 bg-emerald-950/70 px-5 sm:px-8 py-3 flex flex-wrap items-end justify-between gap-2 text-white">
            <div>
              <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-emerald-200">Booking reference</p>
              <h1 class="text-3xl sm:text-4xl font-bold tracking-tight tabular-nums"><?= h(reference_code((int) $booking['id'])) ?></h1>
            </div>
            <p class="serif text-xl sm:text-2xl font-bold"><?= h($booking['unit_name']) ?></p>
          </div>
        </div>

        <div class="p-5 sm:p-8 space-y-6">
          <p class="flex items-start gap-3 text-gray-700 leading-relaxed"><i class="fas fa-circle-info text-emerald-600 mt-1" aria-hidden="true"></i><?= h($hint) ?></p>
          <?php if (!empty($booking['admin_note'])): ?>
          <div class="flex gap-3 rounded-2xl bg-[#faf8f2] border border-emerald-900/10 p-5">
            <span class="w-10 h-10 shrink-0 rounded-xl bg-emerald-100 text-emerald-800 grid place-items-center"><i class="fas fa-comment-dots" aria-hidden="true"></i></span>
            <div>
              <p class="text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Message from the resort</p>
              <p class="text-gray-800 whitespace-pre-line"><?= h($booking['admin_note']) ?></p>
            </div>
          </div>
          <?php endif; ?>

          <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <?php foreach ([
                [$isRoom ? 'fa-bed' : 'fa-umbrella-beach', 'Accommodation', $booking['unit_name'] . ' · ' . ($isRoom ? 'Room' : 'Cottage')],
                ['fa-calendar-days', $isRoom ? 'Check-in' : 'Date', date('D, M j, Y', strtotime($booking['start_date']))],
                [$isRoom ? 'fa-calendar-check' : 'fa-sun', $isRoom ? 'Check-out' : 'Stay', $isRoom ? date('D, M j, Y', strtotime($booking['end_date'])) . ' · ' . $days . ' night' . ($days === 1 ? '' : 's') : 'Day use'],
                ['fa-user', 'Guest', $booking['guest_name']],
                ['fa-user-group', 'Guests', (int) $booking['adults'] . ' adult' . ((int) $booking['adults'] === 1 ? '' : 's') . ', ' . (int) $booking['kids'] . ' kid' . ((int) $booking['kids'] === 1 ? '' : 's') . ' · ' . $guests . ' total'],
                ['fa-clock', 'Requested', date('M j, Y · g:i A', strtotime($booking['created_at']))],
            ] as [$rowIcon, $rowLabel, $rowValue]): ?>
            <div class="flex items-center gap-3 rounded-2xl border border-gray-100 bg-gray-50/60 p-4 min-w-0">
              <span class="w-10 h-10 shrink-0 rounded-xl bg-white text-emerald-700 grid place-items-center shadow-sm"><i class="fas <?= $rowIcon ?>" aria-hidden="true"></i></span>
              <div class="min-w-0">
                <dt class="text-[11px] font-bold uppercase tracking-wider text-gray-400"><?= $rowLabel ?></dt>
                <dd class="font-bold text-gray-900 break-words"><?= h($rowValue) ?></dd>
              </div>
            </div>
            <?php endforeach; ?>
          </dl>
        </div>

        <div class="voucher-cut mx-5 sm:mx-8"></div>

        <div class="p-5 sm:p-8">
          <table class="w-full text-sm tabular-nums [&_td:last-child]:whitespace-nowrap [&_td:last-child]:pl-4">
            <caption class="text-left text-xs font-bold uppercase tracking-wider text-emerald-800 mb-3"><i class="fas fa-receipt mr-1.5" aria-hidden="true"></i>Price breakdown</caption>
            <tbody class="divide-y divide-gray-100">
              <tr><td class="py-3 text-gray-600"><i class="fas fa-moon text-emerald-600 w-5" aria-hidden="true"></i><?= $isRoom ? $days . ' night' . ($days === 1 ? '' : 's') . ' × ' . h(money((float) $booking['unit_total'] / max(1, $days))) : 'Day use' ?></td><td class="py-3 text-right font-semibold"><?= h(money((float) $booking['unit_total'])) ?></td></tr>
              <tr><td class="py-3 text-gray-600"><i class="fas fa-ticket text-emerald-600 w-5" aria-hidden="true"></i>Entrance fees · <?= $guests ?> guest<?= $guests === 1 ? '' : 's' ?></td><td class="py-3 text-right font-semibold"><?= h(money((float) $booking['entrance_total'])) ?></td></tr>
            </tbody>
            <tfoot><tr class="border-t-2 border-emerald-100"><td class="pt-5 font-bold text-gray-900">Total</td><td class="pt-5 text-right text-3xl tracking-tight font-bold text-emerald-700"><?= h(money((float) $booking['total'])) ?></td></tr></tfoot>
          </table>
          <p class="mt-4 text-xs text-gray-500"><i class="fas fa-shield-halved text-emerald-600 mr-1" aria-hidden="true"></i>No payment is taken online.</p>
        </div>

        <footer class="no-print bg-[#f3f5eb] border-t border-emerald-900/10 p-5 sm:p-6 grid grid-cols-1 sm:grid-cols-3 gap-3">
          <button type="button" id="save-pdf" class="min-h-[52px] px-5 inline-flex items-center justify-center gap-2 bg-emerald-700 text-white text-sm font-bold rounded-xl hover:bg-emerald-800 transition-colors">
            <i class="fas fa-file-arrow-down" aria-hidden="true"></i><span>Download PDF</span>
          </button>
          <button type="button" id="copy-link" class="min-h-[52px] px-5 inline-flex items-center justify-center gap-2 bg-white border-2 border-emerald-900/15 text-emerald-800 text-sm font-bold rounded-xl hover:bg-emerald-50 transition-colors">
            <i class="fas fa-link" aria-hidden="true"></i><span>Copy link</span>
          </button>
          <a href="book.php" class="min-h-[52px] px-5 inline-flex items-center justify-center gap-2 bg-white border-2 border-emerald-900/15 text-emerald-800 text-sm font-bold rounded-xl hover:bg-emerald-50 transition-colors">
            <i class="fas fa-calendar-plus" aria-hidden="true"></i>New booking
          </a>
        </footer>
      </article>
      <script>
        // Download PDF: draws the voucher to an image (html2canvas) and saves it as an A4 PDF file (jsPDF).
        // Both libraries are self-hosted in assets/vendor and load only on the first click.
        const loadScript = src => new Promise((resolve, reject) => {
          const s = document.createElement('script');
          s.src = src; s.onload = resolve; s.onerror = reject;
          document.head.appendChild(s);
        });
        document.getElementById('save-pdf').addEventListener('click', async e => {
          const btn = e.currentTarget, label = btn.querySelector('span'), text = label.textContent;
          btn.disabled = true; label.textContent = 'Preparing PDF…';
          try {
            if (!window.html2canvas) await loadScript('../assets/vendor/html2canvas.min.js');
            if (!window.jspdf) await loadScript('../assets/vendor/jspdf.umd.min.js');
            const voucher = document.querySelector('.voucher');
            const canvas = await html2canvas(voucher, {
              scale: 2, useCORS: true, backgroundColor: '#ffffff',
              windowWidth: 1200, // lay the copy out like a desktop screen, even on a phone
              ignoreElements: el => el.classList && el.classList.contains('no-print'),
              onclone: doc => {
                const copy = doc.querySelector('.voucher');
                copy.style.width = '720px';
                copy.style.boxShadow = 'none';
                // Plain dashed line in the PDF: html2canvas misplaces the ticket notch pseudo-elements.
                doc.querySelectorAll('.voucher-cut').forEach(cut => { cut.className = ''; cut.style.cssText = 'margin: 0 32px; border-top: 2px dashed rgba(6, 78, 59, .18);'; });
                // html2canvas spaces tight or tabular digits oddly ("₱61 0.00"), and ignores object-fit.
                doc.querySelectorAll('.voucher .tracking-tight, .voucher .tabular-nums').forEach(el => { el.style.letterSpacing = 'normal'; el.style.fontVariantNumeric = 'normal'; });
                doc.querySelectorAll('.voucher img.object-cover').forEach(img => {
                  const div = doc.createElement('div');
                  div.className = img.className;
                  div.style.background = 'url("' + img.currentSrc + '") center / cover no-repeat';
                  img.replaceWith(div);
                });
              }
            });
            const pdf = new window.jspdf.jsPDF({ unit: 'mm', format: 'a4' });
            const margin = 12, maxW = 210 - margin * 2, maxH = 297 - margin * 2;
            const ratio = Math.min(maxW / canvas.width, maxH / canvas.height);
            const w = canvas.width * ratio, h = canvas.height * ratio;
            pdf.addImage(canvas.toDataURL('image/jpeg', 0.92), 'JPEG', (210 - w) / 2, margin, w, h);
            pdf.save(voucher.dataset.filename);
            if (window.Swal) Swal.fire({ toast: true, position: window.innerWidth < 640 ? 'top' : 'top-end', icon: 'success', iconColor: '#047857', title: 'PDF downloaded', text: voucher.dataset.filename, showConfirmButton: false, timer: 2500, timerProgressBar: true, customClass: { popup: 'lg-swal-toast' } });
          } catch (err) {
            console.error(err);
            window.print(); // fallback: the browser's own "Save as PDF"
          } finally {
            btn.disabled = false; label.textContent = text;
          }
        });
        document.getElementById('copy-link').addEventListener('click', async e => {
          const label = e.currentTarget.querySelector('span');
          const url = location.href.replace(/&new=1$/, '');
          try {
            await navigator.clipboard.writeText(url);
            label.textContent = 'Link copied';
            if (window.Swal) Swal.fire({ toast: true, position: window.innerWidth < 640 ? 'top' : 'top-end', icon: 'success', iconColor: '#047857', title: 'Link copied', text: 'Keep it to check this booking later.', showConfirmButton: false, timer: 2500, timerProgressBar: true, customClass: { popup: 'lg-swal-toast' } });
          } catch (err) { window.prompt('Copy this link:', url); }
        });
      </script>
    <?php endif; ?>
    </div>
  </section>

<?php public_footer(); ?>
