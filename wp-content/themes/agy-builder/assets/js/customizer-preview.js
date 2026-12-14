/**
 * AGY Builder — Beaver Builder-style WordPress Customizer Live Preview.
 * Updates CSS custom properties and dynamically loads selected Google Fonts in real time.
 */
(() => {
  'use strict';

  if (typeof wp === 'undefined' || !wp.customize) return;

  const OPT = 'agy_builder_globals';
  const root = document.documentElement;
  const loadedFonts = new Set();

  function loadGoogleFont(fontName) {
    if (!fontName || fontName === 'System UI' || loadedFonts.has(fontName)) return;
    loadedFonts.add(fontName);
    const slug = encodeURIComponent(fontName).replace(/%20/g, '+');
    const href =
      fontName === 'Bebas Neue'
        ? `https://fonts.googleapis.com/css2?family=${slug}&display=swap`
        : `https://fonts.googleapis.com/css2?family=${slug}:wght@300;400;500;600;700;800&display=swap`;
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = href;
    document.head.appendChild(link);
  }

  function fontStack(fontName) {
    if (!fontName || fontName === 'System UI') {
      return 'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
    }
    return `"${fontName}", system-ui, sans-serif`;
  }

  function bindVar(key, cssVar, formatter = (v) => v) {
    wp.customize(`${OPT}[${key}]`, (value) => {
      value.bind((next) => {
        if (next === '' || next === null || next === undefined) {
          root.style.removeProperty(cssVar);
        } else {
          root.style.setProperty(cssVar, String(formatter(next)));
        }
      });
    });
  }

  // Layout & Colors
  bindVar('primaryColor', '--agy-primary');
  bindVar('accentColor', '--agy-accent');
  bindVar('borderRadius', '--agy-radius', (v) => `${Number(v)}px`);
  bindVar('containerMax', '--agy-container', (v) => `${Number(v)}px`);
  bindVar('bgColor', '--agy-bg');
  bindVar('surfaceColor', '--agy-surface');
  bindVar('linkColor', '--agy-link-color');

  // Body Typography
  wp.customize(`${OPT}[bodyFont]`, (value) => {
    value.bind((next) => {
      loadGoogleFont(next);
      const stack = fontStack(next);
      root.style.setProperty('--agy-font-body', stack);
      root.style.setProperty('--agy-font', stack);
    });
  });
  bindVar('bodyWeight', '--agy-body-weight');
  bindVar('bodySize', '--agy-body-size', (v) => `${Number(v)}px`);
  bindVar('bodyLineHeight', '--agy-body-lh');
  bindVar('bodyColor', '--agy-text');

  // Heading Typography (H1–H6)
  wp.customize(`${OPT}[headingFont]`, (value) => {
    value.bind((next) => {
      loadGoogleFont(next);
      root.style.setProperty('--agy-font-heading', fontStack(next));
    });
  });
  bindVar('headingWeight', '--agy-heading-weight');
  bindVar('headingLineHeight', '--agy-heading-lh');
  bindVar('headingTransform', '--agy-heading-transform');
  bindVar('headingLetterSpacing', '--agy-heading-ls', (v) => `${Number(v)}em`);
  bindVar('headingColor', '--agy-heading-color');
  ['h1Size', 'h2Size', 'h3Size', 'h4Size', 'h5Size', 'h6Size'].forEach((k) => {
    const tag = k.slice(0, 2);
    bindVar(k, `--agy-${tag}-size`, (v) => `${Number(v)}px`);
  });

  // Buttons, Header & Footer
  bindVar('btnBgColor', '--agy-btn-bg');
  bindVar('btnTextColor', '--agy-btn-color');
  bindVar('btnRadius', '--agy-btn-radius', (v) => `${Number(v)}px`);
  bindVar('headerBgColor', '--agy-header-bg');
  bindVar('headerTextColor', '--agy-header-color');
  bindVar('footerBgColor', '--agy-footer-bg');
  bindVar('footerTextColor', '--agy-footer-color');

  wp.customize(`${OPT}[brandName]`, (value) => {
    value.bind((next) => {
      const el = document.querySelector('.agy-brand span:last-child');
      if (el && next) el.textContent = next;
    });
  });

  wp.customize(`${OPT}[headerCtaLabel]`, (value) => {
    value.bind((next) => {
      const el = document.querySelector('.agy-nav-cta');
      if (el && next) el.textContent = next;
    });
  });

  wp.customize(`${OPT}[headerSticky]`, (value) => {
    value.bind((next) => {
      const el = document.querySelector('.agy-site-header');
      if (el) el.style.position = next ? 'sticky' : 'relative';
    });
  });
})();
