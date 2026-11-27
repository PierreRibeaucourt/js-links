<?php
/**
 * Plugin Name:       JS Links - SEO Link Obfuscation
 * Plugin URI:        https://www.ribeaucourt.fr/js-links/
 * Description:       Hide selected links from crawlers while keeping them clickable. Lightweight and SEO-safe.
 * Author:            Pierre Ribeaucourt
 * Author URI:        https://ribeaucourt.fr
 * Version:           2.2.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Text Domain:       js-links
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'JSLINKS_VERSION', '2.2.2' );

/*--------------------------------------------------------------
# Helpers
--------------------------------------------------------------*/
function jl_b64( $url ) { return base64_encode( $url ); }

/** Version + date du fichier : un navigateur ne garde jamais un ancien script ou style en cache après une mise à jour. */
function jl_asset_version( $file ) {
	$path = __DIR__ . '/' . $file;
	return JSLINKS_VERSION . '.' . ( file_exists( $path ) ? (int) filemtime( $path ) : 0 );
}

function jl_sanitize_href( $href ) {
	$href = trim( (string) $href );
	if ( $href === '' ) { return ''; }
	if ( preg_match( '#^\s*(javascript|data|vbscript):#i', $href ) ) { return ''; }
	if ( strpos( $href, '//' ) === 0 && ! jl_is_internal_url( $href ) ) { return ''; }
	$href = esc_url_raw( $href );
	return $href ? $href : '';
}

/** Hôte sans « www. », en minuscules. */
function jl_host( $host ) {
	return strtolower( preg_replace( '/^www\./i', '', (string) $host ) );
}

/**
 * Lien interne : ancre, requête, chemin relatif, même hôte que le site, ou schéma non web (mailto:, tel:).
 * Ces liens s'ouvrent dans le même onglet ; les autres dans un nouvel onglet.
 */
function jl_is_internal_url( $url ) {
	$url = (string) $url;
	if ( $url === '' || $url[0] === '#' || $url[0] === '?' ) { return true; }
	if ( $url[0] === '/' && ( ! isset( $url[1] ) || $url[1] !== '/' ) ) { return true; }

	$parts = wp_parse_url( strpos( $url, '//' ) === 0 ? 'https:' . $url : $url );
	if ( ! is_array( $parts ) ) { return false; }
	if ( ! empty( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) { return true; }
	if ( empty( $parts['host'] ) ) { return true; }

	return jl_host( $parts['host'] ) === jl_host( wp_parse_url( home_url(), PHP_URL_HOST ) );
}

function jl_target_auto( $url ) {
	return jl_is_internal_url( $url ) ? '_self' : '_blank';
}

/** Chemin comparable : décodé, avec un « / » final (« /contact » = « /contact/ »). Accepte aussi une URL complète. */
function jl_normalize_path( $path ) {
	$path = trim( (string) $path );
	if ( $path === '' ) { return ''; }
	if ( preg_match( '#^https?://#i', $path ) ) {
		$path = (string) wp_parse_url( $path, PHP_URL_PATH );
	}
	$path = '/' . trim( rawurldecode( $path ), '/' );
	return $path === '/' ? '/' : $path . '/';
}

function jl_current_path() {
	static $path = null;
	if ( null === $path ) {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- seul le chemin est gardé, puis normalisé.
		$path = jl_normalize_path( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
	}
	return $path;
}

/** La page courante figure-t-elle dans la liste d'exclusion (« /, /contact, /mentions-legales ») ? */
function jl_is_excluded( $list ) {
	if ( ! is_string( $list ) || trim( $list ) === '' ) { return false; }
	$current = jl_current_path();
	foreach ( explode( ',', $list ) as $item ) {
		if ( jl_normalize_path( $item ) === $current ) { return true; }
	}
	return false;
}

/** CSS sur mesure : seules les déclarations admises par WordPress sont gardées. Un champ vide reste vide. */
function jl_sanitize_css_snippet( $css ) {
	$css = trim( str_replace( array( '<', '>' ), '', (string) $css ) );
	return '' === $css ? '' : safecss_filter_attr( $css );
}

/**
 * Mise à jour 2.2.2 : avant, un CSS sur mesure laissé vide était enregistré « display:none »,
 * ce qui masquait les liens obfusqués de la zone en mode Personnaliser. On vide ces valeurs, une fois.
 */
function jl_upgrade() {
	if ( version_compare( (string) get_option( 'jslinks_version', '0' ), '2.2.2', '>=' ) ) {
		return;
	}
	$opt = get_option( 'jslinks_options' );
	if ( is_array( $opt ) ) {
		$nettoye = false;
		foreach ( $opt as $cle => $valeur ) {
			if ( preg_match( '/_expert_(?:base|hover)_css$/', $cle ) && is_string( $valeur ) && 'display:none' === trim( $valeur ) ) {
				$opt[ $cle ] = '';
				$nettoye     = true;
			}
		}
		if ( $nettoye ) {
			update_option( 'jslinks_options', $opt );
		}
	}
	update_option( 'jslinks_version', JSLINKS_VERSION );
}
add_action( 'init', 'jl_upgrade' );

function jl_extract_exclude_from_class( $class_str ) {
	if ( preg_match( '/jsl-exclude\(\s*([^)]+)\s*\)/i', (string) $class_str, $m ) ) {
		return trim( $m[1] );
	}
	return '';
}

/** « jsl-exclude:/, /contact » dans l'attribut rel (même syntaxe que le script front). */
function jl_extract_exclude_from_rel( $rel ) {
	if ( is_string( $rel ) && preg_match( '/jsl-exclude\s*:\s*([^;]+)/i', $rel, $m ) ) {
		return trim( $m[1] );
	}
	return '';
}

function jl_has_auto_class( $class_str ) {
	return is_string( $class_str ) && preg_match( '/(?:^|\s)jslink-auto(?:\s|$)/', $class_str );
}

/*--------------------------------------------------------------
# Shortcode
--------------------------------------------------------------*/
function jl_shortcode_span( $atts, $content = null ) {
	$atts = shortcode_atts(
		array(
			'url'     => '',
			'target'  => '',
			'exclude' => '',
		),
		$atts,
		'jslink'
	);

	$url = jl_sanitize_href( $atts['url'] );
	if ( empty( $url ) ) { return $content; }

	$allowed_targets = array( '_blank', '_self', '_parent', '_top' );
	$target          = in_array( $atts['target'], $allowed_targets, true ) ? $atts['target'] : jl_target_auto( $url );

	// Page exclue : un vrai lien, visible des moteurs (le JS ne le rétablirait que pour les visiteurs).
	if ( jl_is_excluded( $atts['exclude'] ) ) {
		return sprintf(
			'<a href="%1$s"%2$s>%3$s</a>',
			esc_url( $url ),
			'_blank' === $target ? ' target="_blank" rel="noopener noreferrer"' : '',
			do_shortcode( $content )
		);
	}

	$exclude_attr = '';
	if ( ! empty( $atts['exclude'] ) ) {
		$exclude_attr = ' data-jl-exclude="' . esc_attr( $atts['exclude'] ) . '"';
	}

	return sprintf(
		'<span data-jl-b64="%1$s" class="jslink-span" role="link" tabindex="0" data-jl-target="%2$s"%3$s%5$s>%4$s</span>',
		esc_attr( jl_b64( $url ) ),
		esc_attr( $target ),
		'_blank' === $target ? ' rel="noopener noreferrer"' : '',
		do_shortcode( $content ),
		$exclude_attr
	);
}
add_shortcode( 'jslink', 'jl_shortcode_span' );

/*--------------------------------------------------------------
# Conversion auto : <a class="jslink-auto"> devient <span data-jl-b64>
#
# Lecture par WP_HTML_Tag_Processor (WordPress 6.2+) : seules les balises
# concernées sont réécrites, le reste du HTML ressort octet pour octet.
--------------------------------------------------------------*/
function jl_replace_anchor_with_span( $html ) {

	if ( ! is_string( $html ) || $html === '' || false === stripos( $html, 'jslink-auto' ) ) {
		return $html;
	}
	// Reste-t-il un lien à convertir ? (un <a> marqué, ou le premier <a> d'un <li> marqué, comme dans les menus)
	if ( ! preg_match( '/<a\b[^>]*\bjslink-auto\b|<li\b[^>]*\bjslink-auto\b[^>]*>\s*<a\b/i', $html ) ) {
		return $html;
	}
	if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $html;
	}

	$allowed_targets = array( '_blank', '_self', '_parent', '_top' );
	$a_only_attrs    = array( 'href', 'target', 'rel', 'download', 'hreflang', 'ping', 'referrerpolicy', 'type' );

	$p      = new WP_HTML_Tag_Processor( $html );
	$li     = array(); // <li> ouverts : null, ou les réglages hérités d'un <li class="jslink-auto">
	$marked = 0;

	while ( $p->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
		$tag = $p->get_tag();

		if ( 'LI' === $tag ) {
			if ( $p->is_tag_closer() ) {
				array_pop( $li );
			} else {
				$li_class = $p->get_attribute( 'class' );
				$li[]     = jl_has_auto_class( $li_class ) ? array(
					'liste' => (string) ( $p->get_attribute( 'data-jl-exclude' ) ?: jl_extract_exclude_from_class( $li_class ) ),
				) : null;
			}
			continue;
		}
		if ( 'A' !== $tag || $p->is_tag_closer() ) {
			continue;
		}

		$from_li = $li ? end( $li ) : null;
		if ( ! jl_has_auto_class( $p->get_attribute( 'class' ) ) && ! $from_li ) {
			continue;
		}

		// Même ordre que le script front (getExcludeList) : data-jl-exclude, rel « jsl-exclude: »,
		// classe « jsl-exclude() » du lien, puis celle du <li> parent.
		$exclude = $p->get_attribute( 'data-jl-exclude' );
		$exclude = is_string( $exclude ) ? trim( $exclude ) : '';
		if ( '' === $exclude ) {
			$exclude = jl_extract_exclude_from_rel( $p->get_attribute( 'rel' ) );
		}
		if ( '' === $exclude ) {
			$exclude = jl_extract_exclude_from_class( $p->get_attribute( 'class' ) );
		}
		if ( '' === $exclude && $from_li ) {
			$exclude = $from_li['liste'];
		}
		if ( jl_is_excluded( $exclude ) ) {
			continue;
		}

		$href = jl_sanitize_href( $p->get_attribute( 'href' ) );
		if ( ! $href ) {
			continue;
		}

		$target = $p->get_attribute( 'target' );
		$target = in_array( $target, $allowed_targets, true ) ? $target : jl_target_auto( $href );

		foreach ( $a_only_attrs as $attr ) {
			$p->remove_attribute( $attr );
		}
		$p->add_class( 'jslink-auto' );
		$p->add_class( 'jslink-span' );
		$p->set_attribute( 'data-jl-b64', jl_b64( $href ) );
		$p->set_attribute( 'role', 'link' );
		$p->set_attribute( 'tabindex', '0' );
		$p->set_attribute( 'data-jl-target', $target );
		if ( '_blank' === $target ) {
			$p->set_attribute( 'rel', 'noopener noreferrer' );
		}
		if ( $exclude !== '' ) {
			$p->set_attribute( 'data-jl-exclude', $exclude );
		}
		// Repère pour renommer la balise juste après : les nouveaux attributs sont insérés juste derrière « <a ».
		$p->set_attribute( 'data-jl-swap', (string) $marked );
		++$marked;
	}

	if ( ! $marked ) {
		return $html;
	}

	// <a … data-jl-swap="N" …>contenu</a> devient <span …>contenu</span>. Un <a> ne peut pas en contenir un autre :
	// le premier </a> qui suit est donc le bon. Entre « <a » et le repère, il n'y a que les attributs ajoutés
	// ci-dessus, dont les valeurs sont échappées (jamais de < ni de >).
	$updated = $p->get_updated_html();
	$renamed = preg_replace( '#<a(\s[^<>]*?)?\sdata-jl-swap="\d+"(.*?)</a\s*>#is', '<span$1$2</span>', $updated );

	// En cas d'échec (HTML démesuré), les liens restent des <a> sans href : déjà obfusqués et cliquables.
	return null === $renamed ? $updated : $renamed;
}
add_filter( 'the_content',          'jl_replace_anchor_with_span', 999 );
add_filter( 'render_block',         'jl_replace_anchor_with_span', 999 );
add_filter( 'wp_nav_menu',          'jl_replace_anchor_with_span', 999 );
add_filter( 'widget_text_content',  'jl_replace_anchor_with_span', 999 );
add_filter( 'widget_block_content', 'jl_replace_anchor_with_span', 999 );

/*--------------------------------------------------------------
# Styles front (anti-flash + surcharges) et script
--------------------------------------------------------------*/
function jl_custom_css( $opt ) {
	$css   = '';
	$zones = array(
		'content' => array( 'content', 'global' ),
		'nav'     => array( 'nav', 'header' ),
		'sidebar' => array( 'sidebar' ),
		'footer'  => array( 'footer' ),
	);

	foreach ( $zones as $zslug => $attrs ) {
		$normal = array();
		$hover  = array();
		foreach ( $attrs as $attr_val ) {
			$sel      = '.jslink-span[data-jl-zone="' . esc_attr( $attr_val ) . '"]';
			$normal[] = $sel;
			$hover[]  = $sel . ':hover';
			$hover[]  = $sel . ':focus';
		}
		$sel_normal = implode( ',', $normal );
		$sel_hover  = implode( ',', $hover );

		foreach ( array( '' => $sel_normal, 'hover_' => $sel_hover ) as $prefix => $selector ) {
			$decls = array();
			$color = $opt[ $zslug . '_' . $prefix . 'color' ] ?? '';
			if ( is_string( $color ) && preg_match( '/^#[0-9a-fA-F]{3,8}$/', $color ) ) {
				$decls[] = 'color:' . $color . ' !important';
			}
			if ( ! empty( $opt[ $zslug . '_' . $prefix . 'bold' ] ) )   { $decls[] = 'font-weight:bold !important'; }
			if ( ! empty( $opt[ $zslug . '_' . $prefix . 'italic' ] ) ) { $decls[] = 'font-style:italic !important'; }
			if ( ! empty( $opt[ $zslug . '_' . $prefix . 'underline' ] ) ) { $decls[] = 'text-decoration:underline !important'; }
			// Rien de réglé : aucune règle, le lien garde le style du thème (comme « Ne rien changer »).
			if ( $decls ) {
				$css .= $selector . '{' . implode( ';', $decls ) . ';}';
			}
		}

		$eb = $opt[ $zslug . '_expert_base_css' ] ?? '';
		if ( is_string( $eb ) && $eb !== '' ) { $css .= $sel_normal . '{' . str_replace( array( '<', '>' ), '', $eb ) . '}'; }
		$eh = $opt[ $zslug . '_expert_hover_css' ] ?? '';
		if ( is_string( $eh ) && $eh !== '' ) { $css .= $sel_hover . '{' . str_replace( array( '<', '>' ), '', $eh ) . '}'; }
	}
	return $css;
}

function jl_enqueue_assets() {
	$opt = get_option( 'jslinks_options', array() );
	$opt = is_array( $opt ) ? $opt : array();

	// Anti-flash : les liens obfusqués restent masqués le temps que le script les prépare.
	// Filet de sécurité : ils réapparaissent seuls après 1,5 s si le script est retardé ou bloqué.
	$css = '.jslink-span{cursor:pointer;visibility:hidden;animation:jl-reveal 0s 1.5s forwards}'
		. '.jl-jslinks-ready .jslink-span{visibility:visible;animation:none}'
		. '@keyframes jl-reveal{to{visibility:visible}}';
	if ( ! empty( $opt['enable_custom'] ) ) {
		$css .= jl_custom_css( $opt );
	}

	wp_register_style( 'jslinks-inline', false, array(), JSLINKS_VERSION );
	wp_enqueue_style( 'jslinks-inline' );
	wp_add_inline_style( 'jslinks-inline', $css );

	wp_enqueue_script(
		'jslinks-span',
		plugins_url( 'jslinks-span.js', __FILE__ ),
		array(),
		jl_asset_version( 'jslinks-span.js' ),
		array( 'in_footer' => true, 'strategy' => 'defer' )
	);

	$selector = ! empty( $opt['inherit_selector'] ) ? $opt['inherit_selector'] : '.entry-content a, .post-content a, main a, article a';
	$selector = preg_replace( '/[^a-zA-Z0-9\-\_\#\.\,\s\>\+\~\:\[\]\=\*]/', '', $selector );

	wp_localize_script(
		'jslinks-span',
		'JSLINKS_DATA',
		array(
			'fallbackSel' => $selector,
			'haveCustom'  => ! empty( $opt['enable_custom'] ) ? 1 : 0,
		)
	);
}
add_action( 'wp_enqueue_scripts', 'jl_enqueue_assets' );

/** Sans JavaScript, les liens obfusqués restent visibles (en texte). */
function jl_noscript_css() {
	echo '<noscript><style>.jslink-span{visibility:visible!important;animation:none!important}</style></noscript>' . "\n";
}
add_action( 'wp_head', 'jl_noscript_css', 99 );

/*--------------------------------------------------------------
# Menus : champs custom
--------------------------------------------------------------*/
add_action( 'wp_nav_menu_item_custom_fields', 'jl_menu_item_fields', 10, 4 );
function jl_menu_item_fields( $item_id, $item, $depth, $args ) {
	static $nonce_printed = false;
	$obf     = get_post_meta( $item_id, '_jl_obfuscate', true );
	$exclude = get_post_meta( $item_id, '_jl_exclude', true );
	?>
<p class="field-jslinks description description-wide">
  <label>
    <input type="checkbox" name="menu-item-jslinks-obfuscate[<?php echo esc_attr( $item_id ); ?>]" value="1" <?php checked( $obf ); ?> />
    <?php esc_html_e( 'Obfusquer ce lien (JS Links)', 'js-links' ); ?>
  </label>
</p>
<p class="field-jslinks-exclude description description-wide" style="margin-top:4px;">
  <label>
    <?php esc_html_e( 'Ne PAS obfusquer sur ces pages (optionnel)', 'js-links' ); ?><br/>
    <input type="text" class="widefat code" name="menu-item-jslinks-exclude[<?php echo esc_attr( $item_id ); ?>]" value="<?php echo esc_attr( $exclude ); ?>" placeholder="/, /contact, /mentions-legales" />
  </label>
</p>
	<?php
	if ( ! $nonce_printed ) {
		wp_nonce_field( 'jslinks_menu_meta', 'jslinks_menu_meta_nonce' );
		$nonce_printed = true;
	}
}

add_action( 'wp_update_nav_menu_item', 'jl_menu_item_save', 10, 3 );
function jl_menu_item_save( $menu_id, $menu_item_db_id, $args ) {

	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}

	if (
		! isset( $_POST['jslinks_menu_meta_nonce'] ) ||
		! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['jslinks_menu_meta_nonce'] ) ), 'jslinks_menu_meta' )
	) {
		return;
	}

	$obf = 0;
	if ( isset( $_POST['menu-item-jslinks-obfuscate'][ $menu_item_db_id ] ) ) {
		$obf = (int) $_POST['menu-item-jslinks-obfuscate'][ $menu_item_db_id ] ? 1 : 0;
	}

	$exclude = '';
	if ( isset( $_POST['menu-item-jslinks-exclude'][ $menu_item_db_id ] ) ) {
		$exclude = sanitize_text_field( wp_unslash( $_POST['menu-item-jslinks-exclude'][ $menu_item_db_id ] ) );
	}

	if ( $obf ) {
		update_post_meta( $menu_item_db_id, '_jl_obfuscate', 1 );
		update_post_meta( $menu_item_db_id, '_jl_exclude', $exclude );
	} else {
		delete_post_meta( $menu_item_db_id, '_jl_obfuscate' );
		delete_post_meta( $menu_item_db_id, '_jl_exclude' );
	}
}

add_filter( 'nav_menu_css_class', 'jl_menu_item_classes', 10, 2 );
function jl_menu_item_classes( $classes, $item ) {
	if ( get_post_meta( $item->ID, '_jl_obfuscate', true ) ) {
		$classes[] = 'jslink-auto';
	}
	return $classes;
}

add_filter( 'nav_menu_link_attributes', 'jl_menu_item_link_atts', 10, 2 );
function jl_menu_item_link_atts( $atts, $item ) {
	if ( get_post_meta( $item->ID, '_jl_obfuscate', true ) ) {
		$ex = get_post_meta( $item->ID, '_jl_exclude', true );
		if ( $ex ) { $atts['data-jl-exclude'] = $ex; }
	}
	return $atts;
}

/*--------------------------------------------------------------
# Settings API & Admin UI
--------------------------------------------------------------*/
function jl_register_settings() {
	register_setting(
		'jslinks_group',
		'jslinks_options',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'jl_sanitize_options',
			'default'           => array(),
		)
	);
}
add_action( 'admin_init', 'jl_register_settings' );

function jl_sanitize_options( $input ) {
	$input = is_array( $input ) ? $input : array();
	$c     = array();

	$c['inherit_selector'] = isset( $input['inherit_selector'] ) ? sanitize_text_field( $input['inherit_selector'] ) : '';
	$c['enable_custom']    = ! empty( $input['enable_custom'] ) ? 1 : 0;

	$hex   = '/^#(?:[0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/';
	$zones = array( 'content', 'nav', 'sidebar', 'footer' );

	foreach ( $zones as $z ) {

		if ( ! empty( $input[ $z . '_color' ] ) && preg_match( $hex, $input[ $z . '_color' ] ) ) {
			$c[ $z . '_color' ] = $input[ $z . '_color' ];
		}
		if ( ! empty( $input[ $z . '_hover_color' ] ) && preg_match( $hex, $input[ $z . '_hover_color' ] ) ) {
			$c[ $z . '_hover_color' ] = $input[ $z . '_hover_color' ];
		}

		foreach ( array( 'bold', 'italic', 'underline', 'hover_bold', 'hover_italic', 'hover_underline' ) as $flag ) {
			$key       = $z . '_' . $flag;
			$c[ $key ] = ! empty( $input[ $key ] ) ? 1 : 0;
		}

		$eb       = $z . '_expert_base_css';
		$eh       = $z . '_expert_hover_css';
		$c[ $eb ] = isset( $input[ $eb ] ) ? jl_sanitize_css_snippet( $input[ $eb ] ) : '';
		$c[ $eh ] = isset( $input[ $eh ] ) ? jl_sanitize_css_snippet( $input[ $eh ] ) : '';
	}

	return $c;
}

function jl_add_options_page() {
	add_options_page(
		'JS Links',
		'JS Links',
		'manage_options',
		'jslinks-options',
		'jl_options_page_html'
	);
}
add_action( 'admin_menu', 'jl_add_options_page' );

/** Lien « Réglages » dans la liste des extensions. */
function jl_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=jslinks-options' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Réglages', 'js-links' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'jl_action_links' );

/** Balises autorisées dans les textes d'aide de la page de réglages. */
function jl_kses_aide() {
	return array(
		'strong' => array(),
		'code'   => array(),
		'a'      => array( 'href' => true ),
	);
}

function jl_options_page_html() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$opt      = get_option( 'jslinks_options', array() );
	$opt      = is_array( $opt ) ? $opt : array();
	$on       = ! empty( $opt['enable_custom'] );
	$selector = (string) ( $opt['inherit_selector'] ?? '' );
	?>
	<div class="wrap jl-admin">
		<div class="jl-entete">
			<span class="jl-logo dashicons dashicons-admin-links" aria-hidden="true"></span>
			<h1><?php esc_html_e( 'JS Links', 'js-links' ); ?></h1>
			<span class="jl-version"><?php echo esc_html( 'v' . JSLINKS_VERSION ); ?></span>
		</div>
		<p class="jl-intro"><?php esc_html_e( 'Masquez certains liens aux moteurs de recherche. Vos visiteurs, eux, peuvent toujours cliquer dessus.', 'js-links' ); ?></p>
		<hr class="wp-header-end">

		<section class="jl-carte" aria-labelledby="jl-titre-comment">
			<h2 id="jl-titre-comment"><?php esc_html_e( 'Comment obfusquer un lien ?', 'js-links' ); ?></h2>
			<ul class="jl-etapes">
				<li>
					<span class="jl-pastille dashicons dashicons-edit" aria-hidden="true"></span>
					<strong class="jl-etape-titre"><?php esc_html_e( 'Dans un article ou une page', 'js-links' ); ?></strong>
					<p><?php echo wp_kses( __( 'Sélectionnez le texte du lien. Dans la barre d’outils du bloc, ouvrez le menu <strong>Plus</strong> (la flèche vers le bas), puis choisissez <strong>Transformer en JS Link</strong>.', 'js-links' ), jl_kses_aide() ); ?></p>
				</li>
				<li>
					<span class="jl-pastille dashicons dashicons-menu" aria-hidden="true"></span>
					<strong class="jl-etape-titre"><?php esc_html_e( 'Dans un menu', 'js-links' ); ?></strong>
					<?php if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) : ?>
						<p><?php
						/* translators: %s: adresse de l'éditeur du site */
						echo wp_kses( sprintf( __( 'Dans l’<a href="%s">éditeur du site</a>, sélectionnez le lien du menu. Dans <strong>Avancé › Classe(s) CSS additionnelle(s)</strong>, ajoutez <code>jslink-auto</code>.', 'js-links' ), esc_url( admin_url( 'site-editor.php' ) ) ), jl_kses_aide() );
						?></p>
					<?php else : ?>
						<p><?php
						/* translators: %s: adresse de la page Apparence > Menus */
						echo wp_kses( sprintf( __( 'Dans <a href="%s">Apparence › Menus</a>, dépliez le lien, puis cochez <strong>Obfusquer ce lien</strong>.', 'js-links' ), esc_url( admin_url( 'nav-menus.php' ) ) ), jl_kses_aide() );
						?></p>
					<?php endif; ?>
				</li>
				<li>
					<span class="jl-pastille dashicons dashicons-shortcode" aria-hidden="true"></span>
					<strong class="jl-etape-titre"><?php esc_html_e( 'Ailleurs', 'js-links' ); ?></strong>
					<p><?php echo wp_kses( __( 'Dans un widget ou un constructeur de page, utilisez le shortcode <code>[jslink url="https://…"]texte du lien[/jslink]</code>.', 'js-links' ), jl_kses_aide() ); ?></p>
				</li>
			</ul>
		</section>

		<form method="post" action="options.php">
			<?php settings_fields( 'jslinks_group' ); ?>

			<section class="jl-carte" aria-labelledby="jl-titre-apparence">
				<h2 id="jl-titre-apparence"><?php esc_html_e( 'Apparence des liens obfusqués', 'js-links' ); ?></h2>
				<p class="jl-sous-titre"><?php esc_html_e( 'Un lien obfusqué n’est plus un vrai lien : selon votre thème, il peut perdre la couleur ou le soulignement de vos autres liens.', 'js-links' ); ?></p>

				<fieldset class="jl-choix">
					<legend class="screen-reader-text"><?php esc_html_e( 'Apparence des liens obfusqués', 'js-links' ); ?></legend>
					<label class="jl-option">
						<input type="radio" name="jslinks_options[enable_custom]" value="0" <?php checked( ! $on ); ?> />
						<span>
							<strong><?php esc_html_e( 'Ne rien changer', 'js-links' ); ?></strong>
							<?php esc_html_e( 'Les liens obfusqués ressemblent au texte qui les entoure.', 'js-links' ); ?>
						</span>
					</label>
					<label class="jl-option">
						<input type="radio" name="jslinks_options[enable_custom]" value="1" <?php checked( $on ); ?> />
						<span>
							<strong><?php esc_html_e( 'Personnaliser', 'js-links' ); ?></strong>
							<?php esc_html_e( 'Choisissez leur couleur et leur style, zone par zone. Ce que vous laissez vide garde le style de votre thème.', 'js-links' ); ?>
						</span>
					</label>
				</fieldset>

				<div id="jl-custom-wrapper"<?php echo $on ? '' : ' hidden'; ?>>
					<?php jl_render_zones( $opt ); ?>
				</div>
			</section>

			<details class="jl-carte jl-avance"<?php echo '' !== $selector ? ' open' : ''; ?>>
				<summary><?php esc_html_e( 'Réglages avancés', 'js-links' ); ?></summary>
				<div class="jl-champ">
					<label for="jl-inherit-selector"><?php esc_html_e( 'Lien modèle dans les menus', 'js-links' ); ?></label>
					<input type="text" id="jl-inherit-selector" name="jslinks_options[inherit_selector]" class="regular-text code"
						value="<?php echo esc_attr( $selector ); ?>"
						placeholder="<?php esc_attr_e( 'ex. : .menu-item > a', 'js-links' ); ?>" />
					<p class="description"><?php esc_html_e( 'Dans un menu, un lien obfusqué copie la police, la taille et les marges d’un lien voisin pour rester aligné. Par défaut, il copie le premier lien visible du menu. Pour en choisir un autre, indiquez un sélecteur CSS. Dans le doute, laissez vide.', 'js-links' ); ?></p>
				</div>
			</details>

			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

/** Zones du site : nom, description. Les clés sont celles des réglages (content_color, nav_hover_bold…). */
function jl_zones() {
	return array(
		'content' => array(
			'label' => __( 'Contenu', 'js-links' ),
			'aide'  => __( 'Les liens dans le texte de vos articles et de vos pages.', 'js-links' ),
		),
		'nav'     => array(
			'label' => __( 'Menu et en-tête', 'js-links' ),
			'aide'  => __( 'Les liens du menu principal et de l’en-tête du site.', 'js-links' ),
		),
		'sidebar' => array(
			'label' => __( 'Barre latérale', 'js-links' ),
			'aide'  => __( 'Les liens dans les widgets de la barre latérale.', 'js-links' ),
		),
		'footer'  => array(
			'label' => __( 'Pied de page', 'js-links' ),
			'aide'  => __( 'Les liens en bas de chaque page.', 'js-links' ),
		),
	);
}

function jl_render_zones( $opt ) {
	$zones  = jl_zones();
	$etats  = array(
		''       => __( 'Normal', 'js-links' ),
		'hover_' => __( 'Au survol', 'js-links' ),
	);
	$styles = array(
		'bold'      => __( 'Gras', 'js-links' ),
		'italic'    => __( 'Italique', 'js-links' ),
		'underline' => __( 'Souligné', 'js-links' ),
	);
	?>
	<div class="jl-onglets" role="tablist" aria-label="<?php esc_attr_e( 'Zones du site', 'js-links' ); ?>">
		<?php foreach ( $zones as $slug => $z ) : ?>
			<button type="button" role="tab" id="jl-onglet-<?php echo esc_attr( $slug ); ?>" aria-controls="jl-zone-<?php echo esc_attr( $slug ); ?>" aria-selected="false" tabindex="-1"><?php echo esc_html( $z['label'] ); ?></button>
		<?php endforeach; ?>
	</div>

	<?php
	foreach ( $zones as $slug => $z ) :
		$css_normal = (string) ( $opt[ $slug . '_expert_base_css' ] ?? '' );
		$css_survol = (string) ( $opt[ $slug . '_expert_hover_css' ] ?? '' );
		?>
		<div class="jl-zone" id="jl-zone-<?php echo esc_attr( $slug ); ?>" role="tabpanel" aria-labelledby="jl-onglet-<?php echo esc_attr( $slug ); ?>" data-zone="<?php echo esc_attr( $slug ); ?>">
			<h3 class="jl-zone-titre"><?php echo esc_html( $z['label'] ); ?></h3>
			<p class="jl-zone-aide"><?php echo esc_html( $z['aide'] ); ?></p>

			<div class="jl-etats">
				<?php
				foreach ( $etats as $prefix => $etat ) :
					$cle = $slug . '_' . $prefix;
					?>
					<fieldset class="jl-etat">
						<legend><?php echo esc_html( $etat ); ?></legend>
						<div class="jl-ligne">
							<span class="jl-libelle"><?php esc_html_e( 'Couleur', 'js-links' ); ?></span>
							<input type="text" class="jslinks-color-field"
								name="jslinks_options[<?php echo esc_attr( $cle ); ?>color]"
								value="<?php echo esc_attr( $opt[ $cle . 'color' ] ?? '' ); ?>"
								aria-label="<?php echo esc_attr( $z['label'] . ' – ' . $etat . ' – ' . __( 'Couleur', 'js-links' ) ); ?>" />
						</div>
						<div class="jl-ligne">
							<span class="jl-libelle"><?php esc_html_e( 'Style', 'js-links' ); ?></span>
							<span class="jl-styles">
								<?php foreach ( $styles as $style => $nom ) : ?>
									<label class="jl-puce jl-puce-<?php echo esc_attr( $style ); ?>">
										<input type="checkbox" name="jslinks_options[<?php echo esc_attr( $cle . $style ); ?>]" value="1" <?php checked( ! empty( $opt[ $cle . $style ] ) ); ?> />
										<span><?php echo esc_html( $nom ); ?></span>
									</label>
								<?php endforeach; ?>
							</span>
						</div>
					</fieldset>
				<?php endforeach; ?>
			</div>

			<div class="jl-apercu">
				<div class="jl-apercu-tete">
					<span><?php esc_html_e( 'Aperçu', 'js-links' ); ?></span>
					<button type="button" class="button-link jl-fond" aria-pressed="false"><?php esc_html_e( 'Fond sombre', 'js-links' ); ?></button>
				</div>
				<div class="jl-apercu-lignes" aria-hidden="true">
					<?php foreach ( array( 'normal' => $etats[''], 'survol' => $etats['hover_'] ) as $etat => $nom ) : ?>
						<span class="jl-apercu-etat"><?php echo esc_html( $nom ); ?></span>
						<span><?php
						/* translators: %s: exemple de lien obfusqué */
						printf( esc_html__( 'Lisez nos %s avant de commander.', 'js-links' ), '<span class="jl-apercu-lien" data-etat="' . esc_attr( $etat ) . '">' . esc_html__( 'mentions légales', 'js-links' ) . '</span>' );
						?></span>
					<?php endforeach; ?>
				</div>
				<p class="jl-apercu-note jl-note-approche" hidden><?php esc_html_e( 'Aperçu approché : votre CSS sur mesure est appliqué, mais pas les polices ni les variables CSS de votre thème.', 'js-links' ); ?></p>
				<p class="jl-apercu-note jl-note-couleur" hidden><?php esc_html_e( 'Votre CSS sur mesure fixe déjà une couleur : elle l’emporte sur celle choisie ci-dessus.', 'js-links' ); ?></p>
			</div>

			<details class="jl-expert"<?php echo ( '' !== $css_normal || '' !== $css_survol ) ? ' open' : ''; ?>>
				<summary><?php esc_html_e( 'CSS sur mesure (avancé)', 'js-links' ); ?></summary>
				<p class="description"><?php echo wp_kses( __( 'Des déclarations CSS ajoutées après les réglages ci-dessus, par exemple <code>border-bottom: 1px dotted currentColor;</code>', 'js-links' ), jl_kses_aide() ); ?></p>
				<div class="jl-expert-grille">
					<p>
						<label for="jl-css-<?php echo esc_attr( $slug ); ?>-normal"><?php echo esc_html( $etats[''] ); ?></label>
						<textarea id="jl-css-<?php echo esc_attr( $slug ); ?>-normal" class="code" rows="3" name="jslinks_options[<?php echo esc_attr( $slug ); ?>_expert_base_css]"><?php echo esc_textarea( $css_normal ); ?></textarea>
					</p>
					<p>
						<label for="jl-css-<?php echo esc_attr( $slug ); ?>-survol"><?php echo esc_html( $etats['hover_'] ); ?></label>
						<textarea id="jl-css-<?php echo esc_attr( $slug ); ?>-survol" class="code" rows="3" name="jslinks_options[<?php echo esc_attr( $slug ); ?>_expert_hover_css]" placeholder="opacity: .8;"><?php echo esc_textarea( $css_survol ); ?></textarea>
					</p>
				</div>
			</details>
		</div>
	<?php endforeach; ?>
	<?php
}

/*--------------------------------------------------------------
# Admin assets
--------------------------------------------------------------*/
function jl_admin_enqueue( $hook ) {
	if ( 'settings_page_jslinks-options' !== $hook ) { return; }
	wp_enqueue_style( 'jslinks-admin', plugins_url( 'jslinks-admin.css', __FILE__ ), array( 'wp-color-picker' ), jl_asset_version( 'jslinks-admin.css' ) );
	wp_enqueue_script(
		'jslinks-admin',
		plugins_url( 'jslinks-admin.js', __FILE__ ),
		array( 'wp-color-picker', 'jquery' ),
		jl_asset_version( 'jslinks-admin.js' ),
		true
	);
}
add_action( 'admin_enqueue_scripts', 'jl_admin_enqueue' );

/*--------------------------------------------------------------
# Gutenberg editor script
--------------------------------------------------------------*/
function jl_editor_assets() {
	wp_enqueue_script(
		'jslinks-editor',
		plugins_url( 'jslinks-editor.js', __FILE__ ),
		array( 'wp-rich-text', 'wp-element', 'wp-i18n', 'wp-block-editor', 'wp-data' ),
		JSLINKS_VERSION,
		true
	);
	wp_set_script_translations( 'jslinks-editor', 'js-links' );
}
add_action( 'enqueue_block_editor_assets', 'jl_editor_assets' );
