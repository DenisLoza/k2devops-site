<?php
/**
 * K2DevOps — функции темы.
 *
 * Проводка: стили/скрипты, CPT «Материалы», таксономия этапов, поля ACF, хелперы.
 * Никакой вёрстки здесь нет — только шаблоны.
 *
 * Правила: каждая правка проверяется `php -l`; версии файлов — filemtime().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* -------------------------------------------------------------------------
 * 1. Стили и скрипты: ОДИН css (k2-site.css) и ОДИН js (k2.js) + шрифты.
 * ---------------------------------------------------------------------- */
add_action( 'wp_enqueue_scripts', function () {
	$dir = get_stylesheet_directory();
	$uri = get_stylesheet_directory_uri();

	/* fonts.css в <head> печатается инлайном (блок 1.2 ниже): отдельный <link> давал
	 * лишний последовательный шаг HTML → fonts.css → woff2 (+185 мс в PageSpeed). */
	$css = $dir . '/assets/k2-site.css';
	if ( file_exists( $css ) ) {
		wp_enqueue_style( 'k2-site', $uri . '/assets/k2-site.css', array(), (string) filemtime( $css ) );
	}

	$js = $dir . '/assets/k2.js';
	if ( file_exists( $js ) ) {
		wp_enqueue_script( 'k2-site', $uri . '/assets/k2.js', array(), (string) filemtime( $js ), true );
	}

	// базовый адрес для JS-ссылок на теги (страница тегов: /tag/<slug>/)
	wp_localize_script( 'k2-site', 'K2_TAG_BASE', home_url( '/tag/' ) );

	// записи Бортового журнала по этапам — для блока «Из бортового журнала» на главной
	$journal = array();
	$by      = k2_materials_by_stage();
	foreach ( $by as $stage => $items ) {
		foreach ( $items as $it ) {
			if ( 'journal' !== $it['kind'] ) {
				continue;
			}
			$rub = k2_rubric( isset( $it['rubric'] ) ? $it['rubric'] : '' );
			$journal[ (string) $stage ][] = array(
				'href'     => $it['url'],
				'img'      => get_theme_file_uri( 'assets/img/' . ( $rub ? $rub['img'] : 'success-192.webp' ) ),
				'thumb'    => get_post_meta( $it['id'], 'k2_cover_thumb', true ),
				'tagClass' => 'k2-jcard-tag' . ( $rub ? ' ' . $rub['cls'] : '' ),
				'tag'      => $it['code'] . ' · ' . k2_t( 'Запись журнала' ) . ( $rub ? ' · ' . $rub['title'] : '' ),
				'name'     => $it['title'],
				'text'     => get_post_meta( $it['id'], 'k2_lede', true ),
			);
		}
	}
	wp_localize_script( 'k2-site', 'K2_JOURNAL', $journal );
}, 20 );

/* 1.1 Производительность (20.12.2026): шаблоны темы не используют блоки WP,
 * поэтому убираем из <head> чужие стили (≈15 КБ инлайна: wp-block-library,
 * global-styles, classic-theme-styles, wp-img-auto-sizes-contain).
 * global-styles WP вешает и на wp_footer(1) — снимаем оба хука, иначе возвращается. */
add_action( 'wp_enqueue_scripts', function () {
	foreach ( array( 'wp-block-library', 'wp-block-library-theme', 'classic-theme-styles', 'global-styles', 'wp-img-auto-sizes-contain' ) as $h ) {
		wp_dequeue_style( $h );
	}
}, 100 );
add_action( 'init', function () {
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
	remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_stored_styles' );
	remove_action( 'wp_footer', 'wp_enqueue_stored_styles', 1 );
} );

/* 1.2 Шрифты (20.12.2026, 2-й заход по PageSpeed): fonts.css (~2 КБ gzip) печатаем
 * ИНЛАЙНОМ в <head> — убирает отдельный запрос и шаг цепочки fonts.css → woff2.
 * url(...) внутри файла относительные → подставляем базовый адрес шрифтов.
 * Preload 4 файлов первого экрана: Inter cyr/lat (текст) + JetBrains Mono cyr/lat
 * (подписи и код в hero). */
add_action( 'wp_head', function () {
	$dir       = get_stylesheet_directory();
	$base      = get_stylesheet_directory_uri() . '/assets/fonts/';
	$fonts_css = $dir . '/assets/fonts/fonts.css';
	if ( file_exists( $fonts_css ) ) {
		$txt = str_replace( 'url(', 'url(' . $base, file_get_contents( $fonts_css ) );
		echo '<style id="k2-fonts-inline">' . "\n" . $txt . "\n" . '</style>' . "\n";
	}
	foreach ( array( 'f03262eb4b.woff2', '8143a9d7a4.woff2', '480c062501.woff2', 'b1b0412a2f.woff2' ) as $f ) {
		if ( file_exists( $dir . '/assets/fonts/' . $f ) ) {
			echo '<link rel="preload" href="' . esc_url( $base . $f ) . '" as="font" type="font/woff2" crossorigin>' . "\n";
		}
	}
}, 1 );

/* 1.3 GA4 (Site Kit): gtag/js — 186 КБ JS. В PageSpeed он успевал загрузиться до LCP
 * (симулированный LCP 3,4 с) и давал TBT 50+ мс. Снимаем его с очереди: инлайн-настройки
 * Site Kit (dataLayer, gtag(), gtagEvent) печатаем в <head> сразу, а сам gtag/js
 * подключаем после первого взаимодействия (scroll/keydown/pointerdown/touchstart)
 * или через 3,5 с после load. Аналитика работает, первая отрисовка не ждёт gtag.
 * Стенд (Lighthouse, mobile): оценка 89 → 99, LCP 3,4 → 2,0 с, TBT 180 → 0. */
add_action( 'wp_enqueue_scripts', function () {
	$scripts = wp_scripts();
	if ( ! isset( $scripts->registered['google_gtagjs'] ) ) {
		return;
	}
	$g                  = $scripts->registered['google_gtagjs'];
	$GLOBALS['k2_gtag'] = array(
		'src'   => $g->src,
		'after' => isset( $g->extra['after'] ) ? (array) $g->extra['after'] : array(),
	);
	wp_dequeue_script( 'google_gtagjs' );
}, 200 );

add_action( 'wp_head', function () {
	if ( empty( $GLOBALS['k2_gtag'] ) ) {
		return;
	}
	$src = esc_url( $GLOBALS['k2_gtag']['src'] );
	foreach ( $GLOBALS['k2_gtag']['after'] as $inline ) {
		echo '<script id="k2-gtag-inline">' . "\n" . $inline . "\n" . '</script>' . "\n";
	}
	echo '<script id="k2-gtag-loader">(function(){var loaded=false;function load(){if(loaded){return;}loaded=true;'
		. 'var s=document.createElement("script");s.async=true;s.src="' . esc_js( $src ) . '";document.head.appendChild(s);}'
		. '["scroll","keydown","pointerdown","touchstart"].forEach(function(e){window.addEventListener(e,load,{once:true,passive:true});});'
		. 'window.addEventListener("load",function(){setTimeout(load,3500);});})();</script>' . "\n";
}, 2 );

/* robots.txt: запретить обход поисковых страниц (/?s= — их WP закрывает noindex,
 * но пусть Google и не тратит на них обход) */
add_filter( 'robots_txt', function ( $output, $public ) {
	if ( $public ) {
		$output .= "\nUser-agent: *\nDisallow: /*?s=\n";
	}
	return $output;
}, 10, 2 );

/* -------------------------------------------------------------------------
 * 2. Возможности темы
 * ---------------------------------------------------------------------- */
add_action( 'after_setup_theme', function () {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption' ) );
	add_theme_support( 'automatic-feed-links' );
} );

/* RSS: в основную ленту (/feed/ и /en/feed/) попадают и материалы (CPT material),
 * а не только обычные записи WP (их на сайте нет). Язык ленты режет Polylang. */
add_action( 'pre_get_posts', function ( $q ) {
	if ( is_admin() || ! $q->is_main_query() || ! $q->is_feed() ) { return; }
	$pt = (array) $q->get( 'post_type' );
	if ( ! $pt || in_array( 'post', $pt, true ) ) {
		$q->set( 'post_type', array( 'post', 'material' ) );
		// порядок — по коду материала (00-001 → 06-002), как в Атласе: даты — это время импорта
		$q->set( 'meta_key', 'k2_code' );
		$q->set( 'orderby', 'meta_value' );
		$q->set( 'order', 'ASC' );
	}
} );

/* Индексация (решение владельца 24.12.2026, по отчёту Search Console):
 * — тонкие архивы меток (/tag/…) и этапов (?k2_stage=…) → noindex,follow и не в sitemap;
 * — RSS-ленты (основная, меток, этапов, комментарии) не индексируем: X-Robots-Tag + Disallow в robots.txt;
 * — пустой /tag/ → 301 на /atlas/. */
add_filter( 'wp_robots', function ( $robots ) {
	if ( is_tag() || is_tax( 'k2_stage' ) ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
	}
	return $robots;
} );

add_filter( 'wp_sitemaps_taxonomies', function ( $taxonomies ) {
	unset( $taxonomies['post_tag'], $taxonomies['k2_stage'] );
	return $taxonomies;
} );

add_action( 'template_redirect', function () {
	if ( is_feed() ) {
		header( 'X-Robots-Tag: noindex, follow', true );
	}
	$k2_path = isset( $_SERVER['REQUEST_URI'] ) ? parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) : '';
	if ( $k2_path && preg_match( '#^/en/tag/?$#', $k2_path ) ) {
		wp_safe_redirect( home_url( '/en/atlas-2/' ), 301 );
		exit;
	}
	if ( $k2_path && preg_match( '#^/tag/?$#', $k2_path ) ) {
		wp_safe_redirect( home_url( '/atlas/' ), 301 );
		exit;
	}
}, 1 );

add_filter( 'robots_txt', function ( $output ) {
	$extra = "Disallow: /feed/\nDisallow: /*/feed/\nDisallow: /comments/feed/\n";
	return rtrim( $output ) . "\n\n" . $extra;
}, 10, 2 );

/* Лента таксономии k2_stage: у ссылок «простого» вида (?k2_stage=…) WordPress
 * приклеивает /feed/ к пути и получается 404 (?k2_stage=01-linux/feed/).
 * Правильный адрес — /feed/?k2_stage=<slug> (WP сам редиректит на него). */
add_filter( 'term_feed_link', function ( $link, $term_id, $taxonomy ) {
	if ( 'k2_stage' !== $taxonomy ) { return $link; }
	$t = get_term( $term_id, $taxonomy );
	if ( ! $t || is_wp_error( $t ) ) { return $link; }
	return add_query_arg( 'k2_stage', $t->slug, home_url( '/feed/' ) );
}, 10, 3 );

/* «Лента» (/lenta/ и /en/lenta/) — человеческая страница со списком материалов.
 * /feed/ остаётся обычным RSS (XML) для читалок. */
add_action( 'init', function () {
	add_rewrite_rule( '^lenta/?$', 'index.php?k2_feed_page=ru', 'top' );
	add_rewrite_rule( '^en/lenta/?$', 'index.php?k2_feed_page=en', 'top' );
	if ( '1' !== get_option( 'k2_feed_page_rules' ) ) {
		flush_rewrite_rules( false );
		update_option( 'k2_feed_page_rules', '1' );
	}
} );
add_filter( 'query_vars', function ( $v ) { $v[] = 'k2_feed_page'; return $v; } );
add_filter( 'redirect_canonical', function ( $r ) { return get_query_var( 'k2_feed_page' ) ? false : $r; } );
add_action( 'template_redirect', function () {
	$k2_fl = get_query_var( 'k2_feed_page' );
	if ( ! $k2_fl ) { return; }
	$k2_en    = ( 'en' === $k2_fl );
	$k2_items = get_posts( array(
		'post_type'      => 'material',
		'posts_per_page' => 30,
		'meta_key'       => 'k2_code',
		'orderby'        => 'meta_value',
		'order'          => 'ASC',
		'lang'           => $k2_en ? 'en' : 'ru',
	) );
	add_filter( 'document_title_parts', function ( $p ) use ( $k2_en ) {
		$p['title'] = ( $k2_en ? 'Feed' : 'Лента' ) . ' · K2DevOps';
		return $p;
	}, 99 );
	get_header();
	?>
<main class="k2-guide-page k2-inner">
  <section class="k2-page-head">
    <p class="k2-guide-kicker"><?php echo $k2_en ? 'readable feed' : 'лента для чтения'; ?></p>
    <h1 class="k2-page-title"><?php echo $k2_en ? 'Feed' : 'Лента'; ?></h1>
    <p class="k2-guide-lede"><?php
	echo $k2_en
		? 'Latest materials in one list. For RSS readers the feed address is <a href="' . esc_url( k2_home_url() . 'feed/' ) . '">' . esc_html( k2_home_url() . 'feed/' ) . '</a>.'
		: 'Последние материалы одним списком. Для RSS-читалок адрес ленты: <a href="' . esc_url( k2_home_url() . 'feed/' ) . '">' . esc_html( k2_home_url() . 'feed/' ) . '</a>.';
	?></p>
  </section>
  <div class="k2-guide-links">
<?php foreach ( $k2_items as $k2_it ) :
		$k2_code = get_post_meta( $k2_it->ID, 'k2_code', true );
		$k2_kind = get_post_meta( $k2_it->ID, 'k2_kind', true );
		$k2_lab  = ( 'journal' === $k2_kind ) ? ( $k2_en ? 'log entry' : 'запись' ) : ( $k2_en ? 'runbook' : 'ранбук' );
?>
    <a class="k2-guide-link" href="<?php echo esc_url( get_permalink( $k2_it ) ); ?>"><?php echo esc_html( ( $k2_code ? $k2_code . ' — ' : '' ) . get_the_title( $k2_it ) ); ?> <span><?php echo esc_html( $k2_lab ); ?></span></a>
<?php endforeach; ?>
  </div>
</main>
<?php
	get_footer();
	exit;
} );

remove_action( 'wp_head', 'wp_generator' );
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );

/* -------------------------------------------------------------------------
 * 3. CPT «Материалы» (и ранбуки Атласа, и записи Бортового журнала)
 * ---------------------------------------------------------------------- */
add_action( 'init', function () {
	register_post_type( 'material', array(
		'labels' => array(
			'name'          => 'Материалы',
			'singular_name' => 'Материал',
			'add_new'       => 'Добавить материал',
			'add_new_item'  => 'Новый материал',
			'edit_item'     => 'Править материал',
			'new_item'      => 'Новый материал',
			'view_item'     => 'Открыть материал',
			'search_items'  => 'Искать материалы',
			'not_found'     => 'Материалов нет',
			'menu_name'     => 'Материалы',
		),
		'public'       => true,
		'has_archive'  => false,
		'rewrite'      => array( 'slug' => 'material' ),
		'supports'     => array( 'title', 'editor', 'excerpt', 'custom-fields', 'revisions' ),
		'menu_icon'    => 'dashicons-book-alt',
		'show_in_rest' => true,
	) );

	register_taxonomy( 'k2_stage', array( 'material' ), array(
		'labels' => array(
			'name'          => 'Этапы',
			'singular_name' => 'Этап',
			'menu_name'     => 'Этапы',
		),
		'public'       => true,
		'hierarchical' => true,
		'rewrite'      => false,
		'show_in_rest' => true,
	) );

	register_taxonomy_for_object_type( 'post_tag', 'material' );
} );

/* -------------------------------------------------------------------------
 * 4. Поля ACF (регистрируем кодом, если ACF активен)
 * ---------------------------------------------------------------------- */
add_action( 'acf/init', function () {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}
	acf_add_local_field_group( array(
		'key'      => 'group_k2_material',
		'title'    => 'Паспорт материала',
		'fields'   => array(
			array( 'key' => 'field_k2_code', 'label' => 'Код (NN-NNN)', 'name' => 'k2_code', 'type' => 'text' ),
			array( 'key' => 'field_k2_kind', 'label' => 'Тип', 'name' => 'k2_kind', 'type' => 'select',
				'choices' => array( 'atlas' => 'Атлас (ранбук)', 'journal' => 'Бортовой журнал (запись)' ), 'default_value' => 'atlas' ),
			array( 'key' => 'field_k2_stage', 'label' => 'Этап', 'name' => 'k2_stage', 'type' => 'taxonomy',
				'taxonomy' => 'k2_stage', 'field_type' => 'select', 'return_format' => 'id' ),
			array( 'key' => 'field_k2_read', 'label' => 'Время чтения', 'name' => 'k2_read', 'type' => 'text', 'default_value' => '~10 мин' ),
			array( 'key' => 'field_k2_level', 'label' => 'Уровень', 'name' => 'k2_level', 'type' => 'select',
				'choices' => array( 'новичку' => 'новичку', 'мидлу' => 'мидлу', 'синьору' => 'синьору' ), 'default_value' => 'новичку' ),
			array( 'key' => 'field_k2_verified', 'label' => 'Проверено (только мидлу/синьору)', 'name' => 'k2_verified', 'type' => 'true_false', 'ui' => 1 ),
			array( 'key' => 'field_k2_lede', 'label' => 'Лид (1–2 строки под заголовком)', 'name' => 'k2_lede', 'type' => 'textarea', 'rows' => 2 ),
			array( 'key' => 'field_k2_cover', 'label' => 'Обложка (16:9, 1280×720)', 'name' => 'k2_cover', 'type' => 'image',
				'return_format' => 'array', 'preview_size' => 'medium', 'mime_types' => 'png,jpg,jpeg,webp',
				'instructions' => 'Картинка к статье: RU-страница — RU-версия, EN-страница — EN-версия. Без встроенного текста (подпись — полем ниже).' ),
			array( 'key' => 'field_k2_cover_caption', 'label' => 'Подпись к обложке', 'name' => 'k2_cover_caption', 'type' => 'text',
				'instructions' => 'Одна строка под обложкой. Можно оставить пустой.' ),
		),
		'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'material' ) ) ),
	) );
} );

/* -------------------------------------------------------------------------
 * 5. Хелперы
 * ---------------------------------------------------------------------- */

/** Данные сайта (этапы, Orby, ...): inc/site-data.php */
function k2_data() {
	static $data = null;
	if ( null === $data ) {
		$file = get_stylesheet_directory() . '/inc/site-data.php';
		$data = file_exists( $file ) ? include $file : array( 'stages' => array() );
	}
	return $data;
}

/** Главная текущего языка */
function k2_home_url() {
	if ( function_exists( 'pll_home_url' ) ) {
		$u = pll_home_url();
		if ( $u ) { return $u; }
	}
	return home_url( '/' );
}

/** Адрес страницы раздела по slug (atlas/journal/mission) — с учётом языка */
function k2_page_url( $slug ) {
	$p = get_page_by_path( $slug );
	if ( $p ) {
		if ( function_exists( 'pll_get_post' ) ) {
			$tr = pll_get_post( $p->ID );
			if ( $tr ) { return get_permalink( $tr ); }
		}
		return get_permalink( $p->ID );
	}
	return k2_home_url() . $slug . '/';
}

/** Известные «статические» ссылки старого макета → настоящие адреса WP */
function k2_fix_links( $html ) {
	if ( '' === $html || null === $html ) {
		return $html;
	}
	$map = array(
		'href="index.html"'   => 'href="' . esc_url( k2_home_url() ) . '"',
		'href="atlas.html"'   => 'href="' . esc_url( k2_page_url( 'atlas' ) ) . '"',
		'href="journal.html"' => 'href="' . esc_url( k2_page_url( 'journal' ) ) . '"',
		'href="mission.html"' => 'href="' . esc_url( k2_page_url( 'mission' ) ) . '"',
		'href="tag.html"'     => 'href="' . esc_url( home_url( '/tag/' ) ) . '"',
	);
	$html = strtr( $html, $map );

	// atlas-NN-NNN.html → permalink материала
	$html = preg_replace_callback( '/href="atlas-(\d\d-\d\d\d)\.html"/', function ( $m ) {
		$u = k2_material_url( $m[1] );
		return 'href="' . esc_url( $u ? $u : '#' ) . '"';
	}, $html );

	// tag.html?tag=slug → /tag/slug/
	$html = preg_replace_callback( '/href="tag\.html\?tag=([a-z0-9-]+)"/', function ( $m ) {
		return 'href="' . esc_url( home_url( '/tag/' . $m[1] . '/' ) ) . '"';
	}, $html );

	return $html;
}

/** URL материала по его коду NN-NNN */
function k2_material_url( $code ) {
	static $cache = array();
	if ( ! isset( $cache[ $code ] ) ) {
		$args = array(
			'post_type'      => 'material',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( array( 'key' => 'k2_code', 'value' => $code ) ),
		);
		$q = new WP_Query( array_merge( $args, array( 'lang' => k2_lang() ) ) );
		if ( ! $q->have_posts() ) {
			// перевода нет — ведём на оригинал (русский)
			$q = new WP_Query( array_merge( $args, array( 'lang' => '' ) ) );
		}
		$cache[ $code ] = $q->have_posts() ? get_permalink( $q->posts[0] ) : '';
	}
	return $cache[ $code ];
}

/** Все материалы, сгруппированные по номеру этапа (0..6), отсортированы по коду */
/** Рубрики Бортового журнала (решение владельца 20.12, D-35): три штуки, названия по-английски
 *  и в русской, и в английской версии. Ключ → название, картинка Orby, CSS-класс бейджа.
 *  Ключ хранится в post meta k2_rubric (из data-rubric="…" страницы материала). */
function k2_rubrics() {
	return array(
		'guard'   => array( 'title' => 'Guard',   'img' => 'control-192.webp', 'cls' => 'k2-jcard-tag-guard' ),
		'alert'   => array( 'title' => 'Alert',   'img' => 'err-192.webp',     'cls' => 'k2-jcard-tag-alert' ),
		'success' => array( 'title' => 'Success', 'img' => 'success-192.webp', 'cls' => 'k2-jcard-tag-ok' ),
	);
}

/** Рубрика по ключу (или null, если ключ пустой/неизвестный). */
function k2_rubric( $key ) {
	$all = k2_rubrics();
	return ( $key && isset( $all[ $key ] ) ) ? $all[ $key ] : null;
}

function k2_materials_by_stage() {
	static $res = null;
	if ( null !== $res ) {
		return $res;
	}
	$res   = array();
	$posts = get_posts( array( 'post_type' => 'material', 'posts_per_page' => -1, 'meta_key' => 'k2_code', 'orderby' => 'meta_value', 'order' => 'ASC' ) );
	foreach ( $posts as $p ) {
		if ( function_exists( 'pll_get_post_language' ) && pll_get_post_language( $p->ID ) !== k2_lang() ) { continue; }
		$code  = get_post_meta( $p->ID, 'k2_code', true );
		$kind  = get_post_meta( $p->ID, 'k2_kind', true );
		$terms = wp_get_post_terms( $p->ID, 'k2_stage' );
		$stage = 0;
		if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
			$stage = (int) substr( $terms[0]->slug, 0, 2 );
		}
		$tags = wp_get_post_terms( $p->ID, 'post_tag', array( 'fields' => 'slugs' ) );
		$res[ $stage ][] = array(
			'id'     => $p->ID,
			'code'   => $code,
			'kind'   => $kind ? $kind : 'atlas',
			'title'  => get_the_title( $p ),
			'url'    => get_permalink( $p ),
			'tags'   => is_wp_error( $tags ) ? array() : $tags,
			'rubric' => (string) get_post_meta( $p->ID, 'k2_rubric', true ),
		);
	}
	return $res;
}

/** Название этапа по номеру: 0 Start, 1 Linux ... */
function k2_stage_name( $num ) {
	$data = k2_data();
	$num  = (int) $num;
	return isset( $data['stages'][ $num ]['name'] ) ? $data['stages'][ $num ]['name'] : '';
}

/** Обложка материала (ACF k2_cover, хранится ID вложения): url/width/height/alt или null */
function k2_cover( $post_id ) {
	$id = (int) get_post_meta( $post_id, 'k2_cover', true );
	if ( $id <= 0 ) { return null; }
	$src = wp_get_attachment_image_src( $id, 'full' );
	if ( ! $src ) { return null; }
	$alt = get_post_meta( $id, '_wp_attachment_image_alt', true );
	return array( 'id' => $id, 'url' => $src[0], 'width' => (int) $src[1], 'height' => (int) $src[2], 'alt' => $alt );
}

/** Строка meta-паспорта материала (код · время · уровень · [проверено] · хэштеги) */
function k2_meta_html( $post_id ) {
	$code     = get_post_meta( $post_id, 'k2_code', true );
	$read     = get_post_meta( $post_id, 'k2_read', true );
	$level    = get_post_meta( $post_id, 'k2_level', true );
	$verified = get_post_meta( $post_id, 'k2_verified', true );
	$tags     = wp_get_post_terms( $post_id, 'post_tag' );

	$out   = array();
	$out[] = '<span class="k2-meta-day">' . esc_html( $code ) . '</span>';
	if ( $read ) {
		$out[] = '<span class="k2-meta-sep" aria-hidden="true">·</span><span class="k2-meta-info">' . esc_html( $read ) . '</span>';
	}
	if ( $level ) {
		$out[] = '<span class="k2-meta-status k2-meta-status-level" title="' . esc_attr( k2_pick( 'Уровень', 'Level' ) ) . ': ' . esc_attr( k2_t( $level ) ) . '"><i class="k2-meta-dot" aria-hidden="true"></i>' . esc_html( k2_t( $level ) ) . '</span>';
	}
	if ( $verified && 'новичку' !== $level ) {
		$out[] = '<span class="k2-meta-status k2-meta-status-done" title="' . esc_attr( k2_pick( 'Все шаги по этому руководству выполнены вручную, результат сошёлся', 'All steps in this guide were performed manually and the result matched' ) ) . '"><span class="k2-meta-check" aria-hidden="true">✓</span>' . esc_html( k2_t( 'проверено' ) ) . '</span>';
	}
	if ( ! empty( $tags ) && ! is_wp_error( $tags ) ) {
		$links = array();
		foreach ( $tags as $t ) {
			$links[] = '<a class="k2-hashtag" href="' . esc_url( get_term_link( $t ) ) . '">#' . esc_html( $t->name ) . '</a>';
		}
		$out[] = '<span class="k2-meta-tags">' . implode( "\n      ", $links ) . '</span>';
	}
	return implode( "\n    ", $out );
}

/** Строка «Теги: #...» в конце статьи (дубль шапки, тот же набор) */
function k2_tags_row( $post_id ) {
	$tags = wp_get_post_terms( $post_id, 'post_tag' );
	if ( empty( $tags ) || is_wp_error( $tags ) ) {
		return '';
	}
	$links = array();
	foreach ( $tags as $t ) {
		$links[] = '<a class="k2-hashtag" href="' . esc_url( get_term_link( $t ) ) . '">#' . esc_html( $t->name ) . '</a>';
	}
	return '<p class="k2-tags-row">' . implode( "\n      ", $links ) . '</p>';
}

/* -------------------------------------------------------------------------
 * 6. Заголовок вкладки
 * ---------------------------------------------------------------------- */
add_filter( 'document_title_separator', function () { return '·'; } );
add_filter( 'document_title_parts', function ( $parts ) {
	if ( is_front_page() ) {
		return array( 'title' => k2_pick( 'K2DevOps · ключ к DevOps — от консоли до продакшена', 'K2DevOps · Key to DevOps — from console to production' ) );
	}
	if ( is_singular( 'material' ) ) {
		$code = get_post_meta( get_the_ID(), 'k2_code', true );
		$parts['title'] = ( $code ? $code . ' — ' : '' ) . get_the_title();
	}
	return $parts;
} );

/* -------------------------------------------------------------------------
 * 7. SEO в <head>: description, canonical, Open Graph, Twitter, JSON-LD
 *    (своё, без плагинов; всё ставится по типу страницы)
 * ---------------------------------------------------------------------- */
function k2_seo_desc() {
	$d = '';
	if ( is_front_page() ) {
		$d = k2_pick( 'K2DevOps — ключ к DevOps: ранбуки по шагам, бортовой журнал и разбор реальных событий на живом сервере. Без регистрации и расписания.', 'K2DevOps — key to DevOps: step-by-step runbooks, a ship\'s log and real-world incidents from a live server. No sign-up, no schedule.' );
	} elseif ( is_singular( 'material' ) ) {
		$d = get_post_meta( get_the_ID(), 'k2_lede', true );
		if ( ! $d ) { $d = get_the_title(); }
	} elseif ( is_page( 'atlas' ) ) {
		$d = k2_pick( 'Атлас K2DevOps — ранбуки по этапам: от первого входа на VPS до продакшена. Команды, порядок шагов, что считаем результатом; часть материалов проверена вручную.', 'The K2DevOps Atlas — runbooks by stage: from first VPS login to production. Commands, step order, definition of done; some guides are manually verified.' );
	} elseif ( is_page( 'journal' ) ) {
		$d = k2_pick( 'Бортовой журнал K2DevOps — истории с места событий: ошибки, находки и решения, которые не планировались. С командами, выводом и результатом.', 'The K2DevOps Ship\'s Log — stories from the field: mistakes, discoveries and unplanned fixes, with commands, output and results.' );
	} elseif ( is_page( 'mission' ) ) {
		$d = k2_pick( 'Миссия K2DevOps: ключ к DevOps — принципы, честность про «проверено» и формат материалов.', 'The K2DevOps mission: a key to DevOps — principles, honesty about «verified», and the format of the materials.' );
	} elseif ( is_tag() ) {
		$t = get_queried_object();
		$d = ( $t && $t->description ) ? $t->description : k2_pick( 'Материалы K2DevOps по теме #' . ( $t ? $t->name : '' ), 'K2DevOps materials on #' . ( $t ? $t->name : '' ) );
	} elseif ( is_404() ) {
		$d = k2_pick( 'Страница не найдена — K2DevOps.', 'Page not found — K2DevOps.' );
	}
	return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $d ) ) );
}

function k2_seo_title() {
	if ( is_front_page() ) { return k2_pick( 'K2DevOps · ключ к DevOps — от консоли до продакшена', 'K2DevOps · Key to DevOps — from console to production' ); }
	if ( is_singular( 'material' ) ) {
		$code = get_post_meta( get_the_ID(), 'k2_code', true );
		return ( $code ? $code . ' — ' : '' ) . get_the_title() . ' · K2DevOps';
	}
	if ( is_page() ) { return single_post_title( '', false ) . ' · K2DevOps'; }
	if ( is_tag() ) {
		$t = get_queried_object();
		return '#' . ( $t ? $t->name : '' ) . ' · K2DevOps';
	}
	return wp_get_document_title();
}

add_action( 'wp_head', function () {
	$desc = k2_seo_desc();
	$home = home_url( '/' );
	$img  = get_theme_file_uri( 'assets/img/og-default.png' );
	$img_default = true;
	// обложка материала (ACF k2_cover) главнее дефолтной картинки — для превью ссылок в TG/LinkedIn
	if ( is_singular( 'material' ) ) {
		$k2_cov = k2_cover( get_the_ID() );
		if ( $k2_cov ) { $img = $k2_cov['url']; $img_default = false; }
	}

	if ( $desc ) {
		echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
	}

	// canonical: ядро WP выводит его для записей и страниц (rel_canonical); добавляем для главной и тегов
	if ( is_front_page() ) {
		echo '<link rel="canonical" href="' . esc_url( $home ) . '">' . "\n";
	} elseif ( is_tag() ) {
		$t = get_queried_object();
		if ( $t ) { echo '<link rel="canonical" href="' . esc_url( get_term_link( $t ) ) . '">' . "\n"; }
	}

	// Open Graph + Twitter
	$og_type = is_singular( 'material' ) ? 'article' : 'website';
	$og_url  = is_front_page() ? $home : ( is_singular() ? get_permalink() : ( is_tag() ? get_term_link( get_queried_object() ) : $home ) );
	if ( is_wp_error( $og_url ) || ! $og_url ) { $og_url = $home; }
	$og_title = k2_seo_title();
	$og = array(
		'og:site_name'   => get_bloginfo( 'name' ),
		'og:locale'      => str_replace( '-', '_', get_bloginfo( 'language' ) ),
		'og:type'        => $og_type,
		'og:title'       => $og_title,
		'og:description' => $desc,
		'og:url'         => $og_url,
		'og:image'       => $img,
	);
	foreach ( $og as $k => $v ) {
		if ( $v ) { echo '<meta property="' . esc_attr( $k ) . '" content="' . esc_attr( $v ) . '">' . "\n"; }
	}
	if ( $img_default ) {
		echo '<meta property="og:image:width" content="1200">' . "\n";
		echo '<meta property="og:image:height" content="630">' . "\n";
		echo '<meta property="og:image:alt" content="K2DevOps — Orby">' . "\n";
	}
	echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
	echo '<meta name="twitter:title" content="' . esc_attr( $og_title ) . '">' . "\n";
	if ( $desc ) { echo '<meta name="twitter:description" content="' . esc_attr( $desc ) . '">' . "\n"; }
	echo '<meta name="twitter:image" content="' . esc_url( $img ) . '">' . "\n";

	// JSON-LD
	$site = array(
		'@context' => 'https://schema.org',
		'@type'    => 'WebSite',
		'name'     => 'K2DevOps',
		'url'      => $home,
		'description' => k2_pick( 'Ключ к DevOps: ранбуки по шагам и бортовой журнал реальных событий.', 'Key to DevOps: step-by-step runbooks and a ship\'s log of real-world incidents.' ),
		'inLanguage' => get_bloginfo( 'language' ),
	);
	if ( is_singular( 'material' ) ) {
		$id   = get_the_ID();
		$kind = get_post_meta( $id, 'k2_kind', true );
		$art  = array(
			'@context'      => 'https://schema.org',
			'@type'         => 'Article',
			'headline'      => k2_seo_title(),
			'description'   => $desc,
			'image'         => array( $img ),
			'inLanguage'    => get_bloginfo( 'language' ),
			'mainEntityOfPage' => array( '@type' => 'WebPage', '@id' => get_permalink() ),
			'author'        => array( '@type' => 'Person', 'name' => 'Denis Loza', 'url' => 'https://github.com/DenisLoza' ),
			'publisher'     => array( '@type' => 'Organization', 'name' => 'K2DevOps', 'logo' => array( '@type' => 'ImageObject', 'url' => get_theme_file_uri( 'assets/img/apple-touch-icon-180.png' ) ) ),
			'articleSection'=> k2_t( ( 'journal' === $kind ) ? 'Бортовой журнал' : 'Атлас' ),
		);
		$art['datePublished'] = get_the_date( 'c', $id );
		$art['dateModified']  = get_the_modified_date( 'c', $id );
		echo '<script type="application/ld+json">' . wp_json_encode( $art, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
		echo '<script type="application/ld+json">' . wp_json_encode( $site, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
	} else {
		echo '<script type="application/ld+json">' . wp_json_encode( $site, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
	}
}, 5 );

/* -------------------------------------------------------------------------
 * 8. Язык: k2_lang() (Polylang), k2_t() — словарь ru→en, k2_pick(ru, en)
 * ---------------------------------------------------------------------- */
function k2_lang() {
	if ( function_exists( 'pll_current_language' ) ) {
		$l = pll_current_language( 'slug' );
		if ( $l ) { return $l; }
	}
	return 'ru';
}

function k2_t( $ru ) {
	if ( 'en' !== k2_lang() ) { return $ru; }
	static $dict = null;
	if ( null === $dict ) {
		$f    = get_stylesheet_directory() . '/inc/i18n-en.php';
		$dict = file_exists( $f ) ? include $f : array();
	}
	return isset( $dict[ $ru ] ) ? $dict[ $ru ] : $ru;
}

function k2_pick( $ru, $en ) {
	return ( 'en' === k2_lang() ) ? $en : $ru;
}
