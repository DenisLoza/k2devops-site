<?php
/**
 * K2Ops — импорт контента в локальный WordPress (CPT material, этапы, теги, страницы).
 *
 * Запуск: php tools/k2-import.php [путь-к-wp-load.php] [--permalinks]
 * Идемпотентен: материалы ищутся по k2_code и обновляются, а не дублируются.
 * Ничего не удаляет.
 * --permalinks — разрешить менять структуру постоянных ссылок на /%postname%/.
 *   Без флага существующая структура НЕ трогается (важно для прода: старые URL).
 */

if ( PHP_SAPI !== 'cli' ) { exit( 1 ); }

$args    = array_slice( $argv, 1 );
$set_perm = in_array( '--permalinks', $args, true );
$args    = array_values( array_filter( $args, function ( $a ) { return '--permalinks' !== $a; } ) );
$wp_load = isset( $args[0] ) ? $args[0] : '/var/www/html/wp-load.php';
if ( ! file_exists( $wp_load ) ) {
	fwrite( STDERR, "wp-load не найден: $wp_load\n" );
	exit( 1 );
}
require $wp_load;

/* Бренд-опции (K2Ops → K2DevOps, новый слоган) — идемпотентно */
foreach ( array( 'blogname' => 'K2DevOps', 'blogdescription' => 'Ключ к DevOps — от консоли до продакшена' ) as $k2_opt => $k2_val ) {
	if ( get_option( $k2_opt ) !== $k2_val ) {
		update_option( $k2_opt, $k2_val );
		echo "опция {$k2_opt} → {$k2_val}\n";
	}
}

/* Polylang: переводы строк «название сайта / описание» — иначе на EN остаётся старый K2Ops */
$k2_pll_lang_terms = get_terms( array( 'taxonomy' => 'language', 'hide_empty' => false, 'fields' => 'ids' ) );
if ( ! is_wp_error( $k2_pll_lang_terms ) ) {
	foreach ( $k2_pll_lang_terms as $k2_pll_tid ) {
		$k2_st = get_term_meta( $k2_pll_tid, '_pll_strings_translations', true );
		if ( ! is_array( $k2_st ) ) { continue; }
		$k2_chg = false;
		foreach ( $k2_st as $k2_i => $k2_pair ) {
			if ( ! is_array( $k2_pair ) || count( $k2_pair ) < 2 ) { continue; }
			if ( 'K2Ops' === $k2_pair[1] ) { $k2_st[ $k2_i ][1] = 'K2DevOps'; $k2_chg = true; }
			if ( 'путь DevOps — от консоли до продакшена' === $k2_pair[1] ) { $k2_st[ $k2_i ][1] = 'Ключ к DevOps — от консоли до продакшена'; $k2_chg = true; }
		}
		if ( $k2_chg ) { update_term_meta( $k2_pll_tid, '_pll_strings_translations', $k2_st ); echo "polylang strings: term {$k2_pll_tid} обновлён\n"; }
	}
}

$data = json_decode( file_get_contents( __DIR__ . '/k2-import-data.json' ), true );
if ( ! is_array( $data ) ) { fwrite( STDERR, "нет k2-import-data.json\n" ); exit( 1 ); }

/* 1. Регистрируем типы на время скрипта (тема может быть ещё старой) */
if ( ! post_type_exists( 'material' ) ) {
	register_post_type( 'material', array( 'public' => true, 'rewrite' => array( 'slug' => 'material' ) ) );
}
if ( ! taxonomy_exists( 'k2_stage' ) ) {
	register_taxonomy( 'k2_stage', array( 'material' ), array( 'public' => true, 'hierarchical' => true ) );
}

/* 2. Этапы-термины k2_stage */
$stage_terms = array();
foreach ( $data['stages'] as $st ) {
	list( $slug, $name, $num ) = $st;
	$t = term_exists( $slug, 'k2_stage' );
	if ( ! $t ) {
		$t = wp_insert_term( $name, 'k2_stage', array( 'slug' => $slug ) );
	}
	if ( ! is_wp_error( $t ) ) {
		$stage_terms[ sprintf( '%02d', $num ) ] = (int) ( is_array( $t ) ? $t['term_id'] : $t );
	}
}
echo "этапы: " . count( $stage_terms ) . "\n";

/* 3. Теги (post_tag) с описаниями из реестра */
foreach ( $data['registry'] as $slug => $r ) {
	$t = term_exists( $slug, 'post_tag' );
	if ( ! $t ) {
		$t = wp_insert_term( $slug, 'post_tag', array( 'slug' => $slug, 'description' => $r['desc'] ) );
	} else {
		$tid = (int) ( is_array( $t ) ? $t['term_id'] : $t );
		wp_update_term( $tid, 'post_tag', array( 'description' => $r['desc'] ) );
	}
}
echo "теги: " . count( $data['registry'] ) . "\n";


$pll_on = function_exists( 'pll_set_post_language' );

/* 3b. Нормализация: язык у каждой записи, дубли по (код|язык) — удалить, страницы — починить */
if ( $pll_on ) {
	// --- материалы
	$all = get_posts( array( 'post_type' => 'material', 'posts_per_page' => -1, 'post_status' => 'any', 'fields' => 'ids', 'lang' => '' ) );
	$by  = array();
	foreach ( $all as $pid ) {
		$lang = pll_get_post_language( $pid );
		if ( ! $lang ) { pll_set_post_language( $pid, 'ru' ); $lang = 'ru'; }
		$code = get_post_meta( $pid, 'k2_code', true );
		$by[ $code ][ $lang ][] = $pid;
	}
	$del = 0;
	foreach ( $by as $code => $langs ) {
		foreach ( $langs as $lang => $ids ) {
			if ( count( $ids ) < 2 ) { continue; }
			usort( $ids, function ( $a, $b ) use ( $code ) {
				$pa = ( get_post_field( 'post_name', $a ) === $code ) ? 0 : 1;
				$pb = ( get_post_field( 'post_name', $b ) === $code ) ? 0 : 1;
				return $pa === $pb ? $a - $b : $pa - $pb;
			} );
			$keep = array_shift( $ids );
			foreach ( $ids as $d ) { wp_delete_post( $d, true ); $del++; }
		}
	}
	if ( $del ) { echo "нормализация: удалено дублей материалов: $del\n"; }

	// --- страницы разделов: один EN-перевод на раздел, лишние удалить, язык и связь выставить
	foreach ( array( 'atlas', 'journal', 'mission' ) as $slug ) {
		$ru = get_page_by_path( $slug );
		if ( ! $ru ) { continue; }
		if ( ! pll_get_post_language( $ru->ID ) ) { pll_set_post_language( $ru->ID, 'ru' ); }
		$all_pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'posts_per_page' => -1, 'lang' => '' ) );
		$cands     = array();
		foreach ( $all_pages as $pg ) {
			if ( (int) $pg->ID === (int) $ru->ID ) { continue; }
			if ( preg_match( '/^' . preg_quote( $slug, '/' ) . '(-\d+)?$/', $pg->post_name ) ) { $cands[] = (int) $pg->ID; }
		}
		if ( ! $cands ) { continue; }
		$tr   = function_exists( 'pll_get_post_translations' ) ? pll_get_post_translations( $ru->ID ) : array();
		$keep = ( ! empty( $tr['en'] ) && in_array( (int) $tr['en'], $cands, true ) ) ? (int) $tr['en'] : $cands[0];
		foreach ( $cands as $cid ) {
			if ( $cid !== $keep ) { wp_delete_post( $cid, true ); echo "удалена лишняя EN-страница #$cid\n"; }
		}
		pll_set_post_language( $keep, 'en' );
		$k2_tpl = array( 'atlas' => 'page-atlas.php', 'journal' => 'page-journal.php', 'mission' => 'page-mission.php' );
		update_post_meta( $ru->ID, '_wp_page_template', $k2_tpl[ $slug ] );
		update_post_meta( $keep, '_wp_page_template', $k2_tpl[ $slug ] );
		pll_save_post_translations( array( 'ru' => $ru->ID, 'en' => $keep ) );
		echo "страницы: $slug → EN id $keep\n";
	}
}

/* 4. Материалы */
$ok = 0;
$k2_new = array();
$k2_upd = 0;
$k2_ids = array();
foreach ( $data['articles'] as $a ) {
	$lang = isset( $a['lang'] ) ? $a['lang'] : 'ru';
	if ( 'ru' !== $lang && ! $pll_on ) {
		echo "пропуск EN-версии {$a['code']}: Polylang не активен\n";
		continue;
	}
	$existing = get_posts( array(
		'post_type'      => 'material',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'post_status'    => 'any',
		'meta_key'       => 'k2_code',
		'meta_value'     => $a['code'],
		'lang'           => '',
	) );
	// нужная языковая версия (если Polylang активен — по языку записи)
	if ( $pll_on ) {
		$pick = array();
		foreach ( $existing as $eid ) {
			if ( pll_get_post_language( $eid ) === $lang ) { $pick[] = $eid; }
		}
		$existing = $pick;
	}

	$post = array(
		'post_type'    => 'material',
		'post_status'  => 'publish',
		'post_title'   => $a['title'],
		'post_name'    => $a['code'],
		'post_content' => $a['content'],
	);
	if ( $existing ) {
		$post['ID'] = $existing[0];
		$id = wp_update_post( $post, true );
		if ( ! is_wp_error( $id ) ) { $k2_upd++; }
	} else {
		$id = wp_insert_post( $post, true );
		if ( ! is_wp_error( $id ) ) { $k2_new[] = $a['code']; }
	}
	if ( is_wp_error( $id ) ) {
		fwrite( STDERR, $a['code'] . ': ' . $id->get_error_message() . "\n" );
		continue;
	}

	update_post_meta( $id, 'k2_code', $a['code'] );
	update_post_meta( $id, 'k2_kind', $a['kind'] );
	update_post_meta( $id, 'k2_read', $a['read'] );
	update_post_meta( $id, 'k2_level', $a['level'] );
	update_post_meta( $id, 'k2_verified', $a['verified'] ? '1' : '' );
	update_post_meta( $id, 'k2_lede', $a['lede'] );
	update_post_meta( $id, 'k2_rubric', isset( $a['rubric'] ) ? $a['rubric'] : '' );

	if ( isset( $stage_terms[ $a['stage'] ] ) ) {
		wp_set_object_terms( $id, array( $stage_terms[ $a['stage'] ] ), 'k2_stage', false );
	}
	wp_set_object_terms( $id, $a['tags'], 'post_tag', false );
	if ( $pll_on ) { pll_set_post_language( $id, $lang ); }
	$k2_ids[ $a['code'] ][ $lang ] = $id;
	$ok++;
}
echo "материалы: всего $ok (новых: " . count( $k2_new ) . ( $k2_new ? " — " . implode( ", ", $k2_new ) : "" ) . ", обновлено: $k2_upd)\n";

/* 4b. Связать переводы RU↔EN (Polylang) */
if ( $pll_on && function_exists( 'pll_save_post_translations' ) ) {
	$linked = 0;
	foreach ( $k2_ids as $code => $pairs ) {
		if ( isset( $pairs['ru'], $pairs['en'] ) ) {
			pll_save_post_translations( array( 'ru' => $pairs['ru'], 'en' => $pairs['en'] ) );
			$linked++;
		}
	}
	echo "переводы RU↔EN: связаны у $linked материалов\n";
}

/* 5. Страницы разделов (+ EN-копии, если Polylang активен) */
$k2_pages = array(
	'atlas'   => array( 'ru' => 'Атлас', 'en' => 'Atlas', 'tpl' => 'page-atlas.php' ),
	'journal' => array( 'ru' => 'Бортовой журнал', 'en' => "Ship's Log", 'tpl' => 'page-journal.php' ),
	'mission' => array( 'ru' => 'Миссия', 'en' => 'Mission', 'tpl' => 'page-mission.php' ),
);
foreach ( $k2_pages as $slug => $titles ) {
	$p = get_page_by_path( $slug );
	if ( ! $p ) {
		$pid = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $titles['ru'],
			'post_name'    => $slug,
			'post_content' => '',
		) );
		echo "страница: $slug (id $pid)\n";
	} else {
		$pid = $p->ID;
		echo "страница: $slug уже есть (id $pid)\n";
	}
	update_post_meta( $pid, '_wp_page_template', $titles['tpl'] );
	if ( $pll_on ) {
		if ( function_exists( 'pll_get_post_language' ) && ! pll_get_post_language( $pid ) ) {
			pll_set_post_language( $pid, 'ru' );
		}
		$tr = function_exists( 'pll_get_post_translations' ) ? pll_get_post_translations( $pid ) : array();
		$tr_en = ( ! empty( $tr['en'] ) && get_post( $tr['en'] ) ) ? (int) $tr['en'] : 0;
		if ( ! $tr_en ) {
			$en_id = wp_insert_post( array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $titles['en'],
				'post_name'    => $slug,
				'post_content' => '',
			) );
			if ( $en_id && ! is_wp_error( $en_id ) ) {
				pll_set_post_language( $en_id, 'en' );
				update_post_meta( $en_id, '_wp_page_template', $titles['tpl'] );
				$tr['ru'] = $pid;
				$tr['en'] = $en_id;
				pll_save_post_translations( $tr );
				echo "страница EN: $slug (id $en_id)\n";
			}
		} else {
			pll_set_post_language( $tr_en, 'en' );
		}
	}
}

/* 6. Постоянные ссылки: только по флагу --permalinks; правила rewrites сбрасываем всегда */
if ( $set_perm ) {
	update_option( 'permalink_structure', '/%postname%/' );
	echo "постоянные ссылки: /%postname%/\n";
} else {
	echo "постоянные ссылки: не меняем (сейчас «" . get_option( 'permalink_structure' ) . "»)\n";
}
flush_rewrite_rules();

echo "готово\n";
