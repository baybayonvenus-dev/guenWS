(() => {
  const bells = Array.from(document.querySelectorAll('[data-notification-bell]'));
  if (bells.length === 0) return;

  const closeBell = (bell, restoreFocus = false) => {
    if (!bell.open) return;
    bell.open = false;
    if (restoreFocus) {
      const summary = bell.querySelector('summary');
      if (summary instanceof HTMLElement) {
        summary.focus();
      }
    }
  };

  bells.forEach(bell => {
    bell.addEventListener('toggle', () => {
      if (!bell.open) return;
      bells.forEach(other => {
        if (other !== bell) other.open = false;
      });
    });
  });

  document.addEventListener('click', event => {
    const target = event.target;
    if (!(target instanceof Node)) return;
    bells.forEach(bell => {
      if (bell.open && !bell.contains(target)) {
        closeBell(bell, false);
      }
    });
  });

  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    bells.forEach(bell => {
      if (!bell.open) return;
      const focusInside = document.activeElement instanceof Node && bell.contains(document.activeElement);
      closeBell(bell, focusInside);
    });
  });
})();
