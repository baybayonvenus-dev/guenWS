// Sidebar toggle (ported from AICS admin-pages.js), confirm dialogs, image previews, and gallery modals/filters.
(() => {
  const sidebar = document.getElementById('sidebar');
  const overlay = document.getElementById('overlay');
  const mainContent = document.getElementById('main-content');
  if (sidebar && overlay && mainContent) {
    const isMobile = () => window.innerWidth <= 900;
    const toggleSidebar = () => {
      if (isMobile()) {
        sidebar.classList.toggle('open');
        overlay.classList.toggle('active');
        return;
      }
      sidebar.classList.toggle('collapsed');
      mainContent.classList.toggle('expanded');
    };
    document.getElementById('toggle-btn')?.addEventListener('click', toggleSidebar);
    document.getElementById('mobile-toggle')?.addEventListener('click', toggleSidebar);
    overlay.addEventListener('click', () => {
      sidebar.classList.remove('open');
      overlay.classList.remove('active');
    });
    window.addEventListener('resize', () => {
      if (isMobile()) {
        sidebar.classList.remove('collapsed');
        mainContent.classList.remove('expanded');
        return;
      }
      sidebar.classList.remove('open');
      overlay.classList.remove('active');
    });
  }

  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const modalStack = [];
  const FOCUSABLE_SELECTOR = [
    'a[href]',
    'area[href]',
    'button:not([disabled])',
    'input:not([type="hidden"]):not([disabled])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
  ].join(', ');

  const isFocusableVisible = el => {
    if (!(el instanceof HTMLElement)) return false;
    if (el.getAttribute('tabindex') === '-1') return false;
    if (el.hasAttribute('hidden') || el.closest('[hidden]') || el.closest('[aria-hidden="true"]')) return false;
    const style = window.getComputedStyle(el);
    if (style.display === 'none' || style.visibility === 'hidden') return false;
    return el.getClientRects().length > 0;
  };

  const getFocusableElements = modal =>
    Array.from(modal.querySelectorAll(FOCUSABLE_SELECTOR)).filter(isFocusableVisible);

  const focusFirstInside = modal => {
    const focusables = getFocusableElements(modal);
    const invalidTarget = focusables.find(el => el.getAttribute('aria-invalid') === 'true');
    const bodyControl = focusables.find(el =>
      el.closest('.adm-modal-body') && el.matches('input, select, textarea')
    );
    const target = invalidTarget || bodyControl || focusables[0];
    if (target) {
      target.focus();
      return;
    }
    const card = modal.querySelector('.adm-modal-card');
    if (card instanceof HTMLElement) {
      if (!card.hasAttribute('tabindex')) card.setAttribute('tabindex', '-1');
      card.focus();
    }
  };

  const openModal = (modal, trigger = null) => {
    if (!modal) return;
    if (modal.dataset.closeTimer) {
      window.clearTimeout(Number(modal.dataset.closeTimer));
      delete modal.dataset.closeTimer;
    }
    const returnTarget = trigger instanceof HTMLElement
      ? trigger
      : (document.activeElement instanceof HTMLElement ? document.activeElement : null);
    if (returnTarget) {
      modal._returnFocus = returnTarget;
    }
    modal.hidden = false;
    document.body.classList.add('adm-modal-open');
    if (!modalStack.includes(modal)) {
      modalStack.push(modal);
    }
    window.requestAnimationFrame(() => {
      modal.classList.add('is-open');
      focusFirstInside(modal);
    });
  };

  const closeModal = modal => {
    if (!modal || modal.hidden) return;
    if (modal.dataset.closeTimer) {
      window.clearTimeout(Number(modal.dataset.closeTimer));
      delete modal.dataset.closeTimer;
    }
    modal.classList.remove('is-open');
    const idx = modalStack.indexOf(modal);
    if (idx !== -1) modalStack.splice(idx, 1);

    const finalize = () => {
      delete modal.dataset.closeTimer;
      modal.hidden = true;
      if (modalStack.length === 0) {
        document.body.classList.remove('adm-modal-open');
      }
      if (modal.id === 'gallery-upload-modal' && window.location.search.includes('upload=1')) {
        window.history.replaceState(null, '', 'gallery.php');
      } else if (modal.dataset.modalCleanUrl) {
        window.history.replaceState(null, '', modal.dataset.modalCleanUrl);
      }
      const editingRow = modal.id === 'accommodation-modal' ? document.querySelector('tr.is-editing') : null;
      const editingLink = editingRow?.querySelector('a[href]') || null;
      if (editingRow) {
        editingRow.classList.remove('is-editing');
        editingLink?.removeAttribute('aria-current');
      }
      let opener = modal._returnFocus;
      if (!opener || !opener.isConnected) {
        opener = editingLink || (modal.id ? document.querySelector(`[data-modal-open="${modal.id}"]`) : null);
      }
      if (opener && opener.isConnected && typeof opener.focus === 'function') {
        opener.focus();
      }
      delete modal._returnFocus;
    };

    if (reducedMotion) {
      finalize();
      return;
    }
    modal.dataset.closeTimer = String(window.setTimeout(finalize, 190));
  };

  const initiallyOpenModals = Array.from(document.querySelectorAll('.adm-modal.is-open'));
  initiallyOpenModals.forEach(modal => {
    modal.hidden = false;
    document.body.classList.add('adm-modal-open');
    if (!modalStack.includes(modal)) modalStack.push(modal);
  });
  if (initiallyOpenModals.length > 0) {
    window.requestAnimationFrame(() => {
      focusFirstInside(initiallyOpenModals[initiallyOpenModals.length - 1]);
    });
  }

  document.addEventListener('click', e => {
    const openTrigger = e.target.closest('[data-modal-open]');
    if (openTrigger) {
      const target = document.getElementById(openTrigger.dataset.modalOpen || '');
      if (target) {
        if (target.dataset.modalRequiresNavigation === '1' && openTrigger instanceof HTMLAnchorElement && openTrigger.href) {
          return;
        }
        e.preventDefault();
        openModal(target, openTrigger);
      }
      return;
    }

    const closeTrigger = e.target.closest('[data-modal-close]');
    if (closeTrigger) {
      const modal = closeTrigger.closest('.adm-modal');
      if (modal) {
        e.preventDefault();
        closeModal(modal);
      }
    }
  });

  document.addEventListener('keydown', e => {
    if (modalStack.length === 0) return;
    const topModal = modalStack[modalStack.length - 1];
    if (e.key === 'Escape') {
      e.preventDefault();
      closeModal(topModal);
      return;
    }
    if (e.key === 'Tab') {
      const focusables = getFocusableElements(topModal);
      const card = topModal.querySelector('.adm-modal-card');
      if (focusables.length === 0) {
        e.preventDefault();
        if (card instanceof HTMLElement) {
          if (!card.hasAttribute('tabindex')) card.setAttribute('tabindex', '-1');
          card.focus();
        }
        return;
      }
      const first = focusables[0];
      const last = focusables[focusables.length - 1];
      const active = document.activeElement;
      if (!topModal.contains(active) || active === card) {
        e.preventDefault();
        (e.shiftKey ? last : first).focus();
        return;
      }
      if (e.shiftKey && active === first) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && active === last) {
        e.preventDefault();
        first.focus();
      }
    }
  });

  const confirmModal = document.getElementById('adm-confirm-modal');
  const confirmTitle = document.getElementById('adm-confirm-title');
  const confirmMessage = document.getElementById('adm-confirm-message');
  const confirmAccept = document.getElementById('adm-confirm-accept');
  let pendingConfirmForm = null;

  confirmAccept?.addEventListener('click', () => {
    if (!pendingConfirmForm) return;
    const form = pendingConfirmForm;
    pendingConfirmForm = null;
    form.dataset.confirmed = '1';
    closeModal(confirmModal);
    HTMLFormElement.prototype.submit.call(form);
  });

  document.addEventListener('submit', e => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (form.dataset.confirmed === '1') return;
    const message = e.submitter?.dataset?.confirm || form.dataset.confirm;
    if (!message) return;

    if (confirmModal && confirmMessage && confirmAccept) {
      e.preventDefault();
      pendingConfirmForm = form;
      if (confirmTitle) {
        confirmTitle.textContent = e.submitter?.dataset?.confirmTitle || form.dataset.confirmTitle || 'Confirm action';
      }
      confirmMessage.textContent = message;
      openModal(confirmModal, e.submitter instanceof HTMLElement ? e.submitter : null);
      return;
    }

    // Pages without the confirm modal ask with a SweetAlert dialog (assets/vendor), keeping the clicked button
    // so its name/value (for example action=approve) is still sent. window.confirm stays as the last fallback.
    if (window.Swal) {
      e.preventDefault();
      const submitter = e.submitter instanceof HTMLButtonElement ? e.submitter : null;
      const danger = submitter?.classList.contains('adm-btn-warn') || /delete|decline|remove/i.test(message);
      window.Swal.fire({
        title: submitter?.dataset?.confirmTitle || form.dataset.confirmTitle || (danger ? 'Are you sure?' : 'Please confirm'),
        text: message,
        icon: danger ? 'warning' : 'question',
        iconColor: danger ? '#b45309' : '#047857',
        showCancelButton: true,
        confirmButtonText: submitter ? submitter.textContent.trim() : 'Yes',
        cancelButtonText: 'Cancel',
        confirmButtonColor: danger ? '#b45309' : '#047857',
        reverseButtons: true,
        focusCancel: true,
        customClass: { popup: 'lg-swal-dialog' }
      }).then(result => {
        if (!result.isConfirmed) return;
        form.dataset.confirmed = '1';
        if (form.requestSubmit) form.requestSubmit(submitter || undefined); else form.submit();
      });
      return;
    }

    if (!window.confirm(message)) {
      e.preventDefault();
    }
  });

  const formatBytes = bytes => {
    if (!Number.isFinite(bytes) || bytes <= 0) return '';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
  };

  const activeObjectUrls = new Set();
  const revokePreviewUrl = img => {
    if (img.dataset.objectUrl) {
      URL.revokeObjectURL(img.dataset.objectUrl);
      activeObjectUrls.delete(img.dataset.objectUrl);
      delete img.dataset.objectUrl;
    }
  };

  document.querySelectorAll('input[type="file"][data-preview]').forEach(input => {
    const img = document.getElementById(input.dataset.preview);
    if (!img) return;
    const initialSrc = img.getAttribute('src') || '';
    const meta = input.dataset.previewMeta ? document.getElementById(input.dataset.previewMeta) : null;
    const clearBtn = input.dataset.previewClear ? document.getElementById(input.dataset.previewClear) : null;
    const defaultMetaText = meta ? (meta.dataset.defaultText ?? meta.textContent) : '';
    const frame = img.closest('.adm-preview-frame');
    const dropzone = input.closest('[data-dropzone]');

    const renderPreview = () => {
      revokePreviewUrl(img);
      const file = input.files && input.files[0];
      if (file) {
        const objectUrl = URL.createObjectURL(file);
        img.dataset.objectUrl = objectUrl;
        activeObjectUrls.add(objectUrl);
        img.src = objectUrl;
        img.hidden = false;
        frame?.classList.add('has-preview');
        if (clearBtn) clearBtn.hidden = false;
        if (meta) {
          const sizeLabel = formatBytes(file.size);
          meta.textContent = sizeLabel ? `${file.name} (${sizeLabel})` : file.name;
        }
        return;
      }
      if (initialSrc !== '') {
        img.src = initialSrc;
        img.hidden = false;
        frame?.classList.add('has-preview');
      } else {
        img.removeAttribute('src');
        img.hidden = true;
        frame?.classList.remove('has-preview');
      }
      if (clearBtn) clearBtn.hidden = true;
      if (meta) meta.textContent = defaultMetaText;
    };

    input.addEventListener('change', renderPreview);

    clearBtn?.addEventListener('click', e => {
      e.preventDefault();
      e.stopPropagation();
      input.value = '';
      renderPreview();
      input.focus();
    });

    if (dropzone) {
      ['dragenter', 'dragover'].forEach(evt => {
        dropzone.addEventListener(evt, e => {
          e.preventDefault();
          dropzone.classList.add('is-dragover');
        });
      });
      ['dragleave', 'dragend'].forEach(evt => {
        dropzone.addEventListener(evt, () => {
          dropzone.classList.remove('is-dragover');
        });
      });
      dropzone.addEventListener('drop', e => {
        e.preventDefault();
        dropzone.classList.remove('is-dragover');
        const files = e.dataTransfer?.files;
        if (!files || files.length === 0) return;
        try {
          const dt = new DataTransfer();
          dt.items.add(files[0]);
          input.files = dt.files;
          renderPreview();
        } catch {
          // Fallback if browser blocks DataTransfer assignment.
        }
      });
    }
  });

  const categorySelect = document.getElementById('category');
  const categoryIcon = document.getElementById('gallery-category-icon');
  if (categorySelect && categoryIcon) {
    const syncCategoryIcon = () => {
      const selected = categorySelect.options[categorySelect.selectedIndex];
      const iconClass = selected?.dataset?.icon || 'fa-tags';
      categoryIcon.className = `fas ${iconClass}`;
    };
    categorySelect.addEventListener('change', syncCategoryIcon);
  }

  const unitTypeSelect = document.getElementById('type');
  const rateBasisHint = document.getElementById('accom-rate-basis-hint');
  if (unitTypeSelect && rateBasisHint) {
    const syncRateBasisHint = () => {
      rateBasisHint.textContent = unitTypeSelect.value === 'cottage' ? '/ day' : '/ night';
    };
    unitTypeSelect.addEventListener('change', syncRateBasisHint);
    syncRateBasisHint();
  }

  const initFilterableList = ({
    container,
    itemSelector,
    filterAttr,
    filterButtons,
    searchInput,
    visibleCountEl,
    emptyFilterEl,
    resetFilterBtn,
    singularNoun,
    pluralNoun,
    matchesFilter,
  }) => {
    if (!container) return;
    const items = Array.from(container.querySelectorAll(itemSelector));
    const totalCount = Number(visibleCountEl?.dataset?.total || items.length);
    let activeFilter = 'all';

    const syncFilterButtons = value => {
      filterButtons.forEach(btn => {
        const isCurrent = (btn.dataset[filterAttr] || 'all') === value;
        btn.classList.toggle('active', isCurrent);
        btn.setAttribute('aria-pressed', isCurrent ? 'true' : 'false');
      });
    };

    const applyFilters = () => {
      const query = (searchInput?.value || '').trim().toLowerCase();
      let shown = 0;
      items.forEach(item => {
        const okFilter = matchesFilter(item, activeFilter);
        const okQuery = query === '' || (item.dataset.search || '').includes(query);
        const visible = okFilter && okQuery;
        item.hidden = !visible;
        if (visible) shown += 1;
      });

      if (visibleCountEl) {
        const noun = totalCount === 1 ? singularNoun : pluralNoun;
        const isFiltered = activeFilter !== 'all' || query !== '';
        const text = isFiltered ? `${shown} of ${totalCount} ${noun}` : `${totalCount} ${noun}`;
        const labelEl = visibleCountEl.querySelector('span');
        if (labelEl) {
          labelEl.textContent = text;
        } else {
          visibleCountEl.textContent = text;
        }
      }

      if (emptyFilterEl) emptyFilterEl.hidden = shown > 0;
      container.hidden = shown === 0;
    };

    filterButtons.forEach(btn => {
      btn.addEventListener('click', () => {
        activeFilter = btn.dataset[filterAttr] || 'all';
        syncFilterButtons(activeFilter);
        applyFilters();
      });
    });

    searchInput?.addEventListener('input', applyFilters);

    resetFilterBtn?.addEventListener('click', () => {
      activeFilter = 'all';
      if (searchInput) searchInput.value = '';
      syncFilterButtons('all');
      applyFilters();
      searchInput?.focus();
    });
  };

  initFilterableList({
    container: document.getElementById('gallery-grid'),
    itemSelector: '.adm-gallery-card',
    filterAttr: 'galleryFilter',
    filterButtons: Array.from(document.querySelectorAll('[data-gallery-filter]')),
    searchInput: document.getElementById('gallery-search'),
    visibleCountEl: document.getElementById('gallery-visible-count'),
    emptyFilterEl: document.getElementById('gallery-filter-empty'),
    resetFilterBtn: document.getElementById('gallery-filter-reset'),
    singularNoun: 'photo',
    pluralNoun: 'photos',
    matchesFilter: (card, filter) => filter === 'all' || card.dataset.category === filter,
  });

  const lightboxModal = document.getElementById('gallery-lightbox-modal');
  if (lightboxModal) {
    const lbImg = document.getElementById('gallery-lightbox-img');
    const lbCaption = document.getElementById('gallery-lightbox-caption');
    const lbSubtitle = document.getElementById('gallery-lightbox-subtitle');
    const lbCategory = document.getElementById('gallery-lightbox-category');

    document.addEventListener('click', e => {
      const trigger = e.target.closest('[data-lightbox-open]');
      if (!trigger) return;
      e.preventDefault();
      if (lbImg) {
        lbImg.src = trigger.dataset.src || '';
        lbImg.alt = trigger.dataset.caption || '';
      }
      if (lbCaption) {
        lbCaption.textContent = trigger.dataset.caption || '';
      }
      if (lbSubtitle) {
        const sub = trigger.dataset.subtitle || '';
        lbSubtitle.textContent = sub;
        lbSubtitle.hidden = sub === '';
      }
      if (lbCategory) {
        const icon = lbCategory.querySelector('i');
        const label = lbCategory.querySelector('span');
        if (icon) icon.className = `fas ${trigger.dataset.categoryIcon || 'fa-tag'}`;
        if (label) label.textContent = trigger.dataset.categoryLabel || '';
      }
      openModal(lightboxModal, trigger instanceof HTMLElement ? trigger : null);
    });
  }

  initFilterableList({
    container: document.querySelector('[data-message-list]'),
    itemSelector: '[data-msg-item]',
    filterAttr: 'msgFilter',
    filterButtons: Array.from(document.querySelectorAll('[data-msg-filter]')),
    searchInput: document.getElementById('messages-search'),
    visibleCountEl: document.getElementById('messages-visible-count'),
    emptyFilterEl: document.getElementById('messages-filter-empty'),
    resetFilterBtn: document.getElementById('messages-filter-reset'),
    singularNoun: 'message',
    pluralNoun: 'messages',
    matchesFilter: (item, filter) => filter === 'all' || item.dataset.read === '0',
  });

  const copyFallback = text => {
    const area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();
    let ok = false;
    try {
      ok = document.execCommand('copy');
    } catch {
      ok = false;
    }
    document.body.removeChild(area);
    return ok;
  };

  document.addEventListener('click', async e => {
    const copyBtn = e.target.closest('[data-copy-text]');
    if (!copyBtn) return;
    const text = copyBtn.dataset.copyText || '';
    if (!text) return;

    let copied = false;
    if (navigator.clipboard && window.isSecureContext) {
      try {
        await navigator.clipboard.writeText(text);
        copied = true;
      } catch {
        copied = copyFallback(text);
      }
    } else {
      copied = copyFallback(text);
    }
    if (!copied) return;

    if (copyBtn.dataset.copyTimer) {
      window.clearTimeout(Number(copyBtn.dataset.copyTimer));
    }
    const labelEl = copyBtn.querySelector('span');
    const iconEl = copyBtn.querySelector('i');
    const defaultLabel = copyBtn.dataset.copyLabel || 'Copy';
    copyBtn.classList.add('is-copied');
    if (labelEl) labelEl.textContent = 'Copied';
    if (iconEl) iconEl.className = 'fas fa-check';

    copyBtn.dataset.copyTimer = String(window.setTimeout(() => {
      copyBtn.classList.remove('is-copied');
      if (labelEl) labelEl.textContent = defaultLabel;
      if (iconEl) iconEl.className = 'fas fa-copy';
      delete copyBtn.dataset.copyTimer;
    }, 1800));
  });

  window.addEventListener('pagehide', () => {
    activeObjectUrls.forEach(url => URL.revokeObjectURL(url));
    activeObjectUrls.clear();
  });
})();
