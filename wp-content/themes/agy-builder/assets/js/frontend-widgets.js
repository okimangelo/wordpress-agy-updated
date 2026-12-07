/**
 * Lightweight (<1.5 KB) frontend interactivity for AGY Builder Tabs & Contact Form widgets.
 */
(() => {
  'use strict';

  // Accessible Tabs Widget
  document.querySelectorAll('[data-agy-tabs]').forEach((root) => {
    const triggers = root.querySelectorAll('[role="tab"]');
    const panels = root.querySelectorAll('[role="tabpanel"]');
    triggers.forEach((btn) => {
      btn.addEventListener('click', () => {
        const idx = btn.dataset.tabIdx;
        triggers.forEach((t) => {
          const active = t.dataset.tabIdx === idx;
          t.classList.toggle('is-active', active);
          t.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        panels.forEach((p) => {
          p.hidden = p.dataset.panelIdx !== idx;
        });
      });
    });
  });

  // AJAX Contact Form Widget
  document.querySelectorAll('[data-agy-form]').forEach((form) => {
    const statusEl = form.querySelector('.agy-form-status');
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(form);
      const payload = Object.fromEntries(fd.entries());
      if (statusEl) statusEl.textContent = 'Sending…';
      try {
        const res = await fetch(form.action, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload),
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          throw new Error(data.error || `HTTP ${res.status}`);
        }
        form.reset();
        if (statusEl) statusEl.textContent = data.message || 'Message sent!';
      } catch (err) {
        if (statusEl) statusEl.textContent = `Error: ${err.message}`;
      }
    });
  });
})();
