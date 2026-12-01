// Site feedback with SweetAlert2 (assets/vendor).
// - Any element with data-flash="success|error|info|warning" and data-msg (optional data-title) is hidden and shown
//   as a toast instead; data-flash-mode="modal" shows a centered dialog with an OK button. Several are shown in turn.
// - Forms with data-confirm ask first (data-confirm-text, data-confirm-button, data-confirm-icon).
// - Elements with data-js-hide are hidden (their text is shown in a dialog instead).
// Without JavaScript the boxes simply stay visible and forms submit normally.
(function () {
  function ready(fn) {
    if (document.readyState !== 'loading') fn(); else document.addEventListener('DOMContentLoaded', fn);
  }
  ready(function () {
    if (!window.Swal) return;
    var brand = '#047857';
    var colors = { success: brand, error: '#dc2626', warning: '#d97706', info: '#0f766e' };
    var phone = window.matchMedia('(max-width: 640px)').matches;

    document.querySelectorAll('[data-js-hide]').forEach(function (el) { el.style.display = 'none'; });

    var queue = Promise.resolve();
    document.querySelectorAll('[data-flash]').forEach(function (box) {
      var type = box.getAttribute('data-flash');
      if (!colors[type]) type = 'info';
      var title = box.getAttribute('data-title');
      var msg = box.getAttribute('data-msg') || box.textContent.trim();
      var modal = box.getAttribute('data-flash-mode') === 'modal';
      box.style.display = 'none'; // style, not [hidden]: Tailwind display classes would override the attribute
      queue = queue.then(function () {
        return Swal.fire(modal ? {
          icon: type,
          iconColor: colors[type],
          title: title || msg,
          text: title ? msg : '',
          confirmButtonText: 'Got it',
          confirmButtonColor: brand,
          customClass: { popup: 'lg-swal-dialog' }
        } : {
          toast: true,
          position: phone ? 'top' : 'top-end',
          icon: type,
          iconColor: colors[type],
          title: title || msg,
          text: title ? msg : '',
          showConfirmButton: false,
          showCloseButton: true,
          timer: type === 'success' ? 2500 : type === 'error' ? 6000 : 4500,
          timerProgressBar: true,
          customClass: { popup: 'lg-swal-toast' }
        });
      });
    });

    // The admin panel has its own styled confirm dialog (admin/assets/admin.js); leave its forms to it.
    if (document.getElementById('adm-confirm-modal')) return;
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
      form.addEventListener('submit', function (event) {
        if (form.getAttribute('data-confirmed') === '1') return;
        event.preventDefault();
        event.stopImmediatePropagation();
        Swal.fire({
          title: form.getAttribute('data-confirm'),
          text: form.getAttribute('data-confirm-text') || '',
          icon: form.getAttribute('data-confirm-icon') || 'question',
          iconColor: brand,
          showCancelButton: true,
          confirmButtonText: form.getAttribute('data-confirm-button') || 'Yes',
          cancelButtonText: 'Cancel',
          confirmButtonColor: brand,
          reverseButtons: true,
          focusCancel: true,
          customClass: { popup: 'lg-swal-dialog' }
        }).then(function (result) {
          if (!result.isConfirmed) return;
          form.setAttribute('data-confirmed', '1');
          if (form.requestSubmit) form.requestSubmit(); else form.submit();
        });
      }, true);
    });
  });
})();
