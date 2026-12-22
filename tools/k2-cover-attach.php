<?php
/**
 * k2-cover-attach.php — VPS: положить обложку материала в uploads и привязать к RU/EN записям.
 * Запуск: php k2-cover-attach.php <путь-к-wp-load.php> <папка-с-файлами-обложки> <код>
 *   папка: files/cover/ (k2-<код>-cover.png + k2-<код>-cover-480.webp)
 * Ничего не удаляет; повторный запуск безопасен (ищет вложение по _wp_attached_file).
 */
if ( PHP_SAPI !== 'cli' ) { exit( 1 ); }

$wp_load   = isset( $argv[1] ) ? $argv[1] : '';
$cover_dir = isset( $argv[2] ) ? rtrim( $argv[2], '/' ) : '';
$code      = isset( $argv[3] ) ? trim( $argv[3] ) : '';
if ( ! $wp_load || ! file_exists( $wp_load ) ) {
	fwrite( STDERR, "нужен путь к wp-load.php: php k2-cover-attach.php /var/www/…/wp-load.php files/cover 00-001\n" );
	exit( 1 );
}
if ( ! $cover_dir || ! is_dir( $cover_dir ) ) {
	fwrite( STDERR, "нет папки с файлами обложки: {$cover_dir}\n" );
	exit( 1 );
}
if ( '' === $code ) {
	fwrite( STDERR, "нужен код материала: php k2-cover-attach.php <wp-load> <cover-dir> 00-001\n" );
	exit( 1 );
}
require $wp_load;

$rel = date( 'Y/m' );
$png = 'k2-' . $code . '-cover.png';
$web = 'k2-' . $code . '-cover-480.webp';

$updir = wp_upload_dir();
$dest  = rtrim( $updir['basedir'], '/' ) . '/' . $rel;
if ( ! is_dir( $dest ) ) { wp_mkdir_p( $dest ); }

foreach ( array( $png, $web ) as $f ) {
	$src = $cover_dir . '/' . $f;
	$dst = $dest . '/' . $f;
	if ( ! file_exists( $src ) ) { fwrite( STDERR, "в пакете нет файла: {$src}\n" ); exit( 1 ); }
	if ( ! file_exists( $dst ) || md5_file( $src ) !== md5_file( $dst ) ) {
		if ( ! copy( $src, $dst ) ) { fwrite( STDERR, "не удалось скопировать {$src} → {$dst}\n" ); exit( 1 ); }
		@chmod( $dst, 0644 );
	}
	@chown( $dst, 'www-data' );
	echo "файл: {$rel}/{$f}\n";
}

$png_rel = $rel . '/' . $png;
$found   = get_posts( array(
	'post_type'      => 'attachment',
	'post_status'    => 'inherit',
	'posts_per_page' => 1,
	'lang'           => '',
	'meta_key'       => '_wp_attached_file',
	'meta_value'     => $png_rel,
) );
if ( $found ) {
	$att_id = $found[0]->ID;
	echo "вложение уже есть: #{$att_id}\n";
} else {
	$att_id = wp_insert_attachment( array(
		'post_title'     => $code . ' · обложка',
		'post_name'      => 'k2-' . $code . '-cover',
		'post_mime_type' => 'image/png',
		'post_status'    => 'inherit',
	), $dest . '/' . $png, 0, true );
	if ( is_wp_error( $att_id ) ) { fwrite( STDERR, 'ошибка вложения: ' . $att_id->get_error_message() . "\n" ); exit( 1 ); }
	update_post_meta( $att_id, '_wp_attached_file', $png_rel );
	wp_update_attachment_metadata( $att_id, array( 'width' => 1280, 'height' => 720, 'file' => $png_rel ) );
	echo "вложение создано: #{$att_id}\n";
}

$posts = get_posts( array(
	'post_type'      => 'material',
	'post_status'    => 'any',
	'posts_per_page' => -1,
	'lang'           => '',
	'meta_key'       => 'k2_code',
	'meta_value'     => $code,
) );
if ( ! $posts ) { fwrite( STDERR, "не найдено материалов с k2_code={$code}\n" ); exit( 1 ); }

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

$thumb_url = rtrim( $updir['baseurl'], '/' ) . '/' . $rel . '/' . $web;

foreach ( $posts as $p ) {
	$lang = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $p->ID ) : 'ru';
	$lang = ( 'en' === $lang ) ? 'en' : 'ru';
	update_post_meta( $p->ID, 'k2_cover', $att_id );
	update_post_meta( $p->ID, 'k2_cover_caption', $cap[ $lang ] );
	update_post_meta( $p->ID, 'k2_cover_thumb', $thumb_url );
	echo "post #{$p->ID} ({$lang}): k2_cover={$att_id}, thumb=да\n";
}

echo "готово\n";
