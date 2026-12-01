<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/public_header.php';
require_once __DIR__ . '/../includes/units.php';

$units = active_units();
$fees = entrance_fees();

public_header('Services', 'services');
?>

  <section class="photo-hero relative py-24 sm:py-28 lg:py-36 border-b border-emerald-900/10 overflow-hidden" style="--hero:url(../images/page-services.webp)">
    <span class="hero-note">Header photo: AI illustration</span>
    <div class="absolute top-0 left-0 w-[500px] h-[500px] bg-emerald-100/40 rounded-full blur-3xl -translate-x-1/4 -translate-y-1/4 pointer-events-none"></div>
    <div class="max-w-4xl mx-auto px-6 text-center relative z-10">
      <span class="reveal inline-block uppercase tracking-[0.4em] text-emerald-600 text-xs font-bold mb-4">What We Offer</span>
      <h1 class="reveal serif text-5xl md:text-7xl text-gray-900 mb-6 font-bold">Our Services</h1>
      <p class="reveal text-gray-600 text-base sm:text-lg leading-relaxed max-w-2xl mx-auto">From cozy accommodations to mountain adventures,
        we provide everything you need for an unforgettable escape into nature.</p>
    </div>
  </section>

  <section class="py-16 lg:py-24" id="accommodations">
    <div class="max-w-7xl mx-auto px-6">
      <div class="text-center mb-14 reveal">
        <span class="text-emerald-600 font-bold tracking-[0.3em] uppercase text-[10px]">Rest &amp; Recharge</span>
        <h2 class="serif text-4xl md:text-5xl text-gray-900 mt-3 font-bold">Rooms &amp; Cottages</h2>
        <p class="text-gray-500 mt-4 max-w-2xl mx-auto">Pick a room for an overnight stay or an open cottage for a day trip. Check the calendar and send a booking request in three quick steps.</p>
      </div>

      <?php if ($units === []): ?>
      <div class="max-w-xl mx-auto text-center bg-emerald-50 border border-emerald-100 rounded-3xl p-10">
        <i class="fas fa-house-circle-xmark text-3xl text-emerald-600 mb-4" aria-hidden="true"></i>
        <p class="font-bold text-gray-900">No accommodations available right now.</p>
        <p class="text-gray-500 text-sm mt-2">Please check back soon or <a href="contact.php" class="text-emerald-700 font-semibold underline">contact us</a>.</p>
      </div>
      <?php else: ?>
      <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-8">
        <?php foreach ($units as $i => $unit):
            $isRoom = $unit['type'] === 'room';
            $amenities = array_slice(array_filter(array_map('trim', preg_split('/\R/', $unit['amenities']))), 0, 3); ?>
        <article class="reveal service-card bg-white rounded-3xl overflow-hidden border border-emerald-900/10 shadow-sm hover:shadow-xl flex flex-col" style="transition-delay: <?= ($i % 3) * 100 ?>ms;">
          <div class="relative h-64 overflow-hidden">
            <img src="../<?= h($unit['photo'] ?: 'images/cottage4.webp') ?>" alt="<?= h($unit['name']) ?>" loading="lazy" class="w-full h-full object-cover hover:scale-110 transition duration-700">
            <span class="absolute top-4 left-4 inline-flex items-center gap-1.5 bg-white/95 text-emerald-800 text-[11px] font-bold uppercase tracking-wider px-3 py-1.5 rounded-full shadow">
              <i class="fas <?= $isRoom ? 'fa-bed' : 'fa-umbrella-beach' ?>" aria-hidden="true"></i><?= $isRoom ? 'Overnight room' : 'Day-use cottage' ?>
            </span>
          </div>
          <div class="p-6 sm:p-7 flex flex-col flex-1">
            <h3 class="serif text-2xl text-gray-900 font-bold"><?= h($unit['name']) ?></h3>
            <p class="flex items-center gap-2 text-sm text-gray-500 mt-2"><i class="fas fa-users text-emerald-600" aria-hidden="true"></i>Up to <?= (int) $unit['capacity'] ?> guests</p>
            <ul class="space-y-2 text-sm text-gray-500 mt-4 flex-1">
              <?php foreach ($amenities as $amenity): ?>
              <li class="flex items-start gap-2"><i class="fas fa-check-circle text-emerald-500 text-xs mt-1" aria-hidden="true"></i><span><?= h($amenity) ?></span></li>
              <?php endforeach; ?>
            </ul>
            <div class="pt-5 mt-6 border-t border-emerald-900/10 flex flex-wrap items-center justify-between gap-4">
              <p class="text-emerald-700 font-bold text-2xl tabular-nums"><?= h(money((float) $unit['rate'])) ?> <span class="text-xs font-normal text-gray-500">/ <?= $isRoom ? 'Overnight' : 'Day Use' ?></span></p>
              <a href="book.php?unit=<?= (int) $unit['id'] ?>"
                class="shrink-0 whitespace-nowrap inline-flex items-center justify-center gap-2 min-h-[48px] px-5 bg-emerald-700 text-white text-xs font-bold uppercase tracking-wider rounded-xl hover:bg-emerald-800 transition-colors duration-200">
                View Details <i class="fas fa-arrow-right text-[10px]" aria-hidden="true"></i>
              </a>
            </div>
          </div>
        </article>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </section>

  <section class="py-16 lg:py-24 bg-[#f3f5eb]">
    <div class="max-w-6xl mx-auto px-6">
      <div class="grid lg:grid-cols-2 gap-12 lg:gap-16 items-center">
        <div class="reveal order-2 lg:order-1 space-y-6">
          <div class="flex items-center gap-3 mb-2">
            <div class="w-10 h-10 rounded-xl bg-emerald-100 flex items-center justify-center text-emerald-600">
              <i class="fas fa-utensils text-lg"></i>
            </div>
            <span class="text-emerald-600 font-bold tracking-widest text-xs uppercase">Cook, Eat, & Enjoy</span>
          </div>
          <h2 class="text-4xl lg:text-5xl serif text-gray-900 leading-tight">Bring Your Own Food & Cook Freely</h2>
          <p class="text-gray-500 text-lg leading-relaxed">
            Enjoy the freedom to prepare your own meals during your stay. Guests are welcome to bring their own food and
            use our designated cooking areas, perfect for bonding moments with family and friends.
          </p>
          <div class="grid grid-cols-2 gap-4 pt-4">
            <div class="bg-white rounded-xl p-4 border border-gray-100">
              <i class="fas fa-fire text-emerald-500 mb-2"></i>
              <p class="text-sm font-bold text-gray-900">Cooking Areas</p>
              <p class="text-xs text-gray-400 mt-1">Shared grill & stove stations</p>
            </div>
            <div class="bg-white rounded-xl p-4 border border-gray-100">
              <i class="fas fa-sink text-emerald-500 mb-2"></i>
              <p class="text-sm font-bold text-gray-900">Clean Up</p>
              <p class="text-xs text-gray-400 mt-1">Washing stations provided</p>
            </div>
          </div>
        </div>
        <div class="reveal order-1 lg:order-2 relative group">
          <div
            class="absolute -inset-3 bg-emerald-100/50 rounded-[2rem] -rotate-1 group-hover:-rotate-2 transition-transform duration-700">
          </div>
          <div class="overflow-hidden rounded-3xl shadow-2xl relative">
            <img src="../images/gallery4.webp"
              class="hover:scale-110 transition duration-700 w-full h-[350px] lg:h-[450px] object-cover"
              alt="Food Service">
          </div>
        </div>
      </div>
    </div>
  </section>

  <section class="py-16 lg:py-24">
    <div class="max-w-7xl mx-auto px-6">
      <div class="text-center mb-16 reveal">
        <span class="text-emerald-600 font-bold tracking-[0.3em] uppercase text-[10px]">Things to do</span>
        <h2 class="serif text-4xl md:text-5xl text-gray-900 mt-3 font-bold">Activities &amp; Experiences</h2>
        <p class="text-gray-500 mt-4 max-w-2xl mx-auto">Explore the natural wonders of Hamtic with our curated outdoor
          experiences.</p>
      </div>

      <?php
      // Things to do: one photo per activity, no photo used twice. AI illustrations are labelled like on the gallery page.
      $activities = [
          ['Mountain Hiking', 'adventure', 'fa-person-hiking', 'hiking.webp', 'Guided treks through scenic trails with panoramic viewdecks and the famous sea of clouds.', 'Included with entry', true, false],
          ['Spring Pool Access', 'water', 'fa-water', 'gallery6.webp', 'Natural spring-fed pools, chemical-free and constantly refreshed.', 'Included with entry', false, false],
          ['Recreational Activities', 'relax', 'fa-volleyball', 'gallery2.webp', 'Karaoke, a sports court for basketball and volleyball, and billiards for casual play.', 'Included with entry', false, false],
          ['Sea of Clouds Sunrise', 'adventure', 'fa-cloud-sun', 'ai-sea-of-clouds.webp', 'Catch dawn from the ridge as low clouds fill the valleys below.', '', true, true],
          ['Forest Trekking', 'adventure', 'fa-tree', 'ai-forest-trail.webp', 'Fern-lined forest paths with cool shade and birdsong.', '', false, true],
          ['Stargazing Nights', 'relax', 'fa-star', 'ai-starry-ridge.webp', 'Dark mountain skies, far from city lights, for the Milky Way.', '', false, true],
          ['Boodle Picnic', 'food', 'fa-utensils', 'ai-boodle-picnic.webp', 'Bring your own food and share a boodle feast on banana leaves.', '', false, true],
          ['Picnic Grounds', 'food', 'fa-umbrella-beach', 'tables.webp', 'Shaded tables on the lawn for family meals and gatherings.', '', false, false],
          ['Poolside Lounging', 'water', 'fa-umbrella', 'outstorygallery.webp', 'Colorful umbrellas and palm shade right beside the pool.', '', false, false],
          ['Family Pool', 'water', 'fa-person-swimming', 'pool1.webp', 'Open-air pool with floaters, framed by coconut trees.', '', false, false],
          ['Mountain Coffee', 'food', 'fa-mug-hot', 'ai-coffee-view.webp', 'Slow mornings with a warm cup and misty ridges in view.', '', false, true],
          ['Golden Hour Walks', 'relax', 'fa-sun', 'moutain.webp', 'Evening strolls across open fields as the sun goes down.', '', false, false],
          ['Garden Ride', 'adventure', 'fa-bicycle', 'gallery3.webp', 'Explore the green grounds on two wheels.', '', false, false],
      ];
      $categories = ['all' => 'All', 'adventure' => 'Adventure', 'water' => 'Pools', 'food' => 'Food & picnic', 'relax' => 'Relax'];
      ?>
      <div class="flex flex-wrap justify-center gap-2 mb-10" role="group" aria-label="Filter activities" data-activity-filters style="display:none">
        <?php foreach ($categories as $key => $label): ?>
        <button type="button" data-filter="<?= $key ?>" aria-pressed="<?= $key === 'all' ? 'true' : 'false' ?>" class="min-h-[44px] px-5 rounded-full border text-sm font-bold transition-colors border-emerald-900/15 text-emerald-900 hover:bg-emerald-50 aria-pressed:bg-emerald-700 aria-pressed:text-white aria-pressed:border-emerald-700"><?= h($label) ?></button>
        <?php endforeach; ?>
      </div>

      <div class="grid sm:grid-cols-2 lg:grid-cols-3 lg:grid-flow-dense gap-6">
        <?php foreach ($activities as [$name, $cat, $icon, $photo, $text, $tag, $wide, $ai]): ?>
        <article data-activity="<?= $cat ?>" class="service-card group bg-white rounded-3xl overflow-hidden border border-emerald-900/10 shadow-sm hover:shadow-xl flex flex-col<?= $wide ? ' lg:col-span-2' : '' ?>">
          <div class="relative h-56 overflow-hidden bg-emerald-50">
            <img src="../images/<?= $photo ?>" alt="<?= h($name) ?>" loading="lazy" decoding="async" class="w-full h-full object-cover group-hover:scale-105 transition duration-700">
            <span class="absolute top-4 left-4 w-11 h-11 rounded-2xl bg-white/95 text-emerald-700 grid place-items-center shadow"><i class="fas <?= $icon ?>" aria-hidden="true"></i></span>
            <?php if ($ai): ?><span class="absolute bottom-3 right-3 px-2.5 py-1 rounded-full bg-black/55 text-white text-[10px] font-semibold">AI illustration</span><?php endif; ?>
          </div>
          <div class="p-6 flex flex-col gap-2 flex-1">
            <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-emerald-600"><?= h($categories[$cat]) ?></p>
            <h3 class="text-xl font-bold text-gray-900"><?= h($name) ?></h3>
            <p class="text-gray-500 text-sm leading-relaxed"><?= h($text) ?></p>
            <?php if ($tag !== ''): ?><span class="mt-auto pt-2 inline-flex items-center gap-1.5 text-emerald-700 font-bold text-sm"><i class="fas fa-circle-check" aria-hidden="true"></i><?= h($tag) ?></span><?php endif; ?>
          </div>
        </article>
        <?php endforeach; ?>
      </div>
      <script>
        // Category chips appear only with JavaScript; without it every activity stays visible.
        (function () {
          var bar = document.querySelector('[data-activity-filters]');
          if (!bar) return;
          bar.style.display = '';
          bar.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-filter]');
            if (!btn) return;
            bar.querySelectorAll('[data-filter]').forEach(function (b) { b.setAttribute('aria-pressed', String(b === btn)); });
            document.querySelectorAll('[data-activity]').forEach(function (card) {
              card.style.display = btn.dataset.filter === 'all' || card.dataset.activity === btn.dataset.filter ? '' : 'none';
            });
          });
        })();
      </script>
    </div>
  </section>

  <section class="py-24 lg:py-32 bg-emerald-900 relative overflow-hidden">
    <div class="absolute top-0 right-0 w-[500px] h-[500px] bg-emerald-600/20 rounded-full blur-[120px] pointer-events-none"></div>
    <div class="max-w-4xl mx-auto px-6 relative z-10">
      <div class="reveal bg-white/5 backdrop-blur-sm rounded-[2.5rem] p-8 md:p-12 lg:p-16 text-white shadow-2xl border border-white/10">
        <div class="text-center mb-10">
          <span class="text-emerald-300 text-xs uppercase tracking-[0.3em] font-bold">Transparent Rates</span>
          <h2 class="serif text-3xl md:text-4xl mt-2 font-bold">Quick Pricing Guide</h2>
        </div>
        <div class="space-y-3">
          <div class="pricing-row flex justify-between items-center py-3 px-2 border-b border-emerald-800/50">
            <span class="flex items-center gap-3 text-emerald-100"><i class="fas fa-user text-emerald-400 text-sm" aria-hidden="true"></i>Entrance Fee (Adult)</span>
            <span class="font-bold text-lg"><?= h(money($fees['entrance_adult'])) ?></span>
          </div>
          <div class="pricing-row flex justify-between items-center py-3 px-2 border-b border-emerald-800/50">
            <span class="flex items-center gap-3 text-emerald-100"><i class="fas fa-child text-emerald-400 text-sm" aria-hidden="true"></i>Entrance Fee (Kids)</span>
            <span class="font-bold text-lg"><?= h(money($fees['entrance_kid'])) ?></span>
          </div>
          <?php foreach ($units as $unit): $isRoom = $unit['type'] === 'room'; ?>
          <div class="pricing-row flex justify-between items-center py-3 px-2 border-b border-emerald-800/50">
            <span class="flex items-center gap-3 text-emerald-100"><i class="fas <?= $isRoom ? 'fa-bed' : 'fa-home' ?> text-emerald-400 text-sm" aria-hidden="true"></i><?= h($unit['name']) ?> (<?= $isRoom ? 'Overnight' : 'Day Use' ?>)</span>
            <span class="font-bold text-lg"><?= h(money((float) $unit['rate'])) ?></span>
          </div>
          <?php endforeach; ?>
        </div>
        <div class="mt-10 pt-6 border-t border-emerald-800/30 flex flex-col md:flex-row items-center justify-between gap-4">
          <p class="text-emerald-300/70 text-sm italic">*Prices may change during holidays and peak seasons.</p>
          <a href="contact.php" class="inline-flex min-h-[48px] items-center justify-center gap-2 px-6 py-3 bg-white text-emerald-900 text-sm font-bold uppercase tracking-wider rounded-xl hover:bg-emerald-50 transition-colors duration-200">
            <i class="fas fa-phone text-xs" aria-hidden="true"></i> Inquire Now
          </a>
        </div>
      </div>
    </div>
  </section>

  <section class="py-16 lg:py-24 bg-[#faf8f2] px-6">
    <div class="max-w-4xl mx-auto text-center reveal">
      <h2 class="serif text-4xl md:text-5xl text-gray-900 mb-6">Ready for Your Mountain Escape?</h2>
      <p class="text-gray-500 text-lg mb-10 max-w-2xl mx-auto">Whether it's a day trip or an overnight adventure, we have everything you need for a memorable stay.</p>
      <div class="flex flex-col sm:flex-row gap-4 justify-center">
        <a href="book.php" class="inline-flex items-center justify-center gap-2 px-8 py-4 bg-emerald-700 text-white font-bold uppercase tracking-wider rounded-full hover:bg-emerald-800 hover:scale-105 active:scale-95 transition-all duration-200 shadow-lg">
          <i class="fas fa-calendar-check" aria-hidden="true"></i> Book Your Stay
        </a>
        <a href="gallery.php" class="inline-flex items-center justify-center gap-2 px-8 py-4 border-2 border-emerald-700 text-emerald-700 font-bold uppercase tracking-wider rounded-full hover:bg-emerald-700 hover:text-white transition-all duration-200">
          <i class="fas fa-images" aria-hidden="true"></i> View Gallery
        </a>
      </div>
    </div>
  </section>

<?php public_footer(); ?>
