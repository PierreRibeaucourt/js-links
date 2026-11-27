/**
 * JS Links – v2.1.0
 */
(function () {
	"use strict";

	const ZONE_SELECTORS = {
		nav:     'nav, .main-navigation, .site-navigation, [role="navigation"], .menu, .navbar, .wp-block-navigation',
		footer:  'footer, .site-footer, .wp-block-template-part__footer, [role="contentinfo"]',
		sidebar: '.widget-area, .sidebar, [role="complementary"]',
		content: '.entry-content, .post-content, .wp-block-post-content, .content-area, main, article, .site-content',
		header:  'header, .site-header, .wp-block-template-part__header'
	};
	const AUTO_ITEMS = 'li.jslink-auto, .wp-block-navigation-item.jslink-auto, .menu-item.jslink-auto';
	const TARGETS    = ['_blank', '_self', '_parent', '_top'];

	const cfg         = window.JSLINKS_DATA || {};
	const fallbackSel = cfg.fallbackSel || '.entry-content a, .post-content a, main a, article a';

	/* ---------------- Base64, UTF-8 compris (/catégorie/été/) ---------------- */
	function decode(b64) {
		const bin = atob(b64);
		try {
			const bytes = new Uint8Array(bin.length);
			for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
			return new TextDecoder().decode(bytes);
		} catch (e) {
			return bin;
		}
	}

	function encode(str) {
		const bytes = new TextEncoder().encode(str);
		let bin = '';
		for (let i = 0; i < bytes.length; i++) bin += String.fromCharCode(bytes[i]);
		return btoa(bin);
	}

	/* ---------------- Exclusions ---------------- */
	// « /contact », « /contact/ » et « https://site.fr/contact » désignent la même page.
	function normPath(p) {
		p = (p || '').trim();
		if (!p) return '';
		if (/^https?:\/\//i.test(p)) {
			try { p = new URL(p).pathname; } catch (e) { return ''; }
		}
		try { p = decodeURIComponent(p); } catch (e) { /* chemin déjà décodé */ }
		p = '/' + p.replace(/^\/+|\/+$/g, '');
		return p === '/' ? '/' : p + '/';
	}

	const currentPath = normPath(window.location.pathname);

	function splitList(raw) {
		return (raw || '').split(',').map(normPath).filter(Boolean);
	}

	function extractExcludeFromClass(cls) {
		const m = (typeof cls === 'string' ? cls : '').match(/jsl-exclude\(\s*([^)]+)\s*\)/i);
		return m && m[1] ? splitList(m[1]) : [];
	}

	function getExcludeList(el) {
		const raw = el.getAttribute('data-jl-exclude');
		if (raw && raw.trim() !== '') return splitList(raw);

		const mRel = (el.getAttribute('rel') || '').match(/jsl-exclude\s*:\s*([^;]+)/i);
		if (mRel && mRel[1]) return splitList(mRel[1]);

		for (let p = el; p; p = p.parentElement) {
			const arr = extractExcludeFromClass(p.className);
			if (arr.length) return arr;
		}
		return [];
	}

	function isExcluded(el) {
		return getExcludeList(el).indexOf(currentPath) !== -1;
	}

	/* ---------------- Ouverture ---------------- */
	function host(h) { return (h || '').toLowerCase().replace(/^www\./, ''); }

	// Même onglet : ancre, requête, chemin relatif, même site, mailto:/tel:. Nouvel onglet : un autre site.
	function autoTarget(url) {
		if (/^(#|\?|\/(?!\/))/.test(url)) return '_self';
		try {
			const u = new URL(url, window.location.href);
			if (u.protocol !== 'http:' && u.protocol !== 'https:') return '_self';
			return host(u.hostname) === host(window.location.hostname) ? '_self' : '_blank';
		} catch (e) {
			return '_self';
		}
	}

	function jlOpen(url, target, evt) {
		const newTab = evt && (evt.ctrlKey || evt.metaKey || evt.shiftKey || evt.button === 1);
		if (newTab || target === '_blank') {
			// noopener : la page ouverte ne peut pas manipuler celle-ci (reverse tabnabbing).
			window.open(url, '_blank', autoTarget(url) === '_blank' ? 'noopener,noreferrer' : 'noopener');
		} else if (target === '_parent' || target === '_top') {
			window.open(url, target);
		} else {
			window.location.assign(url);
		}
	}

	// Destination du lien obfusqué visé par l'événement, ou null.
	function destination(e) {
		const el = e.target && e.target.closest ? e.target.closest('[data-jl-b64]') : null;
		if (!el || isExcluded(el)) return null;
		let url = '';
		try { url = decode(el.getAttribute('data-jl-b64') || ''); }
		catch (err) { console.error('JS Links: base64 decode error', err); return null; }
		return url ? { url: url, target: el.getAttribute('data-jl-target') || autoTarget(url) } : null;
	}

	// Écoute en phase de capture : certains thèmes arrêtent la propagation des clics dans leurs menus
	// (menu mobile d'OceanWP, par exemple), et un écouteur classique sur document ne les recevrait jamais.
	// L'ouverture attend la fin de l'événement : si un script l'annule (preventDefault), on n'ouvre rien,
	// exactement comme pour un vrai lien.
	function onClick(e) {
		if (e.button !== 0) return;
		const dest = destination(e);
		if (!dest) return;
		const mods = { ctrlKey: e.ctrlKey, metaKey: e.metaKey, shiftKey: e.shiftKey, button: 0 };
		setTimeout(() => { if (!e.defaultPrevented) jlOpen(dest.url, dest.target, mods); }, 0);
	}

	function onAuxClick(e) {
		if (e.button !== 1) return;
		const dest = destination(e);
		if (!dest) return;
		e.preventDefault();
		jlOpen(dest.url, dest.target, { button: 1 });
	}

	function onKeydown(e) {
		if (['Enter', ' ', 'Spacebar'].indexOf(e.key) === -1) return;
		const dest = destination(e);
		if (!dest) return;
		e.preventDefault(); // Espace : pas de défilement de la page
		jlOpen(dest.url, dest.target, e);
	}

	/* ---------------- Conversions côté navigateur ---------------- */
	// Un <li class="jslink-auto"> (menus) transmet la consigne à son lien.
	function fixItem(li) {
		if (li.__jlFixed) return;
		li.__jlFixed = true;

		const link = li.querySelector('a[href]');
		if (!link) return;

		link.classList.add('jslink-auto');
		if (li.hasAttribute('rel') && !link.hasAttribute('rel')) link.setAttribute('rel', li.getAttribute('rel'));
		if (li.hasAttribute('data-jl-exclude') && !link.hasAttribute('data-jl-exclude')) link.setAttribute('data-jl-exclude', li.getAttribute('data-jl-exclude'));

		const fromCls = extractExcludeFromClass(li.className);
		if (fromCls.length && !link.hasAttribute('data-jl-exclude')) link.setAttribute('data-jl-exclude', fromCls.join(', '));
	}

	// Filet de sécurité pour le HTML qui n'est pas passé par PHP (constructeurs de pages, contenu chargé en AJAX).
	function anchorToSpan(a) {
		if (a.closest('.jslink-span') || isExcluded(a)) return;

		const rawHref = a.getAttribute('href') || '';
		if (!rawHref || /^\s*(javascript|data|vbscript):/i.test(rawHref)) return;

		const span = document.createElement('span');
		for (const attr of Array.prototype.slice.call(a.attributes)) {
			if (['href', 'target', 'rel', 'download', 'hreflang', 'ping', 'referrerpolicy', 'type'].indexOf(attr.name) === -1) {
				span.setAttribute(attr.name, attr.value);
			}
		}
		span.classList.add('jslink-span');
		span.setAttribute('data-jl-b64', encode(rawHref));
		span.setAttribute('role', 'link');
		span.setAttribute('tabindex', '0');
		span.setAttribute('data-jl-target', TARGETS.indexOf(a.target) !== -1 ? a.target : autoTarget(rawHref));

		const excl = getExcludeList(a);
		if (excl.length) span.setAttribute('data-jl-exclude', excl.join(', '));

		while (a.firstChild) span.appendChild(a.firstChild);
		a.replaceWith(span);
	}

	// Page exclue : le lien redevient un vrai <a>.
	function spanToAnchor(span) {
		const url = decode(span.getAttribute('data-jl-b64') || '');
		if (!url) return;

		const a = document.createElement('a');
		for (const attr of Array.prototype.slice.call(span.attributes)) {
			if (['data-jl-b64', 'data-jl-target', 'role', 'tabindex'].indexOf(attr.name) === -1) {
				a.setAttribute(attr.name, attr.value);
			}
		}
		a.classList.remove('jslink-span');
		a.href = url;
		const tgt = span.getAttribute('data-jl-target') || autoTarget(url);
		if (tgt !== '_self') a.target = tgt;

		while (span.firstChild) a.appendChild(span.firstChild);
		span.replaceWith(a);
	}

	function classifyZone(el) {
		for (let cur = el.parentElement; cur; cur = cur.parentElement) {
			if (cur.matches(ZONE_SELECTORS.nav))     return { zone: 'nav',     el: cur };
			if (cur.matches(ZONE_SELECTORS.footer))  return { zone: 'footer',  el: cur };
			if (cur.matches(ZONE_SELECTORS.sidebar)) return { zone: 'sidebar', el: cur };
			if (cur.matches(ZONE_SELECTORS.content)) return { zone: 'content', el: cur };
			if (cur.matches(ZONE_SELECTORS.header))  return { zone: 'header',  el: cur };
		}
		return { zone: 'global', el: document };
	}

	function isVisible(el) { return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length); }

	function pickTextualLink(container, selectorOverride) {
		let candidates = null;
		if (selectorOverride) {
			try { candidates = container.querySelectorAll(selectorOverride); }
			catch (e) { candidates = null; }
		}
		if (!candidates || !candidates.length) candidates = container.querySelectorAll('a');
		if (!candidates.length) return null;

		for (const a of candidates) {
			if (!isVisible(a)) continue;
			const txt    = (a.textContent || '').trim();
			const hasImg = a.querySelector('img, svg, i[class*="icon"], span[class*="icon"]');
			if (txt.length > 0 && !hasImg) return a;
		}
		for (const a of candidates) { if (isVisible(a)) return a; }
		return candidates[0];
	}

	// Dans un menu, le span reprend la mise en page des vrais liens voisins.
	function inheritLayoutAndFont(span, ref) {
		const cs = getComputedStyle(ref);
		span.style.display       = cs.display === 'inline' ? 'inline-block' : cs.display;
		span.style.padding       = cs.padding;
		span.style.margin        = cs.margin;
		span.style.lineHeight    = cs.lineHeight;
		span.style.textTransform = cs.textTransform;
		span.style.letterSpacing = cs.letterSpacing;
		span.style.fontSize      = cs.fontSize;
		span.style.fontFamily    = cs.fontFamily;
		span.style.fontWeight    = cs.fontWeight;
		span.style.fontStyle     = cs.fontStyle;
	}

	function prepareSpan(span) {
		if (span.__jlReady) return;
		span.__jlReady = true;
		const info = classifyZone(span);
		span.dataset.jlZone = info.zone;
		if (info.zone === 'nav') {
			const ref = pickTextualLink(info.el, fallbackSel);
			if (ref) inheritLayoutAndFont(span, ref);
		}
	}

	// Chaque étape est isolée : une erreur sur un lien n'empêche pas de traiter les autres.
	function each(root, selector, fn) {
		const list = [];
		if (root.matches && root.matches(selector)) list.push(root);
		if (root.querySelectorAll) list.push.apply(list, root.querySelectorAll(selector));
		list.forEach(el => {
			try { fn(el); } catch (e) { console.error('JS Links:', e); }
		});
	}

	function process(root) {
		each(root, AUTO_ITEMS, fixItem);
		each(root, 'a.jslink-auto', anchorToSpan);
		each(root, '.jslink-span[data-jl-exclude]', span => { if (isExcluded(span)) spanToAnchor(span); });
		each(root, '.jslink-span', prepareSpan);
	}

	/* ---------------- Init ---------------- */
	document.addEventListener('click', onClick, true);
	document.addEventListener('auxclick', onAuxClick, true);
	document.addEventListener('keydown', onKeydown, true);

	function init() {
		try {
			process(document);
			if (window.MutationObserver) {
				new MutationObserver(muts => {
					muts.forEach(m => m.addedNodes.forEach(n => { if (n.nodeType === 1) process(n); }));
				}).observe(document.body, { childList: true, subtree: true });
			}
		} finally {
			// Anti-flash : on révèle les liens même si une étape a échoué.
			document.documentElement.classList.add('jl-jslinks-ready');
		}
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
	else init();
})();
