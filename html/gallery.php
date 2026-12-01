<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/public_header.php';
require_once __DIR__ . '/../includes/content.php';

$photos = gallery_photos();

$extraHead = <<<'HTML'
  <style>
    .gallery-item { position: relative; overflow: hidden; border-radius: 1.5rem; cursor: pointer; display: block; width: 100%; text-align: left; transition: opacity .3s ease, transform .3s ease; }
    .gallery-item img { transition: transform 0.8s cubic-bezier(0.2, 1, 0.3, 1); }
    .gallery-item:hover img, .gallery-item:focus-visible img { transform: scale(1.1); }
    .gallery-item:focus-visible { outline: 3px solid #34d399; outline-offset: 3px; }
    .gallery-overlay { position: absolute; inset: 0; background: linear-gradient(to top, rgba(4, 120, 87, 0.8) 0%, transparent 50%); opacity: 0; transition: opacity 0.4s ease; display: flex; align-items: flex-end; padding: 1.5rem; }
    .gallery-item:hover .gallery-overlay, .gallery-item:focus-visible .gallery-overlay { opacity: 1; }
    @media (hover: none) { .gallery-overlay { opacity: 1; } }
    #lightbox.hidden { display: none; }
    #lightbox:not(.hidden) { display: flex; }
  </style>
HTML;

public_header('Gallery', 'gallery', $extraHead);
?>

  <section class="photo-hero relative py-24 sm:py-28 lg:py-36 border-b border-emerald-900/10 overflow-hidden" style="--hero:url(../images/page-gallery.webp)">
    <span class="hero-note">Header photo: AI illustration</span>
    <div class="absolute top-0 left-0 w-[500px] h-[500px] bg-emerald-100/40 rounded-full blur-3xl -translate-x-1/4 -translate-y-1/4 pointer-events-none"></div>
    <div class="max-w-4xl mx-auto px-6 text-center relative z-10">
      <span class="reveal inline-block uppercase tracking-[0.4em] text-emerald-600 text-xs font-bold mb-4">Visual Stories</span>
      <h1 class="reveal serif text-5xl md:text-7xl text-gray-900 mb-6 font-bold">Captured Moments</h1>
      <p class="reveal text-gray-600 text-base sm:text-lg leading-relaxed max-w-2xl mx-auto mb-8">Every frame tells a story of nature's beauty, from misty sunrises to starlit mountain evenings.</p>
      <div class="reveal flex flex-wrap justify-center gap-2 sm:gap-3" role="group" aria-label="Filter photos">
        <button type="button" data-filter="all" aria-pressed="true"
          class="filter-btn min-h-[48px] px-5 sm:px-6 py-2.5 bg-emerald-700 text-white rounded-full text-xs sm:text-sm font-bold uppercase tracking-wider transition-colors duration-200 hover:shadow-sm">All Photos</button>
        <?php foreach (GALLERY_CATEGORIES as $key => $label): ?>
        <button type="button" data-filter="<?= h($key) ?>" aria-pressed="false"
          class="filter-btn min-h-[48px] px-5 sm:px-6 py-2.5 bg-white text-emerald-700 border-2 border-emerald-100 rounded-full text-xs sm:text-sm font-bold uppercase tracking-wider transition-colors duration-200 hover:shadow-sm hover:border-emerald-300"><?= h($label) ?></button>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section class="py-16 lg:py-24">
    <div class="max-w-7xl mx-auto px-6">
      <?php if ($photos === []): ?>
      <div class="max-w-xl mx-auto text-center bg-emerald-50 border border-emerald-100 rounded-3xl p-10">
        <i class="fas fa-image text-3xl text-emerald-600 mb-4" aria-hidden="true"></i>
        <p class="font-bold text-gray-900">No photos yet.</p>
        <p class="text-gray-500 text-sm mt-2">Check back soon for new pictures of the resort.</p>
      </div>
      <?php else: ?>
      <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6 lg:gap-8" id="gallery-grid">
        <?php foreach ($photos as $i => $photo): ?>
        <button type="button" class="reveal gallery-item shadow-sm hover:shadow-xl h-[400px] lg:h-[500px]" style="transition-delay: <?= ($i % 3) * 100 ?>ms;"
          data-category="<?= h($photo['category']) ?>"
          data-src="../<?= h($photo['file_path']) ?>" data-caption="<?= h($photo['caption']) ?>"
          aria-label="Open photo: <?= h($photo['caption']) ?>">
          <img src="../<?= h($photo['file_path']) ?>" alt="<?= h($photo['caption']) ?>" loading="lazy" class="w-full h-full object-cover">
          <span class="gallery-overlay">
            <span>
              <span class="block text-white font-bold tracking-widest text-xs uppercase mb-1"><?= h($photo['caption']) ?></span>
              <?php if (!empty($photo['subtitle'])): ?><span class="block text-emerald-200 text-xs"><?= h($photo['subtitle']) ?></span><?php endif; ?>
            </span>
          </span>
        </button>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </section>

  <div id="lightbox" class="hidden fixed inset-0 z-[100] items-center justify-center bg-black/90 backdrop-blur-sm p-4" role="dialog" aria-modal="true" aria-label="Photo viewer">
    <button type="button" id="lightbox-close" class="absolute top-4 right-4 sm:top-6 sm:right-6 w-12 h-12 rounded-full bg-black/50 flex items-center justify-center text-white hover:bg-white/20 transition-colors text-3xl focus-visible:!outline-white" aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button>
    <div class="max-w-5xl w-full max-h-[90vh] flex flex-col items-center">
      <img id="lightbox-img" src="" alt="" class="max-w-full max-h-[80vh] object-contain rounded-2xl shadow-2xl">
      <p id="lightbox-caption" class="text-white font-bold tracking-widest text-sm uppercase mt-6"></p>
    </div>
  </div>

  <section class="py-24 bg-emerald-900 text-white text-center px-6 relative overflow-hidden">
    <div class="absolute top-0 left-1/2 -translate-x-1/2 w-[600px] h-[300px] bg-emerald-600/20 rounded-full blur-[100px] pointer-events-none"></div>
    <div class="max-w-3xl mx-auto relative z-10 reveal">
      <h2 class="serif text-4xl md:text-5xl mb-6">Experience It Yourself</h2>
      <p class="text-emerald-200 text-lg mb-10">Pictures only capture a fraction of the magic. Come feel the mountain breeze and see the sea of clouds in person.</p>
      <div class="flex flex-col sm:flex-row gap-4 justify-center">
        <a href="book.php" class="inline-flex items-center justify-center gap-2 px-8 py-4 bg-white text-emerald-900 font-bold uppercase tracking-wider rounded-full hover:bg-emerald-50 hover:scale-105 active:scale-95 transition-all duration-200 shadow-lg">
          <i class="fas fa-calendar-check" aria-hidden="true"></i> Book Your Stay
        </a>
        <a href="contact.php" class="inline-flex items-center justify-center gap-2 px-8 py-4 border-2 border-white/30 text-white font-bold uppercase tracking-wider rounded-full hover:bg-white/10 transition-all duration-200">Contact Us</a>
      </div>
    </div>
  </section>

  <script>
    const galleryItems = document.querySelectorAll('.gallery-item');
    document.querySelectorAll('.filter-btn').forEach(btn => btn.addEventListener('click', () => {
      const category = btn.dataset.filter;
      document.querySelectorAll('.filter-btn').forEach(b => {
        const on = b === btn;
        b.setAttribute('aria-pressed', String(on));
        b.classList.toggle('bg-emerald-700', on);
        b.classList.toggle('text-white', on);
        b.classList.toggle('bg-white', !on);
        b.classList.toggle('text-emerald-700', !on);
        b.classList.toggle('border-2', !on);
        b.classList.toggle('border-emerald-100', !on);
      });
      galleryItems.forEach(item => {
        const show = category === 'all' || item.dataset.category === category;
        item.style.display = show ? '' : 'none';
      });
      reveal();
    }));

    const lightbox = document.getElementById('lightbox');
    let lastFocus = null;
    function closeLightbox() {
      lightbox.classList.add('hidden');
      document.body.style.overflow = '';
      if (lastFocus) lastFocus.focus();
    }
    galleryItems.forEach(item => item.addEventListener('click', () => {
      lastFocus = item;
      document.getElementById('lightbox-img').src = item.dataset.src;
      document.getElementById('lightbox-img').alt = item.dataset.caption;
      document.getElementById('lightbox-caption').textContent = item.dataset.caption;
      lightbox.classList.remove('hidden');
      document.body.style.overflow = 'hidden';
      document.getElementById('lightbox-close').focus();
    }));
    lightbox.addEventListener('click', e => { if (e.target === lightbox) closeLightbox(); });
    document.getElementById('lightbox-close').addEventListener('click', closeLightbox);
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && !lightbox.classList.contains('hidden')) closeLightbox(); });
  </script>

<?php public_footer(); ?>
