/**
 * JS Links – Réglages – v2.2.0
 */
jQuery(function ($) {
	const $page = $('.jl-admin');
	if (!$page.length) return;
	$page.addClass('jl-js');

	/* « Ne rien changer » / « Personnaliser » */
	const $choix  = $page.find('input[name="jslinks_options[enable_custom]"]');
	const $custom = $('#jl-custom-wrapper');
	function majChoix() {
		$custom.prop('hidden', $choix.filter(':checked').val() !== '1');
	}
	$choix.on('change', majChoix);
	majChoix();

	/* Onglets des zones : clic, flèches, Début et Fin au clavier */
	const $onglets = $page.find('[role="tab"]');
	function ouvrir($onglet, focus) {
		$onglets.attr({ 'aria-selected': 'false', tabindex: '-1' });
		$onglet.attr({ 'aria-selected': 'true', tabindex: '0' });
		$page.find('[role="tabpanel"]').prop('hidden', true);
		$('#' + $onglet.attr('aria-controls')).prop('hidden', false);
		if (focus) $onglet.trigger('focus');
	}
	$onglets.on('click', function () { ouvrir($(this)); });
	$onglets.on('keydown', function (e) {
		const i = $onglets.index(this), n = $onglets.length;
		const cible = { ArrowRight: (i + 1) % n, ArrowLeft: (i - 1 + n) % n, Home: 0, End: n - 1 }[e.key];
		if (cible === undefined) return;
		e.preventDefault();
		ouvrir($onglets.eq(cible), true);
	});
	if ($onglets.length) ouvrir($onglets.first());

	/* Aperçu : mêmes règles que le CSS envoyé au site (jl_custom_css) */
	const HEX     = /^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i;
	const COULEUR = /(?:^|[;{\s])color\s*:/i;
	function champ(zone, cle) {
		return $page.find('[name="jslinks_options[' + zone + '_' + cle + ']"]');
	}
	function declarations(zone, prefixe) {
		const d = [];
		const couleur = String(champ(zone, prefixe + 'color').val() || '').trim();
		if (HEX.test(couleur)) d.push('color:' + couleur + ' !important');
		if (champ(zone, prefixe + 'bold').is(':checked'))   d.push('font-weight:bold !important');
		if (champ(zone, prefixe + 'italic').is(':checked')) d.push('font-style:italic !important');
		d.push('text-decoration:' + (champ(zone, prefixe + 'underline').is(':checked') ? 'underline' : 'none') + ' !important');
		return d.join(';') + ';';
	}
	function cssLibre(zone, cle) {
		return String(champ(zone, cle).val() || '').replace(/[<>]/g, '').trim();
	}
	function apercu(zone) {
		if (!zone) return;
		const $zone  = $('#jl-zone-' + zone);
		const base   = cssLibre(zone, 'expert_base_css');
		const survol = cssLibre(zone, 'expert_hover_css');
		const normal = declarations(zone, '') + base + ';';
		$zone.find('.jl-apercu-lien[data-etat="normal"]').attr('style', normal);
		$zone.find('.jl-apercu-lien[data-etat="survol"]').attr('style', normal + declarations(zone, 'hover_') + survol + ';');
		$zone.find('.jl-note-approche').prop('hidden', !(base || survol));
		$zone.find('.jl-note-couleur').prop('hidden', !COULEUR.test(base + ';' + survol));
	}
	function zoneDe(el) {
		return $(el).closest('.jl-zone').data('zone');
	}
	function apercuPlusTard(el) {
		const zone = zoneDe(el);
		setTimeout(function () { apercu(zone); }, 0);
	}

	$page.find('.jslinks-color-field').wpColorPicker({
		defaultColor: false,
		change: function (e) { apercuPlusTard(e.target); },
		clear:  function (e) { apercuPlusTard(e.target); }
	});
	$page.on('input change', '.jl-zone input, .jl-zone textarea', function () { apercuPlusTard(this); });
	$page.find('.jl-zone').each(function () { apercu($(this).data('zone')); });

	/* Fond clair / fond sombre pour l'aperçu (ex. : liens blancs d'un menu sombre) */
	$page.on('click', '.jl-fond', function () {
		const sombre = $(this).attr('aria-pressed') !== 'true';
		$(this).attr('aria-pressed', sombre ? 'true' : 'false').closest('.jl-apercu').toggleClass('jl-sombre', sombre);
	});
});
