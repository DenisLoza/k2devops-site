<?php
/**
 * k2-cover-local.php — локальный WP: привязать обложку к материалу <code> (RU и EN).
 * Запуск: php tools/k2-cover-local.php <code> [<rel-в-uploads, по умолчанию Y/m>]
 * Файлы k2-<code>-cover.png и k2-<code>-cover-480.webp уже лежат в uploads (кладёт k2-cover-local.sh).
 *
 * Записи ищутся по k2_code (а не по ID) и различаются по языку Polylang.
 */
if ( ! defined( 'ABSPATH' ) ) { define( 'WP_USE_THEMES', false ); }
require '/var/www/html/wp-load.php';

$code = isset( $argv[1] ) ? trim( $argv[1] ) : '';
if ( '' === $code ) { fwrite( STDERR, "нужен код материала: php k2-cover-local.php 00-001\n" ); exit( 1 ); }
$rel_dir = isset( $argv[2] ) ? trim( $argv[2], '/' ) : date( 'Y/m' );

$updir = wp_upload_dir();
$png_rel = $rel_dir . '/k2-' . $code . '-cover.png';
$web_rel = $rel_dir . '/k2-' . $code . '-cover-480.webp';
$file    = $updir['basedir'] . '/' . $png_rel;
if ( ! file_exists( $file ) ) { fwrite( STDERR, "нет файла: {$file}\n" ); exit( 1 ); }

// все материалы с этим кодом на обоих языках
$posts = get_posts( array(
	'post_type'      => 'material',
	'post_status'    => 'any',
	'posts_per_page' => -1,
	'lang'           => '',
	'meta_key'       => 'k2_code',
	'meta_value'     => $code,
) );
if ( ! $posts ) { fwrite( STDERR, "не найдено материалов с k2_code={$code}\n" ); exit( 1 ); }

// вложение ищем по _wp_attached_file, если нет — создаём запись в медиатеке
$found = get_posts( array(
	'post_type'      => 'attachment',
	'post_status'    => 'inherit',
	'posts_per_page' => 1,
	'lang'           => '',
	'meta_key'       => '_wp_attached_file',
	'meta_value'     => $png_rel,
) );
if ( $found ) {
	$att_id = $found[0]->ID;
	echo "вложение уже есть: ID {$att_id}\n";
} else {
	$att_id = wp_insert_attachment( array(
		'post_title'     => $code . ' · обложка',
		'post_name'      => 'k2-' . $code . '-cover',
		'post_mime_type' => 'image/png',
		'post_status'    => 'inherit',
	), $file, 0, true );
	if ( is_wp_error( $att_id ) ) {
		fwrite( STDERR, 'ошибка вложения: ' . $att_id->get_error_message() . "\n" );
		exit( 1 );
	}
	update_post_meta( $att_id, '_wp_attached_file', $png_rel );
	wp_update_attachment_metadata( $att_id, array( 'width' => 1280, 'height' => 720, 'file' => $png_rel ) );
	echo "вложение создано: ID {$att_id}\n";
}

// alt не задаём: шаблон подставит get_the_title() — он переведён у каждой языковой записи
$captions = array(
	'06-001' => array(
		'ru' => 'Слева — живая база WordPress, в центре — снимок, справа — восстановленная копия: поток восстановления идёт из снимка в новую базу.',
		'en' => 'Left — the live WordPress database, center — the snapshot, right — the restored copy: the restore stream flows from the snapshot into the new database.',
	),
	'00-001' => array(
		'ru' => 'Слева — сервер с приоткрытой дверью, в центре — ключ вместо пароля, справа — файрвол: три шага, которые закрывают сервер в первые полчаса.',
		'en' => 'Left — the server with its door ajar, center — a key instead of a password, right — the firewall: three steps that close the server in the first half hour.',
	),
);
$cap = isset( $captions[ $code ] ) ? $captions[ $code ] : array( 'ru' => '', 'en' => '' );

// мини-обложка 480×270 (webp) для карточки журнала — файл кладёт k2-cover-local.sh
$thumb_url = '';
if ( file_exists( $updir['basedir'] . '/' . $web_rel ) ) {
	$thumb_url = $updir['baseurl'] . '/' . $web_rel;
} else {
	echo "мини-обложки нет ({$web_rel}) — карточка останется с Orby\n";
}

foreach ( $posts as $p ) {
	$lang = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $p->ID ) : 'ru';
	$lang = ( 'en' === $lang ) ? 'en' : 'ru';
	update_post_meta( $p->ID, 'k2_cover', $att_id );
	update_post_meta( $p->ID, 'k2_cover_caption', $cap[ $lang ] );
	if ( $thumb_url ) { update_post_meta( $p->ID, 'k2_cover_thumb', $thumb_url ); }
	echo "post {$p->ID} ({$lang}): k2_cover={$att_id}" . ( $thumb_url ? ' thumb=да' : '' ) . "\n";
}

echo "готово\n";
