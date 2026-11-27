/**
 * JS Links – Gutenberg toolbar – v2.1.0
 */
(function ( wp ) {

	const {
		registerFormatType,
		applyFormat,
		removeFormat,
		getActiveFormat,
	} = wp.richText;

	const { RichTextToolbarButton } = wp.blockEditor || wp.editor;
	const { createElement }         = wp.element;
	const { __ }                    = wp.i18n;

	const FORMAT = 'jslinks/jslink-span';

	function isInternal( url ) {
		if ( ! url ) return false;
		if ( /^(#|\?|\/(?!\/))/.test( url ) ) return true;
		try {
			const u = new URL( url, window.location.origin );
			if ( u.protocol !== 'http:' && u.protocol !== 'https:' ) return true; // mailto:, tel:
			return u.origin === window.location.origin;
		} catch ( e ) {
			return false;
		}
	}

	/* ---- Sommes-nous sur un post/page ? (l'exclusion de pages ne sert que dans les zones communes) ---- */
	function isEditingPostOrPage() {
		try {
			const editor = wp.data.select( 'core/editor' );
			if ( editor && editor.getCurrentPostType ) {
				const t = editor.getCurrentPostType();
				return t === 'post' || t === 'page';
			}
		} catch ( e ) {}
		return false;
	}

	registerFormatType( FORMAT, {
		title: 'JS Link',
		tagName: 'a',
		className: 'jslink-auto',
		attributes: {
			href: 'href',
			target: 'target',
			'data-jl-exclude': 'data-jl-exclude',
		},

		edit( { isActive, value, onChange } ) {

			function onClick() {

				let currentHref    = '';
				let currentExclude = '';

				const activeOur = getActiveFormat( value, FORMAT );
				if ( activeOur && activeOur.attributes ) {
					currentHref    = activeOur.attributes.href || '';
					currentExclude = activeOur.attributes[ 'data-jl-exclude' ] || '';
				}

				// Un lien classique sélectionné : on reprend son adresse.
				if ( ! currentHref ) {
					const activeCore = getActiveFormat( value, 'core/link' );
					if ( activeCore && activeCore.attributes ) {
						currentHref = activeCore.attributes.url || activeCore.attributes.href || '';
					}
				}

				/* URL : vide = retirer le JS Link */
				const message = isActive
					? __( 'URL de destination (videz le champ pour retirer le JS Link)', 'js-links' )
					: __( 'URL de destination', 'js-links' );
				const url = window.prompt( message, currentHref );
				if ( url === null ) return;
				const finalUrl = url.trim();
				if ( ! finalUrl ) {
					if ( isActive ) onChange( removeFormat( value, FORMAT ) );
					return;
				}

				/* Exclusion : seulement hors post/page (menus, en-tête, pied de page…) */
				let exclInput = currentExclude;
				if ( ! isEditingPostOrPage() ) {
					const tmp = window.prompt(
						__( 'Ne PAS obfusquer sur ces pages (optionnel). Exemple : /, /contact, /mentions-legales', 'js-links' ),
						currentExclude
					);
					exclInput = tmp === null ? currentExclude : tmp;
				}

				/* Adresse sûre : un domaine nu reçoit https:// */
				const safeUrl = /^(https?:|mailto:|tel:|[#/?])/i.test( finalUrl ) ? finalUrl : 'https://' + finalUrl;

				/* On remplace l'éventuel lien classique ou JS Link existant */
				let newValue = removeFormat( value, 'core/link' );
				newValue     = removeFormat( newValue, FORMAT );

				const attrs = { href: safeUrl, target: isInternal( safeUrl ) ? '_self' : '_blank' };
				if ( exclInput && exclInput.trim() !== '' ) {
					attrs[ 'data-jl-exclude' ] = exclInput.trim();
				}

				onChange( applyFormat( newValue, { type: FORMAT, attributes: attrs } ) );
			}

			return createElement(
				RichTextToolbarButton,
				{
					icon: 'admin-links',
					title: isActive ? __( 'Modifier le JS Link', 'js-links' ) : __( 'Transformer en JS Link', 'js-links' ),
					isActive,
					onClick,
				}
			);
		},
	} );

})( window.wp );
