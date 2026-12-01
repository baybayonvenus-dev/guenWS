<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/public_header.php';
require_once __DIR__ . '/../includes/content.php';

start_session();
$old = ['firstname' => '', 'lastname' => '', 'email' => '', 'phone' => '', 'message' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($old as $key => $_) {
        $old[$key] = trim((string) ($_POST[$key] ?? ''));
    }
    $input = ['name' => trim($old['firstname'] . ' ' . $old['lastname']), 'email' => $old['email'],
        'phone' => $old['phone'], 'message' => $old['message']];
    $errors = message_errors($input);
    if ($errors === []) {
        save_message($input);
        flash('success', $old['firstname']);
        redirect('contact.php#contact-form');
    }
}
$flash = take_flash();
$sentTo = ($flash !== null && $flash['type'] === 'success') ? $flash['msg'] : null;

$extraHead = <<<'HTML'
  <style>
    .form-input:focus { outline: none; border-color: #10b981; box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.15); }
    .modal-backdrop { opacity: 0; transition: opacity 0.35s ease-out; }
    .modal-backdrop.active { opacity: 1; }
    .modal-panel { opacity: 0; transform: scale(0.92) translateY(24px); transition: all 0.4s cubic-bezier(0.34, 1.56, 0.64, 1); }
    .modal-panel.active { opacity: 1; transform: scale(1) translateY(0); }
    .checkmark-circle { stroke-dasharray: 166; stroke-dashoffset: 166; stroke-width: 2; stroke-miterlimit: 10; stroke: #059669; fill: none; }
    .checkmark-check { transform-origin: 50% 50%; stroke-dasharray: 48; stroke-dashoffset: 48; }
    .modal-panel.active .checkmark-circle { animation: stroke 0.6s cubic-bezier(0.65, 0, 0.45, 1) forwards; }
    .modal-panel.active .checkmark-check { animation: stroke 0.4s cubic-bezier(0.65, 0, 0.45, 1) 0.5s forwards; }
    @keyframes stroke { 100% { stroke-dashoffset: 0; } }
  </style>
HTML;

/** Field error text under an input. */
function field_error(array $errors, string $key): void
{
    if (isset($errors[$key])) {
        echo '<p id="err-' . h($key) . '" class="mt-2 text-sm text-red-600 flex items-center gap-1.5"><i class="fas fa-circle-exclamation" aria-hidden="true"></i>' . h($errors[$key]) . '</p>';
    }
}

$inputClass = 'form-input w-full px-4 py-3 bg-gray-50 border rounded-lg text-gray-900 transition-all duration-200';
$nameError = $errors['name'] ?? null;

public_header('Contact', 'contact', $extraHead);
?>

    <section class="photo-hero relative py-24 sm:py-28 lg:py-36 border-b border-emerald-900/10 overflow-hidden" style="--hero:url(../images/page-contact.webp)">
    <span class="hero-note">Header photo: AI illustration</span>
        <div
            class="absolute top-0 left-0 w-[500px] h-[500px] bg-emerald-100/40 rounded-full blur-3xl -translate-x-1/4 -translate-y-1/4 pointer-events-none">
        </div>
        <div class="max-w-4xl mx-auto px-6 text-center relative z-10">
            <span class="reveal inline-block uppercase tracking-[0.4em] text-emerald-600 text-xs font-bold mb-4">Get in
                Touch</span>
            <h1 class="reveal serif text-5xl md:text-7xl text-gray-900 mb-6 font-bold">Contact Us</h1>
            <p class="reveal text-gray-600 text-base sm:text-lg leading-relaxed max-w-2xl mx-auto">We'd love to hear from you. Reach out for
                bookings, inquiries, or just to say hello.</p>
        </div>
    </section>

    <section class="py-12 bg-emerald-900 text-white border-b border-emerald-800">
        <div class="max-w-7xl mx-auto px-6 grid grid-cols-1 md:grid-cols-3 gap-8 text-center">
            <div class="reveal">
                <div class="w-12 h-12 rounded-full bg-emerald-800 flex items-center justify-center mx-auto mb-4">
                    <svg class="w-5 h-5 text-emerald-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                </div>
                <h3 class="font-bold text-sm uppercase tracking-wider mb-2">Location</h3>
                <p class="text-emerald-200/70 text-sm">Bongbongan II Hamtic, Antique, </p>
            </div>
            <div class="reveal" style="transition-delay: 100ms;">
                <div class="w-12 h-12 rounded-full bg-emerald-800 flex items-center justify-center mx-auto mb-4">
                    <svg class="w-5 h-5 text-emerald-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                    </svg>
                </div>
                <h3 class="font-bold text-sm uppercase tracking-wider mb-2">Email</h3>
                <a href="mailto:lagalagmountainresort@gmail.com"
                    class="inline-flex min-h-[44px] items-center max-w-full break-all text-emerald-100 text-sm hover:text-white transition-colors">lagalagmountainresort@gmail.com</a>
            </div>
            <div class="reveal" style="transition-delay: 200ms;">
                <div class="w-12 h-12 rounded-full bg-emerald-800 flex items-center justify-center mx-auto mb-4">
                    <svg class="w-5 h-5 text-emerald-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                    </svg>
                </div>
                <h3 class="font-bold text-sm uppercase tracking-wider mb-2">Phone</h3>
                <a href="tel:+631234567890" class="inline-flex min-h-[44px] items-center text-emerald-100 text-sm hover:text-white transition-colors">+63
                    123 456 7890</a>
            </div>
        </div>
    </section>

    <section class="py-16 lg:py-24 bg-[#faf8f2] px-5 sm:px-6 scroll-mt-24" id="contact-form">
        <div class="max-w-7xl mx-auto grid md:grid-cols-2 gap-8 lg:gap-12 items-start">
            <div class="reveal show rounded-3xl bg-white border border-emerald-900/10 shadow-sm p-5 sm:p-8">
                <span class="text-emerald-600 font-bold tracking-[0.3em] uppercase text-[10px]">Send a Message</span>
                <h2 class="serif text-4xl text-gray-900 mt-2 mb-6 font-bold">Get in Touch</h2>
                <p class="text-gray-500 mb-8 leading-relaxed">Have questions about your stay? Want to plan a special event? Fill out the form below and we'll get back to you within 24 hours.
                    To reserve a room or cottage, use <a href="book.php" class="inline-flex min-h-[44px] items-center text-emerald-700 font-semibold underline underline-offset-4">online booking</a>.</p>

                <?php if ($errors !== []): ?>
                <div role="alert" data-flash="error" data-msg="Please fix the highlighted fields and send again." class="mb-6 flex items-start gap-3 rounded-xl bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm">
                    <i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i>
                    <span>Please fix the highlighted fields and send again.</span>
                </div>
                <?php endif; ?>

                <form method="POST" action="contact.php#contact-form" class="space-y-6" novalidate>
                    <?= csrf_field() ?>
                    <div class="grid sm:grid-cols-2 md:grid-cols-1 lg:grid-cols-2 gap-5">
                        <div>
                            <label for="firstName" class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-2">First Name</label>
                            <input type="text" name="firstname" id="firstName" required maxlength="50" autocomplete="given-name" value="<?= h($old['firstname']) ?>"
                                class="<?= $inputClass ?> <?= $nameError ? 'border-red-400' : 'border-gray-200' ?>" placeholder="Juan"<?= $nameError ? ' aria-invalid="true" aria-describedby="err-name"' : '' ?>>
                        </div>
                        <div>
                            <label for="lastName" class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-2">Last Name</label>
                            <input type="text" name="lastname" id="lastName" required maxlength="50" autocomplete="family-name" value="<?= h($old['lastname']) ?>"
                                class="<?= $inputClass ?> <?= $nameError ? 'border-red-400' : 'border-gray-200' ?>" placeholder="Dela Cruz">
                        </div>
                    </div>
                    <?php field_error($errors, 'name'); ?>

                    <div>
                        <label for="email" class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-2">Email Address</label>
                        <input type="email" name="email" id="email" required maxlength="150" autocomplete="email" value="<?= h($old['email']) ?>"
                            class="<?= $inputClass ?> <?= isset($errors['email']) ? 'border-red-400' : 'border-gray-200' ?>" placeholder="you@example.com"<?= isset($errors['email']) ? ' aria-invalid="true" aria-describedby="err-email"' : '' ?>>
                        <?php field_error($errors, 'email'); ?>
                    </div>

                    <div>
                        <label for="phone" class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-2">Phone Number <span class="normal-case font-normal">(optional)</span></label>
                        <input type="tel" name="phone" id="phone" maxlength="20" autocomplete="tel" value="<?= h($old['phone']) ?>"
                            class="<?= $inputClass ?> <?= isset($errors['phone']) ? 'border-red-400' : 'border-gray-200' ?>" placeholder="+63 912 345 6789"<?= isset($errors['phone']) ? ' aria-invalid="true" aria-describedby="err-phone"' : '' ?>>
                        <?php field_error($errors, 'phone'); ?>
                    </div>

                    <div>
                        <label for="message" class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-2">Message</label>
                        <textarea name="message" id="message" rows="5" required maxlength="2000"
                            class="<?= $inputClass ?> resize-none <?= isset($errors['message']) ? 'border-red-400' : 'border-gray-200' ?>" placeholder="Tell us about your plans..."<?= isset($errors['message']) ? ' aria-invalid="true" aria-describedby="err-message"' : '' ?>><?= h($old['message']) ?></textarea>
                        <?php field_error($errors, 'message'); ?>
                    </div>

                    <button type="submit" class="w-full min-h-[52px] px-5 py-3 bg-emerald-700 text-white text-sm font-bold uppercase tracking-wider rounded-xl hover:bg-emerald-800 active:scale-[0.98] transition-all duration-200 shadow-sm cursor-pointer">
                        Send Message
                    </button>
                </form>
            </div>

            <div class="reveal" style="transition-delay: 150ms;">
                <div class="bg-gray-100 rounded-3xl border border-emerald-900/10 overflow-hidden h-[360px] sm:h-[500px] mb-8 shadow-sm">
                    <iframe
                        src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3645.0534689095143!2d122.02149561024848!3d10.678070089420878!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x33ae47d051fd9a27%3A0x4a0b558a552c5f7!2sBongbongan%20II!5e1!3m2!1sen!2sph!4v1777984303446!5m2!1sen!2sph"
                        class="w-full h-full" style="border:0;" title="Map to Lagalag Mountain Resort" allowfullscreen="" loading="lazy"
                        referrerpolicy="no-referrer-when-downgrade"></iframe>
                </div>

                <div class="mt-6 pt-6 border-t border-gray-200">
                    <h4 class="font-bold text-gray-900 mb-3 text-sm">Follow Us</h4>
                    <div class="flex gap-3">
                        <a href="https://www.facebook.com/profile.php?id=100090278124690" aria-label="Facebook"
                            class="w-11 h-11 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center hover:bg-emerald-700 hover:text-white transition-colors duration-200">
                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                                <path
                                    d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z" />
                            </svg>
                        </a>
                        <a href="https://www.instagram.com/lagalagmountainresort/" aria-label="Instagram"
                            class="w-11 h-11 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center hover:bg-emerald-700 hover:text-white transition-colors duration-200">
                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                                <path
                                    d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z" />
                            </svg>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="py-16 lg:py-20 bg-[#f3f5eb] px-5 sm:px-6">
        <div class="max-w-3xl mx-auto">
            <div class="text-center mb-12 reveal">
                <span class="text-emerald-600 font-bold tracking-[0.3em] uppercase text-[10px]">Common Questions</span>
                <h2 class="serif text-3xl text-gray-900 mt-2 font-bold">Frequently Asked</h2>
            </div>
            <div class="space-y-4">
                <details class="group bg-white p-6 rounded-2xl shadow-sm border border-gray-100 reveal">
                    <summary
                        class="list-none min-h-[44px] font-bold text-emerald-800 cursor-pointer flex justify-between items-center gap-4 text-base sm:text-lg">
                        How do I get to Lagalag Mountain Resort?
                        <span class="transition-transform group-open:rotate-180">↓</span>
                    </summary>
                    <p class="text-gray-600 mt-4 leading-relaxed">We are located in Bongbongan II Hamtic, Antique, it's
                        a 45-minute drive.
                        Take a local motorcycle driver to Bongbongan II, driver will drop you off at the jump-off point
                        where you have to walk.
                        Walk straight following the foot path for 10-15 minutes and prepare for some minor trekking.
                    </p>

                </details>

                <details class="group bg-white p-6 rounded-2xl shadow-sm border border-gray-100 reveal"
                    style="transition-delay: 100ms;">
                    <summary
                        class="list-none min-h-[44px] font-bold text-emerald-800 cursor-pointer flex justify-between items-center gap-4 text-base sm:text-lg">
                        Do you accept walk-in guests?
                        <span class="transition-transform group-open:rotate-180">↓</span>
                    </summary>
                    <p class="text-gray-600 mt-4 leading-relaxed">We recommend booking in advance, especially on
                        weekends and holidays. However, walk-ins are welcome subject to room availability.</p>
                </details>

                <details class="group bg-white p-6 rounded-2xl shadow-sm border border-gray-100 reveal"
                    style="transition-delay: 200ms;">
                    <summary
                        class="list-none min-h-[44px] font-bold text-emerald-800 cursor-pointer flex justify-between items-center gap-4 text-base sm:text-lg">
                        What payment methods do you accept?
                        <span class="transition-transform group-open:rotate-180">↓</span>
                    </summary>
                    <p class="text-gray-600 mt-4 leading-relaxed">We accept cash, GCash. A 50% deposit is required to
                        secure your reservation.</p>
                </details>

                <details class="group bg-white p-6 rounded-2xl shadow-sm border border-gray-100 reveal"
                    style="transition-delay: 300ms;">
                    <summary
                        class="list-none min-h-[44px] font-bold text-emerald-800 cursor-pointer flex justify-between items-center gap-4 text-base sm:text-lg">
                        Is there WiFi at the resort?
                        <span class="transition-transform group-open:rotate-180">↓</span>
                    </summary>
                    <p class="text-gray-600 mt-4 leading-relaxed">Yes, we have free WiFi in common areas and most rooms.
                        However, we encourage guests to unplug and enjoy the mountain serenity.</p>
                </details>
            </div>
        </div>
    </section>

    <section class="py-20 bg-emerald-900 text-white text-center px-6 relative overflow-hidden">
        <div
            class="absolute top-0 left-1/2 -translate-x-1/2 w-[600px] h-[300px] bg-emerald-600/20 rounded-full blur-[100px] pointer-events-none">
        </div>
        <div class="max-w-2xl mx-auto relative z-10 reveal">
            <h2 class="text-4xl font-bold mb-4 serif">Ready to Escape?</h2>
            <p class="text-emerald-200 mb-8 text-lg">Book your mountain retreat today and experience the magic of
                Lagalag.</p>
            <div class="flex flex-col sm:flex-row gap-4 justify-center">
                <a href="book.php"
                    class="inline-flex items-center justify-center gap-2 bg-white text-emerald-900 px-8 py-4 rounded-full font-bold hover:bg-emerald-100 transition shadow-lg">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                    Book Your Stay
                </a>
            </div>
        </div>
    </section>

    <?php if ($sentTo !== null): ?>
    <div id="successModal" class="fixed inset-0 z-[100] flex items-center justify-center" role="dialog" aria-modal="true" aria-labelledby="modalTitle" aria-describedby="modalDesc">
        <div id="modalBackdrop" class="modal-backdrop absolute inset-0 bg-black/50 backdrop-blur-sm"></div>
        <div id="modalPanel" class="modal-panel relative bg-white rounded-3xl p-6 sm:p-8 max-w-sm w-full mx-4 shadow-2xl">
            <div class="text-center">
                <div class="mx-auto flex items-center justify-center h-20 w-20 mb-6">
                    <svg class="w-full h-full" viewBox="0 0 52 52" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <circle class="checkmark-circle" cx="26" cy="26" r="25" fill="none" />
                        <path class="checkmark-check" fill="none" stroke="#10b981" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" d="M14.1 27.2l7.1 7.2 16.7-16.8" />
                    </svg>
                </div>
                <h3 id="modalTitle" class="text-2xl font-bold text-gray-900 mb-2">Message Sent!</h3>
                <p id="modalDesc" class="text-gray-500 mb-6">Thank you, <span class="font-semibold text-gray-700"><?= h($sentTo !== '' ? $sentTo : 'Guest') ?></span>. We'll get back to you within 24 hours.</p>
                <button type="button" id="closeModalBtn" class="w-full min-h-[48px] py-3 bg-emerald-700 text-white text-sm font-bold uppercase tracking-wider rounded-xl hover:bg-emerald-800 transition-colors duration-200 cursor-pointer">Close</button>
            </div>
        </div>
    </div>
    <script>
        (function () {
            const modal = document.getElementById('successModal');
            const parts = [document.getElementById('modalBackdrop'), document.getElementById('modalPanel')];
            const closeBtn = document.getElementById('closeModalBtn');
            document.body.style.overflow = 'hidden';
            requestAnimationFrame(() => parts.forEach(p => p.classList.add('active')));
            setTimeout(() => closeBtn.focus(), 50);
            function close() {
                parts.forEach(p => p.classList.remove('active'));
                setTimeout(() => { modal.remove(); document.body.style.overflow = ''; }, 300);
            }
            closeBtn.addEventListener('click', close);
            parts[0].addEventListener('click', close);
            document.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
        })();
    </script>
    <?php endif; ?>

<?php public_footer(); ?>
