// Site feedback with SweetAlert2 (assets/vendor): flash banners become toasts, and forms with data-confirm ask first.
// Without JavaScript the flash banner simply stays visible and forms submit normally.
(function () {
  function ready(fn) {
    if (document.readyState !== 'loading') fn(); else document.addEventListener('DOMContentLoaded', fn);
  }
  ready(function () {
    if (!window.Swal) return;
    var brand = '#047857';
    var phone = window.matchMedia('(max-width: 640px)').matches;

    document.querySelectorAll('[data-flash]').forEach(function (box) {
      var ok = box.getAttribute('data-flash') === 'success';
      box.hidden = true;
      Swal.fire({
        toast: true,
        position: phone ? 'top' : 'top-end',
        icon: ok ? 'success' : 'error',
        title: box.getAttribute('data-msg'),
        iconColor: ok ? brand : '#dc2626',
        showConfirmButton: false,
        showCloseButton: true,
        timer: ok ? 2500 : 6000,
        timerProgressBar: true,
        customClass: { popup: 'lg-swal-toast' }
      });
    });

    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
      form.addEventListener('submit', function (event) {
        if (form.getAttribute('data-confirmed') === '1') return;
        event.preventDefault();
        Swal.fire({
          title: form.getAttribute('data-confirm'),
          text: form.getAttribute('data-confirm-text') || '',
          icon: 'question',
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
      });
    });
  });
})();
