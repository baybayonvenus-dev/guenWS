<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/public_header.php';
require_once __DIR__ . '/../includes/reservations.php';
require_once __DIR__ . '/../includes/accounts.php';

// Three-step booking flow: 1 Choose, 2 Details, 3 Review. The draft lives in $_SESSION['booking'].
// Anyone can browse step 1; steps 2 and 3 need a signed-in, email-verified account (like lharaws checkout).
start_session();
$account = current_guest();
$today = date('Y-m-d');
$maxDate = date('Y-m-d', strtotime('+' . MAX_DAYS_AHEAD . ' days'));
$units = active_units();
$fees = entrance_fees();
$draft = $_SESSION['booking'] ?? null;
$hasGuest = is_array($draft) && isset($draft['guest_name']);
$errors = [];
$old = [];
$step = max(1, min(3, (int) ($_GET['step'] ?? 1)));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = input_str($_POST, 'action');
    if ($action === 'choose') {
        $unit = find_unit((int) ($_POST['unit_id'] ?? 0));
        $start = input_str($_POST, 'start_date');
        $end = input_str($_POST, 'end_date');
        if ($unit !== null && $unit['type'] === 'cottage') {
            // Cottages are day use: the stay ends the next day.
            $end = parse_date($start) !== null ? date('Y-m-d', strtotime($start . ' +1 day')) : '';
        }
        $adults = (int) filter_var($_POST['adults'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['default' => 0]]);
        $kids = (int) filter_var($_POST['kids'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['default' => 0]]);
        $old = ['unit_id' => $unit['id'] ?? 0, 'start_date' => $start, 'end_date' => $end, 'adults' => $adults, 'kids' => $kids];

        $errors = $unit === null ? ['unit' => 'Pick an accommodation.'] : booking_errors($unit, $start, $end, $adults, $kids, $today);
        if ($unit !== null && !isset($errors['start']) && !isset($errors['end'])) {
            $conflict = confirmed_conflict((int) $unit['id'], $start, $end);
            if ($conflict !== null) {
                $errors['start'] = 'Already booked from ' . date('M j', strtotime($conflict['start_date'])) . ' to '
                    . date('M j', strtotime($conflict['end_date'])) . '. Pick other dates.';
            }
        }
        if ($errors === []) {
            $_SESSION['booking'] = $old + (is_array($draft) ? $draft : []);
            if ($account === null) {
                flash('error', 'Your dates are saved. Sign in or create an account to continue your booking.');
                redirect('login.php?next=' . rawurlencode('book.php?step=2'));
            }
            redirect('book.php?step=2');
        }
        $step = 1;
    } elseif ($action === 'details') {
        $account = require_guest('book.php?step=2');
        if (!is_array($draft)) {
            flash('error', 'Start a new booking.');
            redirect('book.php?step=1');
        }
        $old = [];
        foreach (['guest_name', 'phone', 'notes'] as $key) {
            $old[$key] = input_str($_POST, $key);
        }
        $old['email'] = $account['email']; // bookings use the verified account email
        $errors = guest_errors($old);
        if ($errors === []) {
            $_SESSION['booking'] = $old + $draft;
            redirect('book.php?step=3');
        }
        $step = 2;
    } elseif ($action === 'submit') {
        $account = require_guest('book.php?step=3');
        if (!$hasGuest) {
            flash('error', 'Start a new booking.');
            redirect('book.php?step=1');
        }
        // Refuse a submit whose Review page no longer matches the draft or the current price.
        $draftUnit = find_unit((int) ($draft['unit_id'] ?? 0));
        $reviewed = $draftUnit !== null && parse_date((string) $draft['start_date']) !== null && parse_date((string) $draft['end_date']) !== null
            ? draft_signature($draft, booking_quote($draftUnit, $draft['start_date'], $draft['end_date'], (int) $draft['adults'], (int) $draft['kids'], $fees))
            : '';
        if (!hash_equals($reviewed, input_str($_POST, 'draft_sig'))) {
            flash('error', 'Your booking or its price changed. Please review it again before sending.');
            redirect('book.php?step=3');
        }
        $result = create_reservation(['guest_id' => (int) $account['id'], 'email' => $account['email']] + $draft, $today);
        if ($result['errors'] !== []) {
            $first = reset($result['errors']);
            $backToStep = array_intersect(array_keys($result['errors']), ['unit', 'start', 'end', 'guests']) !== [] ? 1 : 2;
            flash('error', $first);
            redirect('book.php?step=' . $backToStep);
        }
        unset($_SESSION['booking']);
        redirect('status.php?token=' . $result['token'] . '&new=1');
    } else {
        redirect('book.php');
    }
} elseif ($step >= 2 && $account === null) {
    require_guest('book.php?step=' . $step);
} elseif ($step >= 2 && !is_array($draft)) {
    flash('error', 'Start a new booking.');
    redirect('book.php?step=1');
} elseif ($step === 3 && !$hasGuest) {
    redirect('book.php?step=2');
}

$values = $old + (is_array($draft) ? $draft : []);
if ($account !== null) {
    // Prefill step 2 from the account.
    $values += ['guest_name' => $account['name'], 'phone' => $account['phone']];
    $values['email'] = $account['email'];
}
$selectedId = (int) ($values['unit_id'] ?? ($_GET['unit'] ?? ($units[0]['id'] ?? 0)));
if (isset($_GET['unit']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $selectedId = (int) $_GET['unit'];
}
$selected = null;
foreach ($units as $u) {
    if ((int) $u['id'] === $selectedId) {
        $selected = $u;
    }
}
if ($selected === null && $step === 1) {
    $selected = $units[0] ?? null;
}
$flash = take_flash();

/** Field error text under an input. */
function booking_field_error(array $errors, string $key): void
{
    if (isset($errors[$key])) {
        echo '<p id="err-' . h($key) . '" class="mt-2 text-sm text-red-600 flex items-start gap-1.5"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i>' . h($errors[$key]) . '</p>';
    }
}

$input = 'w-full min-h-[48px] px-4 py-3 bg-gray-50 border rounded-xl text-gray-900 focus:outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-500/15 transition';
$label = 'block text-xs font-bold uppercase tracking-wider text-gray-500 mb-2';

public_header('Book Your Stay', 'book');
?>

  <section class="photo-hero border-b border-emerald-900/10" style="--hero:url(../images/page-book.webp)">
    <span class="hero-note">Header photo: AI illustration</span>
    <div class="max-w-6xl mx-auto px-5 sm:px-6 py-10 lg:py-14">
      <p class="uppercase tracking-[0.4em] text-emerald-600 text-xs font-bold mb-3">Reservations</p>
      <h1 class="serif text-4xl md:text-5xl text-gray-900 font-bold">Book Your Stay</h1>
      <ol class="mt-8 grid grid-cols-3 gap-2 sm:gap-5 rounded-2xl border border-emerald-900/10 bg-white/80 p-3 sm:p-5 shadow-sm" aria-label="Booking steps">
        <?php foreach ([1 => 'Choose', 2 => 'Details', 3 => 'Review'] as $n => $name):
            $done = $n < $step; $current = $n === $step; ?>
        <li class="flex flex-col sm:flex-row items-center gap-2 sm:gap-3 py-1"<?= $current ? ' aria-current="step"' : '' ?>>
          <span class="shrink-0 w-10 h-10 rounded-full flex items-center justify-center text-sm font-bold shadow-sm <?= $current ? 'bg-emerald-700 text-white ring-4 ring-emerald-100' : ($done ? 'bg-emerald-600 text-white' : 'bg-white text-gray-500 border border-gray-200') ?>">
            <?php if ($done): ?><i class="fas fa-check" aria-hidden="true"></i><span class="sr-only">Done:</span><?php else: ?><?= $n ?><?php endif; ?>
          </span>
          <span class="text-[10px] sm:text-xs font-bold uppercase tracking-wider <?= $current ? 'text-emerald-800' : 'text-gray-500' ?>"><?= $name ?></span>
          <?php if ($n < 3): ?><span class="hidden sm:block flex-1 h-px rounded-full <?= $done ? 'bg-emerald-500' : 'bg-gray-200' ?>"></span><?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ol>
    </div>
  </section>

  <?php public_flash($flash); ?>

  <section class="py-8 sm:py-12 lg:py-14 px-5 sm:px-6">
    <div class="max-w-6xl mx-auto">
    <?php if ($units === []): ?>
      <div class="max-w-xl mx-auto text-center bg-emerald-50 border border-emerald-100 rounded-3xl p-10">
        <i class="fas fa-house-circle-xmark text-3xl text-emerald-600 mb-4" aria-hidden="true"></i>
        <p class="font-bold text-gray-900">No accommodations are open for booking right now.</p>
        <p class="text-gray-500 text-sm mt-2">Please <a href="contact.php" class="text-emerald-700 font-semibold underline">send us a message</a> instead.</p>
      </div>

    <?php elseif ($step === 1 && $selected !== null):
        $isRoom = $selected['type'] === 'room';
        $monthParam = input_str($_GET, 'month');
        $firstMonth = date('Y-m');
        $lastMonth = date('Y-m', strtotime($firstMonth . '-01 +12 months'));
        $startValue = (string) ($values['start_date'] ?? '');
        $month = valid_month($monthParam) && $monthParam >= $firstMonth && $monthParam <= $lastMonth
            ? $monthParam : (parse_date($startValue) !== null && substr($startValue, 0, 7) >= $firstMonth ? substr($startValue, 0, 7) : $firstMonth);
        $prevMonth = date('Y-m', strtotime($month . '-01 -1 month'));
        $nextMonth = date('Y-m', strtotime($month . '-01 +1 month'));
        $ranges = confirmed_ranges((int) $selected['id'], $today);
        $weeks = calendar_weeks($month, $ranges);
        $amenities = array_filter(array_map('trim', preg_split('/\R/', $selected['amenities']))); ?>

      <h2 class="text-sm font-bold uppercase tracking-wider text-emerald-900 mb-4">1. Pick a room or cottage</h2>
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 mb-8" role="list">
        <?php foreach ($units as $u): $on = (int) $u['id'] === (int) $selected['id']; ?>
        <a role="listitem" href="book.php?unit=<?= (int) $u['id'] ?>&amp;month=<?= h($month) ?>"<?= $on ? ' aria-current="true"' : '' ?>
          class="flex items-center gap-3 p-3 sm:p-4 rounded-2xl border-2 transition-colors shadow-sm <?= $on ? 'border-emerald-600 bg-emerald-50' : 'border-emerald-900/10 hover:border-emerald-300 bg-white' ?>">
          <img src="../<?= h($u['photo'] ?: 'images/cottage4.webp') ?>" alt="" class="w-14 h-14 rounded-xl object-cover shrink-0">
          <span class="min-w-0">
            <span class="block font-bold text-gray-900 truncate"><?= h($u['name']) ?></span>
            <span class="block text-xs text-gray-500"><?= h(money((float) $u['rate'])) ?> / <?= $u['type'] === 'room' ? 'night' : 'day' ?> · <i class="fas fa-users" aria-hidden="true"></i> <?= (int) $u['capacity'] ?></span>
          </span>
          <?php if ($on): ?><i class="fas fa-circle-check text-emerald-600 ml-auto" aria-hidden="true"></i><?php endif; ?>
        </a>
        <?php endforeach; ?>
      </div>
      <?php booking_field_error($errors, 'unit'); ?>

      <div class="grid lg:grid-cols-5 gap-6 lg:gap-8 items-start">
          <div class="lg:col-span-3 lg:col-start-3 lg:row-start-1 rounded-3xl border border-emerald-900/10 shadow-sm bg-white p-4 sm:p-6">
            <div class="flex items-center justify-between gap-3 mb-4 pb-4 border-b border-emerald-900/10">
              <?php if ($month > $firstMonth): ?>
              <a href="book.php?unit=<?= (int) $selected['id'] ?>&amp;month=<?= h($prevMonth) ?>" class="w-11 h-11 shrink-0 rounded-full border border-emerald-100 hover:bg-emerald-50 flex items-center justify-center text-emerald-700 transition-colors" aria-label="Previous month"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
              <?php else: ?><span class="w-11 h-11 shrink-0"></span><?php endif; ?>
              <h3 class="font-bold text-lg text-gray-900"><?= h(date('F Y', strtotime($month . '-01'))) ?></h3>
              <?php if ($month < $lastMonth): ?>
              <a href="book.php?unit=<?= (int) $selected['id'] ?>&amp;month=<?= h($nextMonth) ?>" class="w-11 h-11 shrink-0 rounded-full border border-emerald-100 hover:bg-emerald-50 flex items-center justify-center text-emerald-700 transition-colors" aria-label="Next month"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
              <?php else: ?><span class="w-11 h-11 shrink-0"></span><?php endif; ?>
            </div>
            <table class="w-full text-center text-sm" aria-label="Availability for <?= h($selected['name']) ?>">
              <thead><tr class="text-[11px] uppercase text-gray-500"><?php foreach (['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'] as $d): ?><th class="pb-3 font-semibold"><?= $d ?></th><?php endforeach; ?></tr></thead>
              <tbody>
                <?php foreach ($weeks as $week): ?>
                <tr>
                  <?php foreach ($week as $cell): ?>
                  <td class="p-0.5">
                    <?php if ($cell === null): ?>
                    <span class="block h-9"></span>
                    <?php elseif ($cell['booked']): ?>
                    <span class="flex h-9 items-center justify-center rounded-lg bg-gray-100 text-gray-500 line-through" aria-label="<?= h($cell['date']) ?> booked" title="Booked"><?= $cell['day'] ?></span>
                    <?php elseif ($cell['date'] < $today): ?>
                    <span class="flex h-9 items-center justify-center text-gray-300" aria-label="<?= h($cell['date']) ?> past"><?= $cell['day'] ?></span>
                    <?php else: ?>
                    <span class="flex h-9 items-center justify-center rounded-lg bg-emerald-50 text-emerald-800 font-semibold" aria-label="<?= h($cell['date']) ?> available"><?= $cell['day'] ?></span>
                    <?php endif; ?>
                  </td>
                  <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
            <div class="flex flex-wrap gap-5 mt-4 pt-4 border-t border-emerald-900/10 text-xs text-gray-600">
              <span class="flex items-center gap-1.5"><span class="w-4 h-4 rounded bg-emerald-50 border border-emerald-200 flex items-center justify-center"><i class="fas fa-check text-[9px] text-emerald-700" aria-hidden="true"></i></span>Available</span>
              <span class="flex items-center gap-1.5"><span class="w-4 h-4 rounded bg-gray-100 flex items-center justify-center"><i class="fas fa-minus text-[9px] text-gray-500" aria-hidden="true"></i></span>Booked</span>
            </div>
          </div>
        <form method="POST" action="book.php" class="lg:col-span-3 lg:col-start-3 lg:row-start-2 rounded-3xl border border-emerald-900/10 shadow-sm bg-white p-5 sm:p-8 space-y-6 h-fit" novalidate
          id="choose-form" data-rate="<?= h($selected['rate']) ?>" data-room="<?= $isRoom ? '1' : '0' ?>" data-adult="<?= h((string) $fees['entrance_adult']) ?>" data-kid="<?= h((string) $fees['entrance_kid']) ?>"
          data-capacity="<?= (int) $selected['capacity'] ?>" data-unit="<?= h($selected['name']) ?>" data-booked="<?= h((string) json_encode(array_map(static fn(array $r): array => [$r['start_date'], $r['end_date']], $ranges))) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="choose">
          <input type="hidden" name="unit_id" value="<?= (int) $selected['id'] ?>">
          <h2 class="text-sm font-bold uppercase tracking-wider text-emerald-900 pb-5 border-b border-emerald-900/10">2. Dates and guests</h2>

          <div class="grid sm:grid-cols-2 gap-5">
            <div>
              <label for="start_date" class="<?= $label ?>"><?= $isRoom ? 'Check-in' : 'Date' ?></label>
              <input type="date" id="start_date" name="start_date" required min="<?= h($today) ?>" max="<?= h($maxDate) ?>" value="<?= h($startValue) ?>"
                class="<?= $input ?> <?= isset($errors['start']) ? 'border-red-400' : 'border-gray-200' ?>"<?= isset($errors['start']) ? ' aria-invalid="true" aria-describedby="err-start"' : '' ?>>
              <?php booking_field_error($errors, 'start'); ?>
            </div>
            <?php if ($isRoom): ?>
            <div>
              <label for="end_date" class="<?= $label ?>">Check-out</label>
              <input type="date" id="end_date" name="end_date" required min="<?= h($today) ?>" value="<?= h((string) ($values['end_date'] ?? '')) ?>"
                class="<?= $input ?> <?= isset($errors['end']) ? 'border-red-400' : 'border-gray-200' ?>"<?= isset($errors['end']) ? ' aria-invalid="true" aria-describedby="err-end"' : '' ?>>
              <?php booking_field_error($errors, 'end'); ?>
            </div>
            <?php else: ?>
            <p class="text-sm text-gray-500 self-end pb-3"><i class="fas fa-sun text-amber-500 mr-1" aria-hidden="true"></i>Day use, one day per booking.</p>
            <?php endif; ?>
            <?php foreach ([['adults', 'Adults', 1], ['kids', 'Kids', 0]] as [$key, $text, $min]): ?>
            <div>
              <label for="<?= $key ?>" class="<?= $label ?>"><?= $text ?></label>
              <div class="flex items-center justify-between gap-2 rounded-xl border bg-gray-50/80 p-1.5 <?= isset($errors['guests']) ? 'border-red-400' : 'border-gray-200' ?>" data-stepper>
                <button type="button" data-step="-1" data-target="<?= $key ?>" aria-label="Fewer <?= strtolower($text) ?>" class="w-11 h-11 shrink-0 rounded-lg bg-white border border-gray-200 text-emerald-800 shadow-sm hover:bg-emerald-50 disabled:opacity-40 disabled:cursor-not-allowed transition"><i class="fas fa-minus" aria-hidden="true"></i></button>
                <input type="number" id="<?= $key ?>" name="<?= $key ?>" min="<?= $min ?>" max="<?= (int) $selected['capacity'] ?>" inputmode="numeric" value="<?= (int) ($values[$key] ?? $min) ?>"
                  class="w-full min-w-0 text-center text-xl font-bold text-gray-900 bg-transparent border-0 focus:outline-none focus:ring-0 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"<?= isset($errors['guests']) ? ' aria-invalid="true" aria-describedby="err-guests"' : '' ?>>
                <button type="button" data-step="1" data-target="<?= $key ?>" aria-label="More <?= strtolower($text) ?>" class="w-11 h-11 shrink-0 rounded-lg bg-emerald-700 text-white shadow-sm hover:bg-emerald-800 disabled:opacity-40 disabled:cursor-not-allowed transition"><i class="fas fa-plus" aria-hidden="true"></i></button>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
          <div class="-mt-2" aria-live="polite">
            <div class="flex items-center justify-between text-xs font-semibold mb-1.5">
              <span class="text-gray-500"><i class="fas fa-users text-emerald-600 mr-1" aria-hidden="true"></i><?= h($selected['name']) ?> fits up to <?= (int) $selected['capacity'] ?></span>
              <span id="cap-text" class="text-emerald-800"></span>
            </div>
            <div class="h-2 rounded-full bg-gray-100 overflow-hidden"><div id="cap-bar" class="h-full w-0 rounded-full bg-emerald-500 transition-all duration-300"></div></div>
          </div>
          <?php booking_field_error($errors, 'guests'); ?>

          <div class="rounded-2xl bg-[#f3f5eb] border border-emerald-900/10 p-5 sm:p-6" aria-live="polite">
            <p class="text-xs font-bold uppercase tracking-wider text-emerald-700 mb-2">Estimated total</p>
            <p id="estimate" class="text-3xl sm:text-4xl tracking-tight tabular-nums font-bold text-emerald-800">—</p>
            <p id="estimate-detail" class="text-xs text-emerald-700/80 mt-1">Pick your dates to see the price.</p>
          </div>

          <button type="submit" class="w-full min-h-[52px] bg-emerald-700 text-white font-bold uppercase tracking-wider rounded-xl hover:bg-emerald-800 active:scale-[0.99] transition shadow-lg">
            Continue <i class="fas fa-arrow-right ml-1 text-sm" aria-hidden="true"></i>
          </button>
        </form>
        <div class="lg:col-span-2 lg:col-start-1 lg:row-start-1 lg:row-span-2 rounded-3xl overflow-hidden border border-emerald-900/10 shadow-sm bg-white">
          <img src="../<?= h($selected['photo'] ?: 'images/cottage4.webp') ?>" alt="<?= h($selected['name']) ?>" class="w-full h-64 sm:h-80 lg:h-72 object-cover">
          <div class="p-6 sm:p-7">
            <h3 class="serif text-2xl font-bold text-gray-900"><?= h($selected['name']) ?></h3>
            <p class="text-emerald-700 font-bold text-2xl mt-2"><?= h(money((float) $selected['rate'])) ?> <span class="text-xs font-normal text-gray-500">/ <?= $isRoom ? 'night' : 'day use' ?></span></p>
            <p class="text-sm text-gray-600 mt-4 leading-relaxed"><?= h($selected['description']) ?></p>
            <p class="flex items-center gap-2 text-sm text-gray-600 mt-5 pt-5 border-t border-emerald-900/10"><i class="fas fa-users text-emerald-600" aria-hidden="true"></i>Up to <?= (int) $selected['capacity'] ?> guests</p>
            <ul class="space-y-3 text-sm text-gray-600 mt-4">
              <?php foreach ($amenities as $a): ?><li class="flex items-start gap-2"><i class="fas fa-check-circle text-emerald-500 text-xs mt-1" aria-hidden="true"></i><?= h($a) ?></li><?php endforeach; ?>
            </ul>
          </div>
        </div>
      </div>

      <script>
        (function () {
          const form = document.getElementById('choose-form');
          const rate = parseFloat(form.dataset.rate), isRoom = form.dataset.room === '1';
          const feeAdult = parseFloat(form.dataset.adult), feeKid = parseFloat(form.dataset.kid);
          const capacity = parseInt(form.dataset.capacity, 10), unitName = form.dataset.unit;
          const booked = JSON.parse(form.dataset.booked || '[]'); // confirmed stays: [start, end) pairs
          const peso = n => '₱' + n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
          const fmt = d => new Date(d + 'T00:00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
          const num = el => Math.max(0, parseInt(el.value, 10) || 0);
          // SweetAlert toast when available (assets/ui.js loads it); the server checks everything again on submit.
          function notify(icon, title, text) {
            if (window.Swal) {
              Swal.fire({ toast: true, position: window.innerWidth < 640 ? 'top' : 'top-end', icon, title, text: text || '',
                showConfirmButton: false, showCloseButton: true, timer: 4500, timerProgressBar: true, customClass: { popup: 'lg-swal-toast' } });
            }
          }
          function nextDay(d) { const t = new Date(d + 'T00:00:00Z'); t.setUTCDate(t.getUTCDate() + 1); return t.toISOString().slice(0, 10); }
          function clash() {
            const start = form.start_date.value;
            if (!start) return null;
            const end = isRoom ? form.end_date.value : nextDay(start);
            if (!end || end <= start) return null;
            return booked.find(([s, e]) => start < e && s < end) || null;
          }

          // Guests: steppers, capacity meter, and an automatic cap at the unit's capacity.
          function guests(changed) {
            let adults = Math.max(1, num(form.adults)), kids = num(form.kids);
            if (adults + kids > capacity) {
              if (changed === form.kids) kids = Math.max(0, capacity - adults); else adults = Math.max(1, capacity - kids);
              if (adults + kids > capacity) kids = Math.max(0, capacity - adults);
              notify('warning', unitName + ' fits up to ' + capacity + ' guests', 'We set the number to the maximum.');
            }
            form.adults.value = adults; form.kids.value = kids;
            const total = adults + kids, full = total >= capacity;
            document.getElementById('cap-text').textContent = total + ' / ' + capacity + ' guests' + (full ? ' · full' : '');
            const bar = document.getElementById('cap-bar');
            bar.style.width = Math.min(100, total / capacity * 100) + '%';
            bar.classList.toggle('bg-amber-500', full); bar.classList.toggle('bg-emerald-500', !full);
            form.querySelectorAll('[data-step="1"]').forEach(b => { b.disabled = full; });
            form.querySelector('[data-step="-1"][data-target="adults"]').disabled = adults <= 1;
            form.querySelector('[data-step="-1"][data-target="kids"]').disabled = kids <= 0;
          }
          form.querySelectorAll('[data-step]').forEach(btn => btn.addEventListener('click', () => {
            const input = form[btn.dataset.target];
            input.value = num(input) + parseInt(btn.dataset.step, 10);
            guests(input); update();
          }));
          form.adults.addEventListener('change', () => { guests(form.adults); update(); });
          form.kids.addEventListener('change', () => { guests(form.kids); update(); });

          // Dates: warn at once when they overlap a confirmed stay.
          function dates() {
            const hit = clash();
            [form.start_date, isRoom ? form.end_date : null].forEach(el => { if (el) el.classList.toggle('border-red-400', !!hit); });
            if (hit) notify('error', 'Already booked', 'Booked from ' + fmt(hit[0]) + ' to ' + fmt(hit[1]) + '. Pick other dates.');
          }
          form.start_date.addEventListener('change', dates);
          if (isRoom) form.end_date.addEventListener('change', dates);
          form.addEventListener('submit', e => {
            const hit = clash();
            if (hit) { e.preventDefault(); notify('error', 'Those dates are taken', 'Booked from ' + fmt(hit[0]) + ' to ' + fmt(hit[1]) + '.'); }
          });

          function update() {
            const start = form.start_date.value, end = isRoom ? form.end_date.value : start;
            const adults = num(form.adults), kids = num(form.kids);
            let days = isRoom ? Math.round((new Date(end) - new Date(start)) / 86400000) : (start ? 1 : 0);
            if (isRoom && end && start && form.end_date.min !== start) form.end_date.min = start;
            if (!(days > 0)) { document.getElementById('estimate').textContent = '—'; return; }
            const unitTotal = rate * days, entrance = adults * feeAdult + kids * feeKid;
            document.getElementById('estimate').textContent = peso(unitTotal + entrance);
            document.getElementById('estimate-detail').textContent =
              peso(rate) + ' × ' + days + (isRoom ? (days === 1 ? ' night' : ' nights') : ' day') + ' + ' + peso(entrance) + ' entrance fees';
          }
          form.addEventListener('input', update);
          guests(null);
          update();
        })();
      </script>

    <?php elseif ($step === 2):
        $draftUnit = find_unit((int) $draft['unit_id']); ?>
      <div class="grid lg:grid-cols-5 gap-8">
        <aside class="lg:col-span-2 rounded-3xl border border-emerald-900/10 shadow-sm bg-[#f3f5eb] p-6 sm:p-7 h-fit">
          <p class="text-xs font-bold uppercase tracking-wider text-emerald-800 mb-4">Your choice</p>
          <p class="serif text-2xl font-bold text-gray-900"><?= h($draftUnit['name'] ?? '') ?></p>
          <p class="text-sm text-gray-600 mt-3"><i class="fas fa-calendar text-emerald-600 w-5" aria-hidden="true"></i>
            <?= h(date('D, M j, Y', strtotime($draft['start_date']))) ?><?php if (($draftUnit['type'] ?? '') === 'room'): ?> – <?= h(date('D, M j, Y', strtotime($draft['end_date']))) ?><?php endif; ?></p>
          <p class="text-sm text-gray-600 mt-2"><i class="fas fa-users text-emerald-600 w-5" aria-hidden="true"></i><?= (int) $draft['adults'] ?> adult<?= (int) $draft['adults'] === 1 ? '' : 's' ?>, <?= (int) $draft['kids'] ?> kid<?= (int) $draft['kids'] === 1 ? '' : 's' ?></p>
          <a href="book.php?step=1" class="inline-flex min-h-[44px] items-center gap-2 mt-4 text-sm font-bold text-emerald-700 hover:underline underline-offset-4"><i class="fas fa-pen text-xs" aria-hidden="true"></i>Change</a>
        </aside>

        <form method="POST" action="book.php" class="lg:col-span-3 rounded-3xl border border-emerald-900/10 shadow-sm bg-white p-5 sm:p-8 space-y-6" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="details">
          <h2 class="text-sm font-bold uppercase tracking-wider text-emerald-900 pb-5 border-b border-emerald-900/10">Your details</h2>
          <?php if ($errors !== []): ?>
          <div role="alert" data-flash="error" data-msg="Please fix the highlighted fields." class="flex items-start gap-3 rounded-xl bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i>Please fix the highlighted fields.</div>
          <?php endif; ?>
          <div data-flash="info" data-title="Booking as <?= h($account['email'] ?? '') ?>" data-msg="Updates about this booking go to your account." class="flex items-center gap-3 rounded-xl bg-emerald-50 border border-emerald-100 px-4 py-3 text-sm text-emerald-900">
            <i class="fas fa-circle-user text-lg" aria-hidden="true"></i>
            <span>Booking as <strong><?= h($account['email'] ?? '') ?></strong>. Updates about this booking go to your account.</span>
          </div>
          <?php foreach ([['guest_name', 'Full name', 'text', 'name', 100], ['phone', 'Mobile number', 'tel', 'tel', 20]] as [$key, $text, $type, $auto, $max]): ?>
          <div>
            <label for="<?= $key ?>" class="<?= $label ?>"><?= $text ?></label>
            <input type="<?= $type ?>" id="<?= $key ?>" name="<?= $key ?>" required maxlength="<?= $max ?>" autocomplete="<?= $auto ?>" value="<?= h((string) ($values[$key] ?? '')) ?>"
              class="<?= $input ?> <?= isset($errors[$key]) ? 'border-red-400' : 'border-gray-200' ?>"<?= isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="err-' . $key . '"' : '' ?>>
            <?php booking_field_error($errors, $key); ?>
          </div>
          <?php endforeach; ?>
          <div>
            <label for="notes" class="<?= $label ?>">Notes <span class="normal-case font-normal">(optional)</span></label>
            <textarea id="notes" name="notes" rows="3" maxlength="500" class="<?= $input ?> resize-none <?= isset($errors['notes']) ? 'border-red-400' : 'border-gray-200' ?>" placeholder="Arrival time, special requests…"><?= h((string) ($values['notes'] ?? '')) ?></textarea>
            <?php booking_field_error($errors, 'notes'); ?>
          </div>
          <div class="flex flex-col-reverse sm:flex-row gap-3 pt-2">
            <a href="book.php?step=1" class="sm:w-1/3 min-h-[52px] inline-flex items-center justify-center border-2 border-gray-200 text-gray-600 font-bold uppercase tracking-wider rounded-xl hover:bg-gray-50">Back</a>
            <button type="submit" class="flex-1 min-h-[52px] bg-emerald-700 text-white font-bold uppercase tracking-wider rounded-xl hover:bg-emerald-800 transition shadow-lg">Review booking <i class="fas fa-arrow-right ml-1 text-sm" aria-hidden="true"></i></button>
          </div>
        </form>
      </div>

    <?php elseif ($step === 3):
        $draftUnit = find_unit((int) $draft['unit_id']);
        $quote = $draftUnit !== null ? booking_quote($draftUnit, $draft['start_date'], $draft['end_date'], (int) $draft['adults'], (int) $draft['kids'], $fees) : null;
        $isRoom = ($draftUnit['type'] ?? '') === 'room'; ?>
      <div class="max-w-3xl mx-auto rounded-3xl border border-emerald-900/10 shadow-sm bg-white overflow-hidden">
        <div class="p-5 sm:p-8 lg:p-10">
          <h2 class="serif text-2xl sm:text-3xl font-bold text-gray-900 mb-7 pb-6 border-b border-emerald-900/10">Review your request</h2>
          <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-6 text-sm [&_dt]:text-gray-500 [&_dd]:mt-2 [&_dd]:leading-relaxed [&_dd]:break-words">
            <div><dt class="text-gray-400 text-xs uppercase tracking-wider">Accommodation</dt><dd class="font-bold text-gray-900 mt-1"><?= h($draftUnit['name'] ?? '') ?></dd></div>
            <div><dt class="text-gray-400 text-xs uppercase tracking-wider"><?= $isRoom ? 'Dates' : 'Date' ?></dt><dd class="font-bold text-gray-900 mt-1"><?= h(date('M j, Y', strtotime($draft['start_date']))) ?><?= $isRoom ? ' – ' . h(date('M j, Y', strtotime($draft['end_date']))) : '' ?></dd></div>
            <div><dt class="text-gray-400 text-xs uppercase tracking-wider">Guest</dt><dd class="font-bold text-gray-900 mt-1"><?= h($draft['guest_name']) ?></dd></div>
            <div><dt class="text-gray-400 text-xs uppercase tracking-wider">Contact</dt><dd class="text-gray-700 mt-1 break-all"><?= h($draft['email']) ?><br><?= h($draft['phone']) ?></dd></div>
          </dl>
          <?php if ($quote !== null): ?>
          <table class="w-full mt-8 text-sm tabular-nums [&_td:last-child]:whitespace-nowrap [&_td:last-child]:pl-4">
            <caption class="text-left text-xs font-bold uppercase tracking-wider text-emerald-800 mb-3 pt-6 border-t border-emerald-900/10">Price breakdown</caption>
            <tbody class="divide-y divide-gray-100">
              <tr><td class="py-3 text-gray-600"><?= h(money((float) $draftUnit['rate'])) ?> × <?= $quote['days'] ?> <?= $isRoom ? ($quote['days'] === 1 ? 'night' : 'nights') : 'day' ?></td><td class="py-3 text-right font-semibold"><?= h(money($quote['unit_total'])) ?></td></tr>
              <tr><td class="py-3 text-gray-600">Entrance: <?= (int) $draft['adults'] ?> adult × <?= h(money($fees['entrance_adult'])) ?></td><td class="py-3 text-right font-semibold"><?= h(money((int) $draft['adults'] * $fees['entrance_adult'])) ?></td></tr>
              <tr><td class="py-3 text-gray-600">Entrance: <?= (int) $draft['kids'] ?> kid × <?= h(money($fees['entrance_kid'])) ?></td><td class="py-3 text-right font-semibold"><?= h(money((int) $draft['kids'] * $fees['entrance_kid'])) ?></td></tr>
            </tbody>
            <tfoot><tr class="border-t-2 border-emerald-100"><td class="pt-5 font-bold text-gray-900">Total</td><td class="pt-5 text-right text-3xl tracking-tight font-bold text-emerald-700"><?= h(money($quote['total'])) ?></td></tr></tfoot>
          </table>
          <?php endif; ?>
          <p data-js-hide class="mt-8 flex items-start gap-3 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 p-5 text-sm leading-relaxed">
            <i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i>
            This is a booking request. The resort will confirm it, and you can follow its status on the next page. No payment is taken online.
          </p>
        </div>
        <form method="POST" action="book.php" data-confirm="Send booking request?" data-confirm-text="The resort will confirm it, and you can follow its status on the next page. No payment is taken online." data-confirm-button="Send request" data-confirm-icon="info" class="bg-[#f3f5eb] border-t border-emerald-900/10 p-5 sm:p-8 flex flex-col-reverse sm:flex-row gap-3">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="submit">
          <?php if ($quote !== null): ?><input type="hidden" name="draft_sig" value="<?= h(draft_signature($draft, $quote)) ?>"><?php endif; ?>
          <a href="book.php?step=2" class="sm:w-1/3 min-h-[52px] inline-flex items-center justify-center border-2 border-gray-200 text-gray-600 font-bold uppercase tracking-wider rounded-xl hover:bg-white">Back</a>
          <button type="submit" id="submit-request" class="flex-1 min-h-[52px] bg-emerald-700 text-white font-bold uppercase tracking-wider rounded-xl hover:bg-emerald-800 transition shadow-lg">
            <i class="fas fa-paper-plane mr-1" aria-hidden="true"></i> Submit request
          </button>
        </form>
      </div>
      <script>
        document.querySelector('#submit-request').form.addEventListener('submit', e => {
          const btn = document.getElementById('submit-request');
          btn.disabled = true;
          btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1" aria-hidden="true"></i> Sending…';
        });
      </script>
    <?php endif; ?>
    </div>
  </section>

<?php public_footer(); ?>
