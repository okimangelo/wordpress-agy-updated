/**
 * AGY Visual Page Builder — Elementor-style live drag-and-drop editor.
 * Zero dependencies. Uses native <dialog closedby="any"> with Safari fallback,
 * live REST persistence, Undo/Redo, Responsive Viewports, and Global Design Tokens.
 */
(() => {
  'use strict';

  const boot = window.AGY_BUILDER_BOOT;
  const shell = document.getElementById('agy-builder-shell');
  if (!boot || !shell) return;

  const WIDGET_DEFS = [
    { type: 'hero', label: 'Hero Banner', icon: '🌟', defaults: { badge: 'New Release', title: 'Build Faster Visually', subtitle: 'Edit every pixel live on the canvas.', primaryLabel: 'Get Started', primaryUrl: '#', secondaryLabel: 'Learn More', secondaryUrl: '#', align: 'center' } },
    { type: 'heading', label: 'Heading', icon: 'H', defaults: { text: 'Section Heading', tag: 'h2', align: 'left', color: '' } },
    { type: 'text', label: 'Text Editor', icon: '¶', defaults: { text: 'Write rich, clear copy directly in the inspector panel.', align: 'left' } },
    { type: 'button', label: 'Button', icon: '▣', defaults: { label: 'Call to Action', url: '#', style: 'solid', align: 'left' } },
    { type: 'image', label: 'Image', icon: '🖼', defaults: { url: 'https://images.unsplash.com/photo-1618005182384-a83a8bd57fbe?w=1200&q=80', alt: 'Abstract visual', caption: '' } },
    { type: 'feature-grid', label: 'Feature Grid', icon: '▦', defaults: { columns: 3, items: [{ icon: '⚡', title: 'Fast', text: 'Zero runtime bloat.' }, { icon: '📐', title: 'Responsive', text: 'Container-query native.' }, { icon: '🔒', title: 'Secure', text: 'Built for WP AGY.' }] } },
    { type: 'pricing-table', label: 'Pricing Table', icon: '💳', defaults: { plans: [{ name: 'Basic', price: '$19', period: '/mo', featured: false, cta: 'Choose', url: '#', features: ['Core features', 'Email support'] }, { name: 'Pro', price: '$49', period: '/mo', featured: true, cta: 'Start Free', url: '#', features: ['All features', 'Priority SLA'] }, { name: 'Scale', price: '$129', period: '/mo', featured: false, cta: 'Contact', url: '#', features: ['Custom limits', 'Dedicated engineer'] }] } },
    { type: 'accordion', label: 'FAQ Accordion', icon: '▾', defaults: { items: [{ question: 'How does it work?', answer: 'Click any element to customize it live.' }, { question: 'Is it responsive?', answer: 'Yes, test Desktop, Tablet, and Mobile right in the top bar.' }] } },
    { type: 'testimonial', label: 'Testimonial', icon: '❝', defaults: { quote: 'This visual builder transformed our publishing speed.', author: 'Alex Rivera', role: 'Creative Director', rating: 5 } },
    { type: 'spacer-divider', label: 'Spacer / Divider', icon: '—', defaults: { height: 32, showDivider: true } },
    { type: 'stats-counter', label: 'Stats Counter', icon: '📊', defaults: { items: [{ value: '99.9%', label: 'Uptime SLA' }, { value: '<40ms', label: 'Edge TTFB' }, { value: '50k+', label: 'Active Sites' }] } },
    { type: 'cta-banner', label: 'CTA Banner', icon: '📣', defaults: { title: 'Ready to launch faster?', subtitle: 'Ship clean, high-converting WordPress pages in minutes.', ctaLabel: 'Start Building', ctaUrl: '#' } },
    { type: 'video-embed', label: 'Video Embed', icon: '▶', defaults: { url: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', title: 'Product Walkthrough' } },
    { type: 'contact-form', label: 'Contact Form', icon: '✉', defaults: { title: 'Send us a message', submitLabel: 'Send Message' } },
    { type: 'tabs', label: 'Tabs Panel', icon: '🗂', defaults: { items: [{ label: 'Overview', content: 'Fast server-rendered HTML with zero runtime bloat.' }, { label: 'Security', content: 'Ed25519 package signing and plugin capability sandboxing.' }, { label: 'AI & GEO', content: 'Native MCP bridge, OpenAPI 3.1, and /llms.txt.' }] } },
    { type: 'site-logo', label: 'Site Logo', icon: '🏷', defaults: { imageUrl: '', text: '', maxHeight: 36, align: 'left' } },
    { type: 'nav-menu', label: 'Nav Menu', icon: '☰', defaults: { location: 'primary', layout: 'horizontal', align: 'center' } },
  ];

  const state = {
    layout: structuredClone(boot.layout || { version: 1, sections: [] }),
    globals: structuredClone(boot.globals || {}),
    templates: structuredClone(boot.templates || []),
    themeParts: structuredClone(boot.themeParts || []),
    activeTab: 'widgets', // widgets | inspector | navigator
    inspectorSubTab: 'content', // content | style
    viewport: 'desktop',  // desktop | tablet | mobile
    selected: null,       // { kind: 'section'|'widget', sectionId, columnId?, widgetId? }
    history: [],
    future: [],
    saving: false,
  };

  const uid = (prefix) => `${prefix}_${Math.random().toString(36).slice(2, 9)}`;

  function pushHistory() {
    state.history.push(structuredClone(state.layout));
    if (state.history.length > 50) state.history.shift();
    state.future = [];
  }

  function undo() {
    if (!state.history.length) return;
    state.future.push(structuredClone(state.layout));
    state.layout = state.history.pop();
    renderAll();
  }

  function redo() {
    if (!state.future.length) return;
    state.history.push(structuredClone(state.layout));
    state.layout = state.future.pop();
    renderAll();
  }

  function toast(msg) {
    const el = document.createElement('div');
    el.className = 'agy-toast';
    el.textContent = msg;
    document.body.appendChild(el);
    setTimeout(() => el.remove(), 2600);
  }

  function escapeHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  // Light-dismiss dialog fallback for Safari (per Modern Web Guidance)
  function attachLightDismissFallback(dialog) {
    if ('closedBy' in HTMLDialogElement.prototype) return;
    dialog.addEventListener('click', (event) => {
      if (event.target !== dialog) return;
      const rect = dialog.getBoundingClientRect();
      const inside =
        rect.top <= event.clientY &&
        event.clientY <= rect.top + rect.height &&
        rect.left <= event.clientX &&
        event.clientX <= rect.left + rect.width;
      if (!inside) dialog.close();
    });
  }

  const loadedGoogleFonts = new Set();

  function ensureGoogleFontLoaded(fontName) {
    if (!fontName || fontName === 'System UI' || loadedGoogleFonts.has(fontName)) return;
    loadedGoogleFonts.add(fontName);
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

  function resolveFontStack(fontName) {
    if (!fontName || fontName === 'System UI') {
      return 'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
    }
    return `"${fontName}", system-ui, sans-serif`;
  }

  function applyGlobalsToDom() {
    const g = state.globals;
    const root = document.documentElement;
    root.style.setProperty('--agy-primary', g.primaryColor || '#4f46e5');
    root.style.setProperty('--agy-accent', g.accentColor || '#0ea5e9');
    const bodyStack = resolveFontStack(g.bodyFont || 'Plus Jakarta Sans');
    const headingStack = resolveFontStack(g.headingFont || 'Plus Jakarta Sans');
    ensureGoogleFontLoaded(g.bodyFont);
    ensureGoogleFontLoaded(g.headingFont);
    root.style.setProperty('--agy-font', bodyStack);
    root.style.setProperty('--agy-font-body', bodyStack);
    root.style.setProperty('--agy-font-heading', headingStack);
    root.style.setProperty('--agy-body-size', `${Number(g.bodySize ?? 16)}px`);
    root.style.setProperty('--agy-body-weight', String(g.bodyWeight || '400'));
    root.style.setProperty('--agy-body-lh', String(g.bodyLineHeight ?? 1.65));
    root.style.setProperty('--agy-heading-weight', String(g.headingWeight || '700'));
    root.style.setProperty('--agy-heading-lh', String(g.headingLineHeight ?? 1.2));
    root.style.setProperty('--agy-heading-transform', String(g.headingTransform || 'none'));
    root.style.setProperty('--agy-h1-size', `${Number(g.h1Size ?? 48)}px`);
    root.style.setProperty('--agy-h2-size', `${Number(g.h2Size ?? 36)}px`);
    root.style.setProperty('--agy-h3-size', `${Number(g.h3Size ?? 28)}px`);
    root.style.setProperty('--agy-h4-size', `${Number(g.h4Size ?? 22)}px`);
    root.style.setProperty('--agy-h5-size', `${Number(g.h5Size ?? 18)}px`);
    root.style.setProperty('--agy-h6-size', `${Number(g.h6Size ?? 15)}px`);
    root.style.setProperty('--agy-radius', `${Number(g.borderRadius ?? 12)}px`);
    root.style.setProperty('--agy-container', `${Number(g.containerMax ?? 1140)}px`);

    const meta = document.querySelector('meta[name="color-scheme"]');
    if (meta && g.colorScheme) {
      meta.content = g.colorScheme;
      try {
        if (g.colorScheme === 'light dark') {
          localStorage.removeItem('agy-color-scheme');
        } else {
          localStorage.setItem('agy-color-scheme', g.colorScheme);
        }
      } catch (_) {}
    }
  }

  function findSelectedNode() {
    if (!state.selected) return null;
    const sec = state.layout.sections.find((s) => s.id === state.selected.sectionId);
    if (!sec) return null;
    if (state.selected.kind === 'section') return { kind: 'section', section: sec };
    for (const col of sec.columns) {
      const w = col.widgets.find((item) => item.id === state.selected.widgetId);
      if (w) return { kind: 'widget', section: sec, column: col, widget: w };
    }
    return null;
  }

  function renderWidgetHtml(w) {
    const s = w.settings || {};
    switch (w.type) {
      case 'heading': {
        const tag = ['h1', 'h2', 'h3', 'h4'].includes(s.tag) ? s.tag : 'h2';
        const style = s.color ? `style="color:${escapeHtml(s.color)}"` : '';
        return `<${tag} class="agy-heading agy-align-${escapeHtml(s.align || 'left')}" ${style}>${escapeHtml(s.text || 'Heading')}</${tag}>`;
      }
      case 'text':
        return `<div class="agy-text agy-align-${escapeHtml(s.align || 'left')}"><p>${escapeHtml(s.text || '').replace(/\n/g, '<br>')}</p></div>`;
      case 'button':
        return `<div class="agy-btn-wrap agy-align-${escapeHtml(s.align || 'left')}"><a class="agy-btn agy-btn-${escapeHtml(s.style || 'solid')}" href="${escapeHtml(s.url || '#')}" onclick="return false">${escapeHtml(s.label || 'Button')}</a></div>`;
      case 'image':
        return `<figure class="agy-image"><img src="${escapeHtml(s.url || '')}" alt="${escapeHtml(s.alt || '')}" />${s.caption ? `<figcaption>${escapeHtml(s.caption)}</figcaption>` : ''}</figure>`;
      case 'hero':
        return `<div class="agy-hero agy-align-${escapeHtml(s.align || 'center')}">
          ${s.badge ? `<span class="agy-badge">${escapeHtml(s.badge)}</span>` : ''}
          <h1 class="agy-hero-title">${escapeHtml(s.title || '')}</h1>
          ${s.subtitle ? `<p class="agy-hero-sub">${escapeHtml(s.subtitle)}</p>` : ''}
          <div class="agy-hero-actions">
            ${s.primaryLabel ? `<a class="agy-btn agy-btn-solid" href="#" onclick="return false">${escapeHtml(s.primaryLabel)}</a>` : ''}
            ${s.secondaryLabel ? `<a class="agy-btn agy-btn-outline" href="#" onclick="return false">${escapeHtml(s.secondaryLabel)}</a>` : ''}
          </div>
        </div>`;
      case 'feature-grid':
        return `<div class="agy-feature-grid" style="--agy-cards-cols:${Number(s.columns || 3)};">
          ${(s.items || []).map((it) => `<article class="agy-feature-card"><div class="agy-feature-icon">${escapeHtml(it.icon || '✦')}</div><h3>${escapeHtml(it.title)}</h3><p>${escapeHtml(it.text)}</p></article>`).join('')}
        </div>`;
      case 'pricing-table':
        return `<div class="agy-pricing-grid">
          ${(s.plans || []).map((p) => `<article class="agy-pricing-card${p.featured ? ' is-featured' : ''}">${p.featured ? '<span class="agy-plan-tag">Most Popular</span>' : ''}<h3>${escapeHtml(p.name)}</h3><div class="agy-plan-price"><strong>${escapeHtml(p.price)}</strong><span>${escapeHtml(p.period || '')}</span></div><ul class="agy-plan-features">${(p.features || []).map((f) => `<li>✓ ${escapeHtml(f)}</li>`).join('')}</ul><a class="agy-btn ${p.featured ? 'agy-btn-solid' : 'agy-btn-outline'}" href="#" onclick="return false">${escapeHtml(p.cta || 'Choose')}</a></article>`).join('')}
        </div>`;
      case 'accordion':
        return `<div class="agy-accordion">${(s.items || []).map((it, i) => `<details class="agy-acc-item"${i === 0 ? ' open' : ''}><summary>${escapeHtml(it.question)}</summary><div class="agy-acc-body"><p>${escapeHtml(it.answer)}</p></div></details>`).join('')}</div>`;
      case 'testimonial': {
        const r = Math.max(1, Math.min(5, Number(s.rating || 5)));
        return `<blockquote class="agy-testimonial"><div class="agy-stars">${'★'.repeat(r)}${'☆'.repeat(5 - r)}</div><p>“${escapeHtml(s.quote || '')}”</p><footer><strong>${escapeHtml(s.author || '')}</strong><span>${escapeHtml(s.role || '')}</span></footer></blockquote>`;
      }
      case 'spacer-divider':
        return `<div class="agy-spacer" style="height:${Number(s.height || 32)}px;">${s.showDivider ? '<hr class="agy-divider" />' : ''}</div>`;
      case 'stats-counter':
        return `<div class="agy-stats-grid">${(s.items || []).map((it) => `<div class="agy-stat-card"><strong class="agy-stat-value">${escapeHtml(it.value)}</strong><span class="agy-stat-label">${escapeHtml(it.label)}</span></div>`).join('')}</div>`;
      case 'cta-banner':
        return `<div class="agy-cta-banner"><div class="agy-cta-copy"><h2>${escapeHtml(s.title || '')}</h2>${s.subtitle ? `<p>${escapeHtml(s.subtitle)}</p>` : ''}</div><a class="agy-btn agy-btn-solid" href="#" onclick="return false">${escapeHtml(s.ctaLabel || 'Get Started')}</a></div>`;
      case 'video-embed':
        return `<div class="agy-video-wrap agy-video-placeholder"><span>▶ Video: ${escapeHtml(s.title || s.url || 'Set URL in Inspector')}</span></div>`;
      case 'contact-form':
        return `<div class="agy-contact-form"><h3>${escapeHtml(s.title || 'Contact Form')}</h3><div class="agy-form-row"><label>Name<input disabled placeholder="Your name" /></label><label>Email<input disabled placeholder="you@example.com" /></label></div><label>Message<textarea disabled rows="2" placeholder="How can we help?"></textarea></label><button type="button" class="agy-btn agy-btn-solid" disabled>${escapeHtml(s.submitLabel || 'Send Message')}</button></div>`;
      case 'tabs':
        return `<div class="agy-tabs-widget"><div class="agy-tabs-list">${(s.items || []).map((it, i) => `<button type="button" class="agy-tabs-trigger${i === 0 ? ' is-active' : ''}">${escapeHtml(it.label)}</button>`).join('')}</div><div class="agy-tabs-panel"><p>${escapeHtml((s.items?.[0]?.content) || '')}</p></div></div>`;
      case 'site-logo':
        return `<div class="agy-site-logo agy-align-${escapeHtml(s.align || 'left')}"><span class="agy-brand">${s.imageUrl ? `<img src="${escapeHtml(s.imageUrl)}" alt="Logo" class="agy-site-logo-img" style="max-height:${Number(s.maxHeight || 36)}px;" />` : `<span class="agy-brand-dot">✦</span><span>${escapeHtml(s.text || boot.postTitle || 'Site Logo')}</span>`}</span></div>`;
      case 'nav-menu':
        return `<nav class="agy-tb-nav agy-tb-nav-${escapeHtml(s.layout || 'horizontal')} agy-align-${escapeHtml(s.align || 'center')}"><ul class="agy-tb-nav-list"><li><a href="#" onclick="return false">Home</a></li><li><a href="#" onclick="return false">About</a></li><li><a href="#" onclick="return false">Services</a></li><li><a href="#" onclick="return false">Contact</a></li></ul></nav>`;
      default:
        return `<div class="agy-text"><p>Widget: ${escapeHtml(w.type)}</p></div>`;
    }
  }

  function addSection(columnWidths = [100]) {
    pushHistory();
    const secId = uid('sec');
    const sec = {
      id: secId,
      label: `Section ${state.layout.sections.length + 1}`,
      settings: { bg: 'surface', padding: '64px 24px', maxWidth: '1140px' },
      columns: columnWidths.map((w) => ({ id: uid('col'), width: w, widgets: [] })),
    };
    state.layout.sections.push(sec);
    state.selected = { kind: 'section', sectionId: secId };
    state.activeTab = 'widgets';
    renderAll();
  }

  function insertWidget(type, targetSectionId = null, targetColId = null) {
    const def = WIDGET_DEFS.find((d) => d.type === type);
    if (!def) return;
    pushHistory();

    if (!state.layout.sections.length) {
      addSection([100]);
    }
    const sec =
      state.layout.sections.find((s) => s.id === (targetSectionId || state.selected?.sectionId)) ||
      state.layout.sections[state.layout.sections.length - 1];
    const col =
      sec.columns.find((c) => c.id === (targetColId || state.selected?.columnId)) || sec.columns[0];

    const widget = { id: uid('w'), type: def.type, settings: structuredClone(def.defaults) };
    col.widgets.push(widget);
    state.selected = { kind: 'widget', sectionId: sec.id, columnId: col.id, widgetId: widget.id };
    state.activeTab = 'inspector';
    renderAll();
  }

  async function saveLayout() {
    state.saving = true;
    renderTopbar();
    try {
      const res = await fetch(`${boot.restUrl}/layout/${boot.postId}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': boot.nonce },
        body: JSON.stringify({ layout: state.layout }),
      });
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      toast('Page published & edge cache purged!');
    } catch (err) {
      toast(`Save failed: ${err.message}`);
    } finally {
      state.saving = false;
      renderTopbar();
    }
  }

  async function saveGlobals() {
    try {
      const res = await fetch(`${boot.restUrl}/globals`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': boot.nonce },
        body: JSON.stringify(state.globals),
      });
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      applyGlobalsToDom();
      toast('Global Design System saved!');
    } catch (err) {
      toast(`Failed to save globals: ${err.message}`);
    }
  }

  // Initial Shell Structure
  shell.innerHTML = `
    <header class="agy-topbar" id="agy-topbar"></header>
    <aside class="agy-sidebar">
      <div class="agy-tabs" id="agy-tabs"></div>
      <div class="agy-sidebar-body" id="agy-sidebar-body"></div>
    </aside>
    <main class="agy-canvas-wrap">
      <div class="agy-canvas-stage" id="agy-canvas-stage" data-viewport="desktop"></div>
    </main>
    <dialog class="agy-modal" id="agy-templates-modal" closedby="any" aria-labelledby="agy-tpl-title"></dialog>
    <dialog class="agy-modal" id="agy-globals-modal" closedby="any" aria-labelledby="agy-glb-title"></dialog>
    <dialog class="agy-modal" id="agy-themebuilder-modal" closedby="any" aria-labelledby="agy-tb-title"></dialog>
  `;

  const topbarEl = shell.querySelector('#agy-topbar');
  const tabsEl = shell.querySelector('#agy-tabs');
  const sidebarBodyEl = shell.querySelector('#agy-sidebar-body');
  const stageEl = shell.querySelector('#agy-canvas-stage');
  const tplModal = shell.querySelector('#agy-templates-modal');
  const glbModal = shell.querySelector('#agy-globals-modal');
  const tbModal = shell.querySelector('#agy-themebuilder-modal');

  attachLightDismissFallback(tplModal);
  attachLightDismissFallback(glbModal);
  attachLightDismissFallback(tbModal);

  function renderTopbar() {
    const partBadge = boot.partType ? `<span class="agy-tpl-badge">${escapeHtml(boot.partType)}</span>` : '';
    topbarEl.innerHTML = `
      <div class="agy-topbar-group">
        <span class="agy-topbar-brand"><span>✦</span> AGY Builder ${partBadge}</span>
        <button class="agy-tool-btn" data-action="templates">Templates</button>
        <button class="agy-tool-btn" data-action="themebuilder">Theme Builder</button>
        <button class="agy-tool-btn" data-action="globals">Theme Styles</button>
      </div>
      <div class="agy-topbar-group">
        <button class="agy-tool-btn ${state.viewport === 'desktop' ? 'is-active' : ''}" data-vp="desktop">🖥 Desktop</button>
        <button class="agy-tool-btn ${state.viewport === 'tablet' ? 'is-active' : ''}" data-vp="tablet">📱 Tablet</button>
        <button class="agy-tool-btn ${state.viewport === 'mobile' ? 'is-active' : ''}" data-vp="mobile">📲 Mobile</button>
      </div>
      <div class="agy-topbar-group">
        <button class="agy-tool-btn" data-action="undo" ${state.history.length ? '' : 'disabled'}>↶ Undo</button>
        <button class="agy-tool-btn" data-action="redo" ${state.future.length ? '' : 'disabled'}>↷ Redo</button>
        <button class="agy-tool-btn is-primary" data-action="save">${state.saving ? 'Saving…' : 'Publish'}</button>
        <a class="agy-tool-btn" href="${escapeHtml(boot.exitUrl)}" style="text-decoration:none;">✕ Exit</a>
      </div>
    `;

    topbarEl.querySelectorAll('[data-vp]').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.viewport = btn.dataset.vp;
        stageEl.dataset.viewport = state.viewport;
        renderTopbar();
      });
    });

    topbarEl.querySelector('[data-action="undo"]')?.addEventListener('click', undo);
    topbarEl.querySelector('[data-action="redo"]')?.addEventListener('click', redo);
    topbarEl.querySelector('[data-action="save"]')?.addEventListener('click', saveLayout);
    topbarEl.querySelector('[data-action="templates"]')?.addEventListener('click', () => openTemplatesModal('All'));
    topbarEl.querySelector('[data-action="themebuilder"]')?.addEventListener('click', () => openThemeBuilderModal('header'));
    topbarEl.querySelector('[data-action="globals"]')?.addEventListener('click', openGlobalsModal);
  }

  function renderTabs() {
    const tabs = [
      { id: 'widgets', label: 'Widgets' },
      { id: 'inspector', label: 'Inspector' },
      { id: 'navigator', label: 'Navigator' },
    ];
    tabsEl.innerHTML = tabs
      .map((t) => `<button class="agy-tab-btn ${state.activeTab === t.id ? 'is-active' : ''}" data-tab="${t.id}">${t.label}</button>`)
      .join('');
    tabsEl.querySelectorAll('[data-tab]').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.activeTab = btn.dataset.tab;
        renderTabs();
        renderSidebarBody();
      });
    });
  }

  function renderSidebarBody() {
    if (state.activeTab === 'widgets') {
      sidebarBodyEl.innerHTML = `
        <div class="agy-widget-palette">
          ${WIDGET_DEFS.map((w) => `<div class="agy-palette-item" draggable="true" data-widget-type="${w.type}"><span class="agy-palette-icon">${w.icon}</span><span>${w.label}</span></div>`).join('')}
        </div>
        <div class="agy-sidebar-section">
          <div class="agy-sidebar-caption">Add Section Layout</div>
          <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:6px;">
            <button class="agy-tool-btn" data-add-sec="100">1 Col</button>
            <button class="agy-tool-btn" data-add-sec="50,50">2 Col</button>
            <button class="agy-tool-btn" data-add-sec="33,33,34">3 Col</button>
          </div>
        </div>
      `;
      sidebarBodyEl.querySelectorAll('[data-widget-type]').forEach((el) => {
        el.addEventListener('click', () => insertWidget(el.dataset.widgetType));
        el.addEventListener('dragstart', (e) => {
          e.dataTransfer.setData('text/agy-widget-type', el.dataset.widgetType);
        });
      });
      sidebarBodyEl.querySelectorAll('[data-add-sec]').forEach((btn) => {
        btn.addEventListener('click', () => addSection(btn.dataset.addSec.split(',').map(Number)));
      });
      return;
    }

    if (state.activeTab === 'navigator') {
      sidebarBodyEl.innerHTML = state.layout.sections
        .map((sec) => {
          const secSel = state.selected?.kind === 'section' && state.selected.sectionId === sec.id ? 'is-selected' : '';
          const children = sec.columns
            .flatMap((col) =>
              col.widgets.map((w) => {
                const wSel = state.selected?.widgetId === w.id ? 'is-selected' : '';
                return `<div class="agy-nav-node ${wSel}" data-nav-widget="${w.id}" data-nav-sec="${sec.id}" data-nav-col="${col.id}"><span>↳ ${escapeHtml(w.type)}</span></div>`;
              })
            )
            .join('');
          return `<div class="agy-nav-node ${secSel}" data-nav-sec-only="${sec.id}"><strong>${escapeHtml(sec.label || 'Section')}</strong><span>${sec.columns.length} col</span></div><div class="agy-nav-children">${children}</div>`;
        })
        .join('');

      sidebarBodyEl.querySelectorAll('[data-nav-sec-only]').forEach((el) => {
        el.addEventListener('click', () => {
          state.selected = { kind: 'section', sectionId: el.dataset.navSecOnly };
          state.activeTab = 'inspector';
          renderAll();
        });
      });
      sidebarBodyEl.querySelectorAll('[data-nav-widget]').forEach((el) => {
        el.addEventListener('click', () => {
          state.selected = { kind: 'widget', sectionId: el.dataset.navSec, columnId: el.dataset.navCol, widgetId: el.dataset.navWidget };
          state.activeTab = 'inspector';
          renderAll();
        });
      });
      return;
    }

    // Inspector Tab
    const node = findSelectedNode();
    if (!node) {
      sidebarBodyEl.innerHTML = `<p class="agy-empty-hint">Click any section or widget on the canvas to edit its Content, Style, and Layout settings.</p>`;
      return;
    }

    if (node.kind === 'section') {
      const s = node.section.settings;
      const isGlobal = Number(node.section.globalId || 0) > 0;
      const globalPart = isGlobal ? state.themeParts.find((p) => Number(p.id) === Number(node.section.globalId)) : null;
      const globalBanner = isGlobal
        ? `<div class="agy-global-banner">
             <strong>🌐 Synced Global Section</strong>
             <p>This section is linked to <em>${escapeHtml(node.section.globalTitle || globalPart?.title || '#' + node.section.globalId)}</em>. Edit the global source to update every page using it.</p>
             <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:8px;">
               ${globalPart?.edit_url ? `<a class="agy-tool-btn is-active" href="${escapeHtml(globalPart.edit_url)}">✦ Edit Global Source</a>` : ''}
               <button class="agy-tool-btn" data-sec-act="unlink-global">Unlink (Local Copy)</button>
             </div>
           </div>`
        : '';

      sidebarBodyEl.innerHTML = `
        ${globalBanner}
        <div class="agy-field"><label>Section Label</label><input data-sec-prop="label" value="${escapeHtml(node.section.label || '')}" /></div>
        <div class="agy-field"><label>Background</label>
          <select data-sec-setting="bg">
            ${['surface', 'subtle', 'gradient', 'dark'].map((bg) => `<option value="${bg}" ${s.bg === bg ? 'selected' : ''}>${bg}</option>`).join('')}
          </select>
        </div>
        <div class="agy-field"><label>Padding</label><input data-sec-setting="padding" value="${escapeHtml(s.padding || '64px 24px')}" /></div>
        <div class="agy-field"><label>Max Width</label><input data-sec-setting="maxWidth" value="${escapeHtml(s.maxWidth || '1140px')}" /></div>
        <div class="agy-inspector-actions">
          ${!isGlobal && boot.partType !== 'section' ? '<button class="agy-tool-btn is-active" data-sec-act="save-global">🌐 Save as Global</button>' : ''}
          <button class="agy-tool-btn" data-sec-act="duplicate">Duplicate</button>
          <button class="agy-tool-btn is-danger" data-sec-act="delete">Delete Section</button>
        </div>
      `;
      sidebarBodyEl.querySelector('[data-sec-prop="label"]').addEventListener('input', (e) => {
        node.section.label = e.target.value;
        renderCanvas();
      });
      sidebarBodyEl.querySelectorAll('[data-sec-setting]').forEach((el) => {
        el.addEventListener('input', (e) => {
          node.section.settings[el.dataset.secSetting] = e.target.value;
          renderCanvas();
        });
      });
      sidebarBodyEl.querySelector('[data-sec-act="save-global"]')?.addEventListener('click', async () => {
        const title = node.section.label || 'Global Section';
        try {
          const res = await fetch(`${boot.restUrl}/global-sections`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': boot.nonce },
            body: JSON.stringify({ title, section: node.section }),
          });
          const data = await res.json();
          if (!res.ok) throw new Error(data.error || `HTTP ${res.status}`);
          pushHistory();
          node.section.globalId = data.globalId;
          node.section.globalTitle = data.title;
          state.themeParts.unshift({
            id: data.globalId,
            title: data.title,
            part_type: 'section',
            display_rules: { location: 'entire_site', include_ids: [], exclude_ids: [] },
            edit_url: data.edit_url,
            layout: { version: 1, sections: [structuredClone(node.section)] },
          });
          renderAll();
          toast(`Saved "${data.title}" as a Global Section!`);
        } catch (err) {
          toast(`Save global section failed: ${err.message}`);
        }
      });
      sidebarBodyEl.querySelector('[data-sec-act="unlink-global"]')?.addEventListener('click', () => {
        pushHistory();
        delete node.section.globalId;
        delete node.section.globalTitle;
        renderAll();
        toast('Unlinked into a local section copy');
      });
      sidebarBodyEl.querySelector('[data-sec-act="duplicate"]').addEventListener('click', () => {
        pushHistory();
        const copy = structuredClone(node.section);
        copy.id = uid('sec');
        copy.label = `${copy.label || 'Section'} Copy`;
        copy.columns.forEach((c) => {
          c.id = uid('col');
          c.widgets.forEach((w) => (w.id = uid('w')));
        });
        state.layout.sections.push(copy);
        renderAll();
      });
      sidebarBodyEl.querySelector('[data-sec-act="delete"]').addEventListener('click', () => {
        pushHistory();
        state.layout.sections = state.layout.sections.filter((sec) => sec.id !== node.section.id);
        state.selected = null;
        renderAll();
      });
      return;
    }

    // Widget Inspector (Content | Style sub-tabs)
    const w = node.widget;
    w.style = w.style || {};

    const subTabsHtml = `
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-bottom:6px;">
        <button class="agy-tool-btn ${state.inspectorSubTab === 'content' ? 'is-active' : ''}" data-subtab="content">Content</button>
        <button class="agy-tool-btn ${state.inspectorSubTab === 'style' ? 'is-active' : ''}" data-subtab="style">Style &amp; Motion</button>
      </div>
    `;

    let bodyFields = '';
    if (state.inspectorSubTab === 'style') {
      const st = w.style;
      bodyFields = `
        <div class="agy-field"><label>Background Color (CSS / Hex)</label><input data-w-style="bgColor" placeholder="e.g. #eef2ff or transparent" value="${escapeHtml(st.bgColor || '')}" /></div>
        <div class="agy-field"><label>Text Color (CSS / Hex)</label><input data-w-style="textColor" placeholder="e.g. #0f172a" value="${escapeHtml(st.textColor || '')}" /></div>
        <div class="agy-field"><label>Padding</label><input data-w-style="padding" placeholder="e.g. 16px 20px" value="${escapeHtml(st.padding || '')}" /></div>
        <div class="agy-field"><label>Border Radius (px)</label><input type="number" min="0" max="48" data-w-style="borderRadius" value="${escapeHtml(st.borderRadius ?? '')}" /></div>
        <div class="agy-field"><label>Entrance Animation</label>
          <select data-w-style="animation">
            <option value="" ${!st.animation ? 'selected' : ''}>None</option>
            <option value="fade-up" ${st.animation === 'fade-up' ? 'selected' : ''}>Fade Up</option>
            <option value="zoom-in" ${st.animation === 'zoom-in' ? 'selected' : ''}>Zoom In</option>
            <option value="slide-left" ${st.animation === 'slide-left' ? 'selected' : ''}>Slide Left</option>
          </select>
        </div>
      `;
    } else {
      bodyFields = Object.entries(w.settings || {})
        .map(([key, val]) => {
          if (typeof val === 'boolean') {
            return `<div class="agy-field"><label><input type="checkbox" data-w-key="${key}" ${val ? 'checked' : ''} /> ${escapeHtml(key)}</label></div>`;
          }
          if (typeof val === 'object') {
            return `<div class="agy-field"><label>${escapeHtml(key)} (JSON)</label><textarea data-w-json="${key}">${escapeHtml(JSON.stringify(val, null, 2))}</textarea></div>`;
          }
          if (String(val).length > 70 || key === 'text' || key === 'subtitle' || key === 'quote') {
            return `<div class="agy-field"><label>${escapeHtml(key)}</label><textarea data-w-key="${key}">${escapeHtml(val)}</textarea></div>`;
          }
          return `<div class="agy-field"><label>${escapeHtml(key)}</label><input data-w-key="${key}" value="${escapeHtml(val)}" /></div>`;
        })
        .join('');
    }

    sidebarBodyEl.innerHTML = `
      <div class="agy-widget-eyebrow">Widget: ${escapeHtml(w.type)}</div>
      ${subTabsHtml}
      ${bodyFields}
      <div class="agy-inspector-actions">
        <button class="agy-tool-btn" data-w-act="up">↑ Move Up</button>
        <button class="agy-tool-btn" data-w-act="down">↓ Move Down</button>
        <button class="agy-tool-btn" data-w-act="dup">Duplicate</button>
        <button class="agy-tool-btn is-danger" data-w-act="del">Delete</button>
      </div>
    `;

    sidebarBodyEl.querySelectorAll('[data-subtab]').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.inspectorSubTab = btn.dataset.subtab;
        renderSidebarBody();
      });
    });

    sidebarBodyEl.querySelectorAll('[data-w-style]').forEach((el) => {
      el.addEventListener('input', (e) => {
        w.style[el.dataset.wStyle] = e.target.value;
        renderCanvas();
      });
    });

    sidebarBodyEl.querySelectorAll('[data-w-key]').forEach((el) => {
      const evt = el.type === 'checkbox' ? 'change' : 'input';
      el.addEventListener(evt, (e) => {
        const k = el.dataset.wKey;
        w.settings[k] = el.type === 'checkbox' ? e.target.checked : e.target.value;
        renderCanvas();
      });
    });

    sidebarBodyEl.querySelectorAll('[data-w-json]').forEach((el) => {
      el.addEventListener('change', (e) => {
        try {
          w.settings[el.dataset.wJson] = JSON.parse(e.target.value);
          renderCanvas();
        } catch (_) {
          toast('Invalid JSON in widget field');
        }
      });
    });

    const idx = node.column.widgets.findIndex((item) => item.id === w.id);
    sidebarBodyEl.querySelector('[data-w-act="up"]').addEventListener('click', () => {
      if (idx <= 0) return;
      pushHistory();
      [node.column.widgets[idx - 1], node.column.widgets[idx]] = [node.column.widgets[idx], node.column.widgets[idx - 1]];
      renderAll();
    });
    sidebarBodyEl.querySelector('[data-w-act="down"]').addEventListener('click', () => {
      if (idx >= node.column.widgets.length - 1) return;
      pushHistory();
      [node.column.widgets[idx + 1], node.column.widgets[idx]] = [node.column.widgets[idx], node.column.widgets[idx + 1]];
      renderAll();
    });
    sidebarBodyEl.querySelector('[data-w-act="dup"]').addEventListener('click', () => {
      pushHistory();
      const clone = structuredClone(w);
      clone.id = uid('w');
      node.column.widgets.splice(idx + 1, 0, clone);
      renderAll();
    });
    sidebarBodyEl.querySelector('[data-w-act="del"]').addEventListener('click', () => {
      pushHistory();
      node.column.widgets.splice(idx, 1);
      state.selected = null;
      renderAll();
    });
  }

  function renderCanvas() {
    const sectionsHtml = state.layout.sections
      .map((sec, sIdx) => {
        const isSel = state.selected?.kind === 'section' && state.selected.sectionId === sec.id;
        const gridCols = sec.columns.map((c) => `${c.width || 100}fr`).join(' ');
        const colsHtml = sec.columns
          .map((col) => {
            const widgetsHtml = col.widgets
              .map((w) => {
                const wSel = state.selected?.widgetId === w.id ? 'is-selected' : '';
                const st = w.style || {};
                const styleRules = [
                  st.bgColor ? `background:${escapeHtml(st.bgColor)}` : '',
                  st.textColor ? `color:${escapeHtml(st.textColor)}` : '',
                  st.padding ? `padding:${escapeHtml(st.padding)}` : '',
                  st.borderRadius !== undefined && st.borderRadius !== '' ? `border-radius:${Number(st.borderRadius)}px` : '',
                ].filter(Boolean).join(';');
                const animCls = st.animation ? `agy-anim-${escapeHtml(st.animation)}` : '';
                return `<div class="agy-widget agy-widget-${escapeHtml(w.type)} ${animCls} ${wSel}" data-sec="${sec.id}" data-col="${col.id}" data-widget="${w.id}" ${styleRules ? `style="${styleRules}"` : ''}>${renderWidgetHtml(w)}</div>`;
              })
              .join('');
            return `<div class="agy-column" data-drop-sec="${sec.id}" data-drop-col="${col.id}">${widgetsHtml || '<div style="padding:24px;border:1px dashed var(--agy-border);border-radius:8px;text-align:center;color:var(--agy-muted);font-size:0.85rem;">Drop a widget here</div>'}</div>`;
          })
          .join('');

        const isGlobalSec = Number(sec.globalId || 0) > 0;
        const globalCls = isGlobalSec ? 'is-global-section' : '';
        const globalBadge = isGlobalSec ? '🌐 ' : '';
        return `
          <section class="agy-section agy-bg-${escapeHtml(sec.settings?.bg || 'surface')} ${isSel ? 'is-selected' : ''} ${globalCls}" data-sec-box="${sec.id}" style="--agy-sec-pad:${escapeHtml(sec.settings?.padding || '64px 24px')};--agy-sec-max:${escapeHtml(sec.settings?.maxWidth || '1140px')};">
            <div class="agy-section-bar">
              <span>${globalBadge}${escapeHtml(sec.label || 'Section')}</span>
              <button data-sec-move="${sIdx}:-1" title="Move Up">↑</button>
              <button data-sec-move="${sIdx}:1" title="Move Down">↓</button>
              <button data-sec-edit="${sec.id}" title="Edit Section">⚙</button>
            </div>
            <div class="agy-section-inner" style="--agy-grid-cols:${gridCols};">${colsHtml}</div>
          </section>
        `;
      })
      .join('');

    stageEl.innerHTML = `${sectionsHtml}<div class="agy-add-section-bar"><button class="agy-btn agy-btn-outline" id="agy-canvas-add-sec">+ Add Section</button></div>`;

    stageEl.querySelector('#agy-canvas-add-sec')?.addEventListener('click', () => addSection([100]));

    stageEl.querySelectorAll('[data-widget]').forEach((el) => {
      el.addEventListener('click', (e) => {
        e.stopPropagation();
        state.selected = { kind: 'widget', sectionId: el.dataset.sec, columnId: el.dataset.col, widgetId: el.dataset.widget };
        state.activeTab = 'inspector';
        renderAll();
      });
    });

    stageEl.querySelectorAll('[data-sec-edit]').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        state.selected = { kind: 'section', sectionId: btn.dataset.secEdit };
        state.activeTab = 'inspector';
        renderAll();
      });
    });

    stageEl.querySelectorAll('[data-sec-move]').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        const [i, delta] = btn.dataset.secMove.split(':').map(Number);
        const target = i + delta;
        if (target < 0 || target >= state.layout.sections.length) return;
        pushHistory();
        [state.layout.sections[i], state.layout.sections[target]] = [state.layout.sections[target], state.layout.sections[i]];
        renderAll();
      });
    });

    // Drag-and-drop widget insertion into columns
    stageEl.querySelectorAll('[data-drop-col]').forEach((colEl) => {
      colEl.addEventListener('dragover', (e) => e.preventDefault());
      colEl.addEventListener('drop', (e) => {
        e.preventDefault();
        const type = e.dataTransfer.getData('text/agy-widget-type');
        if (type) insertWidget(type, colEl.dataset.dropSec, colEl.dataset.dropCol);
      });
    });
  }

  function openTemplatesModal(activeCategory = 'All') {
    const categories = ['All', ...new Set(state.templates.map((t) => t.category || 'Starter'))];
    const filtered =
      activeCategory === 'All'
        ? state.templates
        : state.templates.filter((t) => (t.category || 'Starter') === activeCategory);

    tplModal.innerHTML = `
      <div class="agy-modal-header">
        <h2 id="agy-tpl-title">Page Template Library (${state.templates.length})</h2>
        <button class="agy-tool-btn" id="agy-tpl-close">✕ Close</button>
      </div>
      <div class="agy-tpl-save-row">
        <input id="agy-save-tpl-name" class="agy-tpl-input" placeholder="Save current page as reusable template…" />
        <button class="agy-tool-btn is-primary" id="agy-save-tpl-btn">Save Template</button>
      </div>
      <div class="agy-tpl-filters" role="tablist" aria-label="Filter templates by category">
        ${categories.map((cat) => `<button type="button" class="agy-tool-btn ${cat === activeCategory ? 'is-active' : ''}" data-tpl-cat="${escapeHtml(cat)}">${escapeHtml(cat)}</button>`).join('')}
      </div>
      <div class="agy-template-grid">
        ${filtered.map((t) => `<div class="agy-template-card"><span class="agy-tpl-badge">${escapeHtml(t.category || 'Starter')}</span><h3>${escapeHtml(t.name)}</h3><p>${escapeHtml(t.description)}</p><button class="agy-tool-btn is-active" data-load-tpl="${escapeHtml(t.id)}">Apply Template</button></div>`).join('')}
      </div>
      <div class="agy-field">
        <label>Layout JSON (Export / Paste to Import)</label>
        <textarea id="agy-json-io" style="min-height:130px;font-family:monospace;font-size:0.78rem;">${escapeHtml(JSON.stringify(state.layout, null, 2))}</textarea>
      </div>
      <div style="margin-top:10px;display:flex;gap:8px;justify-content:flex-end;">
        <button class="agy-tool-btn is-primary" id="agy-json-import">Import JSON</button>
      </div>
    `;
    tplModal.querySelector('#agy-tpl-close').addEventListener('click', () => tplModal.close());
    tplModal.querySelectorAll('[data-tpl-cat]').forEach((btn) => {
      btn.addEventListener('click', () => openTemplatesModal(btn.dataset.tplCat));
    });
    tplModal.querySelector('#agy-save-tpl-btn').addEventListener('click', async () => {
      const name = tplModal.querySelector('#agy-save-tpl-name').value.trim();
      if (!name) return toast('Enter a template name first');
      try {
        const res = await fetch(`${boot.restUrl}/templates`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': boot.nonce },
          body: JSON.stringify({ name, layout: state.layout }),
        });
        const data = await res.json();
        if (!res.ok) throw new Error(data.error || `HTTP ${res.status}`);
        state.templates.push(data.template);
        toast(`Saved template "${name}"`);
        openTemplatesModal(activeCategory);
      } catch (err) {
        toast(`Save template failed: ${err.message}`);
      }
    });
    tplModal.querySelectorAll('[data-load-tpl]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const tpl = state.templates.find((t) => t.id === btn.dataset.loadTpl);
        if (!tpl) return;
        pushHistory();
        state.layout = structuredClone(tpl.layout);
        state.selected = null;
        tplModal.close();
        renderAll();
        toast(`Applied "${tpl.name}" template`);
      });
    });
    tplModal.querySelector('#agy-json-import').addEventListener('click', () => {
      try {
        const parsed = JSON.parse(tplModal.querySelector('#agy-json-io').value);
        if (!Array.isArray(parsed.sections)) throw new Error('Missing sections array');
        pushHistory();
        state.layout = parsed;
        state.selected = null;
        tplModal.close();
        renderAll();
        toast('Imported layout JSON');
      } catch (err) {
        toast(`Invalid JSON: ${err.message}`);
      }
    });
    if (!tplModal.open) tplModal.showModal();
  }

  function openGlobalsModal() {
    const g = state.globals;
    const fontList = Array.isArray(boot.googleFonts) && boot.googleFonts.length
      ? boot.googleFonts
      : ['System UI', 'Plus Jakarta Sans', 'Inter', 'Roboto', 'Open Sans', 'Lato', 'Montserrat', 'Poppins', 'Playfair Display', 'Merriweather'];
    const fontOptions = (selected) =>
      fontList.map((f) => `<option value="${escapeHtml(f)}" ${selected === f ? 'selected' : ''}>${escapeHtml(f)}</option>`).join('');

    glbModal.innerHTML = `
      <div class="agy-modal-header">
        <h2 id="agy-glb-title">Theme Builder &amp; Global Design System</h2>
        <button class="agy-tool-btn" id="agy-glb-close">✕ Close</button>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
        <div class="agy-field"><label>Primary Color</label><input type="color" id="glb-primary" value="${escapeHtml(g.primaryColor || '#4f46e5')}" /></div>
        <div class="agy-field"><label>Accent Color</label><input type="color" id="glb-accent" value="${escapeHtml(g.accentColor || '#0ea5e9')}" /></div>
        <div class="agy-field"><label>Heading Font (Google Fonts)</label><select id="glb-heading-font">${fontOptions(g.headingFont || 'Plus Jakarta Sans')}</select></div>
        <div class="agy-field"><label>Body Font (Google Fonts)</label><select id="glb-body-font">${fontOptions(g.bodyFont || 'Plus Jakarta Sans')}</select></div>
        <div class="agy-field"><label>Heading Weight</label>
          <select id="glb-heading-weight">
            ${['400', '500', '600', '700', '800', '900'].map((w) => `<option value="${w}" ${String(g.headingWeight || '700') === w ? 'selected' : ''}>${w}</option>`).join('')}
          </select>
        </div>
        <div class="agy-field"><label>Body Font Size (px)</label><input type="number" id="glb-body-size" min="12" max="26" value="${Number(g.bodySize ?? 16)}" /></div>
        <div class="agy-field"><label>H1 Size (px)</label><input type="number" id="glb-h1-size" min="20" max="96" value="${Number(g.h1Size ?? 48)}" /></div>
        <div class="agy-field"><label>H2 Size (px)</label><input type="number" id="glb-h2-size" min="18" max="72" value="${Number(g.h2Size ?? 36)}" /></div>
        <div class="agy-field"><label>H3 Size (px)</label><input type="number" id="glb-h3-size" min="16" max="56" value="${Number(g.h3Size ?? 28)}" /></div>
        <div class="agy-field"><label>H4 Size (px)</label><input type="number" id="glb-h4-size" min="14" max="44" value="${Number(g.h4Size ?? 22)}" /></div>
        <div class="agy-field"><label>H5 Size (px)</label><input type="number" id="glb-h5-size" min="13" max="36" value="${Number(g.h5Size ?? 18)}" /></div>
        <div class="agy-field"><label>H6 Size (px)</label><input type="number" id="glb-h6-size" min="12" max="28" value="${Number(g.h6Size ?? 15)}" /></div>
        <div class="agy-field"><label>Border Radius (px)</label><input type="number" id="glb-radius" min="0" max="32" value="${Number(g.borderRadius ?? 12)}" /></div>
        <div class="agy-field"><label>Container Max Width (px)</label><input type="number" id="glb-container" min="760" max="1600" value="${Number(g.containerMax ?? 1140)}" /></div>
        <div class="agy-field"><label>Header Brand Name</label><input id="glb-brand" placeholder="Default: Site Title" value="${escapeHtml(g.brandName || '')}" /></div>
        <div class="agy-field"><label>Header CTA Button Label</label><input id="glb-cta" value="${escapeHtml(g.headerCtaLabel || '✦ Visual Builder')}" /></div>
        <div class="agy-field" style="grid-column:1 / -1;"><label>Footer Text</label><input id="glb-footer" value="${escapeHtml(g.footerText || 'Powered by WordPress 7.1.5 + AGY Builder')}" /></div>
        <div class="agy-field" style="grid-column:1 / -1;"><label>Color Scheme (System / Light / Dark)</label>
          <select id="glb-scheme">
            <option value="light dark" ${g.colorScheme === 'light dark' ? 'selected' : ''}>System (Follow OS)</option>
            <option value="light" ${g.colorScheme === 'light' ? 'selected' : ''}>Light</option>
            <option value="dark" ${g.colorScheme === 'dark' ? 'selected' : ''}>Dark</option>
          </select>
        </div>
        <div class="agy-field" style="grid-column:1 / -1;"><label>Global Custom CSS</label><textarea id="glb-css" style="font-family:monospace;font-size:0.8rem;" placeholder=".agy-hero-title { letter-spacing: -0.04em; }">${escapeHtml(g.customCss || '')}</textarea></div>
      </div>
      <div style="margin-top:16px;display:flex;justify-content:flex-end;gap:8px;">
        <button class="agy-tool-btn is-primary" id="agy-glb-save">Save Theme Styles</button>
      </div>
    `;
    glbModal.querySelector('#agy-glb-close').addEventListener('click', () => glbModal.close());
    glbModal.querySelector('#agy-glb-save').addEventListener('click', async () => {
      state.globals.primaryColor = glbModal.querySelector('#glb-primary').value;
      state.globals.accentColor = glbModal.querySelector('#glb-accent').value;
      state.globals.headingFont = glbModal.querySelector('#glb-heading-font').value;
      state.globals.bodyFont = glbModal.querySelector('#glb-body-font').value;
      state.globals.headingWeight = glbModal.querySelector('#glb-heading-weight').value;
      state.globals.bodySize = Number(glbModal.querySelector('#glb-body-size').value);
      state.globals.h1Size = Number(glbModal.querySelector('#glb-h1-size').value);
      state.globals.h2Size = Number(glbModal.querySelector('#glb-h2-size').value);
      state.globals.h3Size = Number(glbModal.querySelector('#glb-h3-size').value);
      state.globals.h4Size = Number(glbModal.querySelector('#glb-h4-size').value);
      state.globals.h5Size = Number(glbModal.querySelector('#glb-h5-size').value);
      state.globals.h6Size = Number(glbModal.querySelector('#glb-h6-size').value);
      state.globals.borderRadius = Number(glbModal.querySelector('#glb-radius').value);
      state.globals.containerMax = Number(glbModal.querySelector('#glb-container').value);
      state.globals.brandName = glbModal.querySelector('#glb-brand').value;
      state.globals.headerCtaLabel = glbModal.querySelector('#glb-cta').value;
      state.globals.footerText = glbModal.querySelector('#glb-footer').value;
      state.globals.colorScheme = glbModal.querySelector('#glb-scheme').value;
      state.globals.customCss = glbModal.querySelector('#glb-css').value;
      await saveGlobals();
      glbModal.close();
    });
    glbModal.showModal();
  }

  function openThemeBuilderModal(activeTab = 'header') {
    const partTabs = [
      { id: 'header', label: 'Headers' },
      { id: 'footer', label: 'Footers' },
      { id: 'section', label: 'Global Sections' },
    ];
    const items = state.themeParts.filter((p) => p.part_type === activeTab);
    const ruleLabel = (r) => {
      const loc = r?.location || 'entire_site';
      const map = {
        entire_site: 'Entire Site',
        front_page: 'Front Page',
        all_pages: 'All Pages',
        all_posts: 'All Posts',
        specific_ids: `IDs: ${(r?.include_ids || []).join(', ') || 'none'}`,
      };
      return map[loc] || loc;
    };

    tbModal.innerHTML = `
      <div class="agy-modal-header">
        <h2 id="agy-tb-title">Theme Builder &amp; Global Sections</h2>
        <button class="agy-tool-btn" id="agy-tb-close">✕ Close</button>
      </div>
      <div class="agy-tpl-filters" role="tablist">
        ${partTabs.map((t) => `<button type="button" class="agy-tool-btn ${t.id === activeTab ? 'is-active' : ''}" data-tb-tab="${t.id}">${t.label}</button>`).join('')}
      </div>
      <div class="agy-tb-create-box">
        <div class="agy-sidebar-caption">Create New ${activeTab === 'header' ? 'Header' : activeTab === 'footer' ? 'Footer' : 'Global Section'}</div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
          <div class="agy-field"><label>Template Title</label><input id="tb-new-title" placeholder="e.g. Main Site ${activeTab === 'header' ? 'Header' : activeTab === 'footer' ? 'Footer' : 'CTA Section'}" /></div>
          ${activeTab !== 'section' ? `
          <div class="agy-field"><label>Display Location</label>
            <select id="tb-new-loc">
              <option value="entire_site">Entire Site</option>
              <option value="front_page">Front Page Only</option>
              <option value="all_pages">All Pages</option>
              <option value="all_posts">All Blog Posts</option>
              <option value="specific_ids">Specific Post/Page IDs</option>
            </select>
          </div>
          <div class="agy-field"><label>Include IDs (comma-separated)</label><input id="tb-new-inc" placeholder="e.g. 2, 14" /></div>
          <div class="agy-field"><label>Exclude IDs (comma-separated)</label><input id="tb-new-exc" placeholder="e.g. 99" /></div>
          ` : ''}
          ${activeTab === 'header' ? `
          <div style="grid-column:1 / -1;display:flex;gap:16px;align-items:center;font-size:0.84rem;">
            <label style="display:inline-flex;gap:6px;align-items:center;"><input type="checkbox" id="tb-hdr-sticky" checked /> Sticky Header</label>
            <label style="display:inline-flex;gap:6px;align-items:center;"><input type="checkbox" id="tb-hdr-trans" /> Transparent Overlay</label>
          </div>
          ` : ''}
        </div>
        <div style="margin-top:12px;display:flex;justify-content:flex-end;">
          <button class="agy-tool-btn is-primary" id="tb-create-btn">+ Create &amp; Add Preset</button>
        </div>
      </div>
      <div class="agy-template-grid" style="margin-top:16px;">
        ${items.length ? items.map((p) => `
          <div class="agy-template-card">
            <span class="agy-tpl-badge">${activeTab === 'section' ? '🌐 Global Section' : escapeHtml(ruleLabel(p.display_rules))}</span>
            <h3>${escapeHtml(p.title)}</h3>
            <p>${p.part_type === 'header' ? `Sticky: ${p.header_options?.sticky ? 'Yes' : 'No'} • Transparent: ${p.header_options?.transparent ? 'Yes' : 'No'}` : p.part_type === 'footer' ? 'Replaces site footer on matching pages.' : 'Synced across every page where inserted.'}</p>
            <div style="display:flex;gap:6px;flex-wrap:wrap;">
              <a class="agy-tool-btn is-active" href="${escapeHtml(p.edit_url || '#')}">✦ Edit Visually</a>
              ${p.part_type === 'section' ? `<button class="agy-tool-btn is-primary" data-insert-global="${p.id}">+ Insert</button>` : ''}
              <button class="agy-tool-btn is-danger" data-del-part="${p.id}">Delete</button>
            </div>
          </div>
        `).join('') : `<p class="agy-empty-hint" style="grid-column:1 / -1;">No ${activeTab} templates yet. Create one above using the built-in starter preset.</p>`}
      </div>
    `;

    tbModal.querySelector('#agy-tb-close').addEventListener('click', () => tbModal.close());
    tbModal.querySelectorAll('[data-tb-tab]').forEach((btn) => {
      btn.addEventListener('click', () => openThemeBuilderModal(btn.dataset.tbTab));
    });

    tbModal.querySelector('#tb-create-btn').addEventListener('click', async () => {
      const title = tbModal.querySelector('#tb-new-title').value.trim() || `Custom ${activeTab}`;
      const payload = {
        title,
        part_type: activeTab,
        display_rules: {
          location: tbModal.querySelector('#tb-new-loc')?.value || 'entire_site',
          include_ids: tbModal.querySelector('#tb-new-inc')?.value || '',
          exclude_ids: tbModal.querySelector('#tb-new-exc')?.value || '',
        },
        header_options: activeTab === 'header' ? {
          sticky: Boolean(tbModal.querySelector('#tb-hdr-sticky')?.checked),
          transparent: Boolean(tbModal.querySelector('#tb-hdr-trans')?.checked),
        } : undefined,
      };
      try {
        const res = await fetch(`${boot.restUrl}/theme-parts`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': boot.nonce },
          body: JSON.stringify(payload),
        });
        const data = await res.json();
        if (!res.ok) throw new Error(data.error || `HTTP ${res.status}`);
        if (data.part) state.themeParts.unshift(data.part);
        toast(`Created "${title}"`);
        openThemeBuilderModal(activeTab);
      } catch (err) {
        toast(`Create failed: ${err.message}`);
      }
    });

    tbModal.querySelectorAll('[data-insert-global]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const part = state.themeParts.find((p) => Number(p.id) === Number(btn.dataset.insertGlobal));
        if (!part || !part.layout?.sections?.[0]) return;
        pushHistory();
        const cloned = structuredClone(part.layout.sections[0]);
        cloned.id = uid('sec');
        cloned.globalId = Number(part.id);
        cloned.globalTitle = part.title;
        state.layout.sections.push(cloned);
        state.selected = { kind: 'section', sectionId: cloned.id };
        tbModal.close();
        renderAll();
        toast(`Inserted Global Section "${part.title}"`);
      });
    });

    tbModal.querySelectorAll('[data-del-part]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const id = Number(btn.dataset.delPart);
        try {
          const res = await fetch(`${boot.restUrl}/theme-parts/${id}`, {
            method: 'DELETE',
            headers: { 'X-WP-Nonce': boot.nonce },
          });
          if (!res.ok) throw new Error(`HTTP ${res.status}`);
          state.themeParts = state.themeParts.filter((p) => Number(p.id) !== id);
          toast('Deleted theme part');
          openThemeBuilderModal(activeTab);
        } catch (err) {
          toast(`Delete failed: ${err.message}`);
        }
      });
    });

    if (!tbModal.open) tbModal.showModal();
  }

  // Keyboard shortcuts (Ctrl+Z / Ctrl+Y / Ctrl+S)
  window.addEventListener('keydown', (e) => {
    if (!(e.ctrlKey || e.metaKey)) return;
    if (e.key.toLowerCase() === 'z') {
      e.preventDefault();
      e.shiftKey ? redo() : undo();
    } else if (e.key.toLowerCase() === 'y') {
      e.preventDefault();
      redo();
    } else if (e.key.toLowerCase() === 's') {
      e.preventDefault();
      saveLayout();
    }
  });

  function renderAll() {
    applyGlobalsToDom();
    renderTopbar();
    renderTabs();
    renderSidebarBody();
    renderCanvas();
  }

  renderAll();
})();
