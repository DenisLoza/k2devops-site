<?php
/**
 * k2-remote.php — служебные операции на сервере (VPS), где НЕТ wp-cli.
 * Запускается по ssh:  php k2-remote.php <путь-к-wp-load.php> <команда> [аргумент]
 *
 * Команды (ничего не удаляют):
 *   info           — версия WP, адрес, постоянные ссылки, активная тема, активные плагины
 *   backup         — дамп БД (mysqldump, --single-transaction) → ~/k2-backups/db-<дата>.sql.gz
 *   theme-backup   — tar текущей темы k2ops → ~/k2-backups/theme-<дата>.tar.gz
 *   activate <t>   — переключить активную тему (например: activate k2ops)
 */

if ( PHP_SAPI !== 'cli' ) { exit( 1 ); }

$wp_load = isset( $argv[1] ) ? $argv[1] : '';
$cmd     = isset( $argv[2] ) ? $argv[2] : 'info';
$arg     = isset( $argv[3] ) ? $argv[3] : '';

if ( ! $wp_load || ! file_exists( $wp_load ) ) {
	fwrite( STDERR, "нужен путь к wp-load.php: php k2-remote.php /var/www/…/wp-load.php info\n" );
	exit( 1 );
}
require $wp_load;

$root = dirname( $wp_load );

function k2_out( $k, $v ) { printf( "%-22s %s\n", $k . ':', $v ); }

if ( 'info' === $cmd ) {
	k2_out( 'WP', get_bloginfo( 'version' ) );
	k2_out( 'home', get_option( 'home' ) );
	k2_out( 'siteurl', get_option( 'siteurl' ) );
	k2_out( 'permalinks', get_option( 'permalink_structure' ) ?: '(по умолчанию — ?p=ID)' );
	k2_out( 'тема (active)', get_option( 'stylesheet' ) . ( get_option( 'template' ) !== get_option( 'stylesheet' ) ? ' (дочерняя к ' . get_option( 'template' ) . ')' : '' ) );
	k2_out( 'WP root', $root );
	$pl = get_option( 'active_plugins' );
	k2_out( 'плагины', $pl ? implode( ', ', $pl ) : '(нет)' );
	$c = wp_count_posts( 'material' );
	k2_out( 'материалов', isset( $c->publish ) ? (string) $c->publish : '0 (CPT не зарегистрирован или пусто)' );
	exit( 0 );
}

if ( 'backup' === $cmd ) {
	$home = getenv( 'HOME' );
	$dir  = rtrim( $home, '/' ) . '/k2-backups';
	if ( ! is_dir( $dir ) ) { @mkdir( $dir, 0755, true ); }
	$file = $dir . '/db-' . date( 'Y-m-d-Hi' ) . '.sql.gz';

	// временный конфиг для mysqldump (пароль не светится в ps)
	$cnf = tempnam( sys_get_temp_dir(), 'k2my' );
	$db_host = defined( 'DB_HOST' ) ? DB_HOST : 'localhost';
	$host = $db_host; $port = '';
	if ( false !== strpos( $db_host, ':' ) ) { list( $host, $port ) = explode( ':', $db_host, 2 ); }
	$conf  = "[client]\nuser=" . DB_USER . "\npassword=" . DB_PASSWORD . "\nhost=" . $host . "\n";
	if ( $port ) { $conf .= "port=" . $port . "\n"; }
	file_put_contents( $cnf, $conf );
	@chmod( $cnf, 0600 );

	$cmdline = 'mysqldump --defaults-extra-file=' . escapeshellarg( $cnf )
		. ' --single-transaction --quick --add-drop-table ' . escapeshellarg( DB_NAME )
		. ' | gzip > ' . escapeshellarg( $file ) . ' 2>/tmp/k2-backup-err.txt';
	exec( 'bash -o pipefail -c ' . escapeshellarg( $cmdline ), $o, $rc );
	@unlink( $cnf );
	if ( 0 !== $rc || ! is_file( $file ) || filesize( $file ) < 1000 ) {
		fwrite( STDERR, "бэкап не удался (rc=$rc): " . @file_get_contents( '/tmp/k2-backup-err.txt' ) . "\n" );
		exit( 1 );
	}
	echo "бэкап БД: $file (" . round( filesize( $file ) / 1024 ) . " КБ)\n";
	exit( 0 );
}

if ( 'theme-backup' === $cmd ) {
	$home = getenv( 'HOME' );
	$dir  = rtrim( $home, '/' ) . '/k2-backups';
	if ( ! is_dir( $dir ) ) { @mkdir( $dir, 0755, true ); }
	$themes = $root . '/wp-content/themes';
	$file   = $dir . '/theme-' . date( 'Y-m-d-Hi' ) . '.tar.gz';
	$out    = array(); $rc = 0;
	exec( 'tar -czf ' . escapeshellarg( $file ) . ' -C ' . escapeshellarg( $themes ) . ' ' . escapeshellarg( get_option( 'stylesheet' ) ) . ' 2>&1', $out, $rc );
	if ( 0 !== $rc ) { fwrite( STDERR, "не удалось сохранить тему: " . implode( ' ', $out ) . "\n" ); exit( 1 ); }
	echo "бэкап темы (" . get_option( 'stylesheet' ) . "): $file (" . round( filesize( $file ) / 1024 ) . " КБ)\n";
	exit( 0 );
}

if ( 'activate' === $cmd ) {
	if ( '' === $arg ) { fwrite( STDERR, "нужно имя темы: activate k2ops\n" ); exit( 1 ); }
	$theme = wp_get_theme( $arg );
	if ( ! $theme->exists() ) { fwrite( STDERR, "темы «$arg» нет в " . $root . "/wp-content/themes\n" ); exit( 1 ); }
	$old = get_option( 'stylesheet' );
	switch_theme( $arg );
	echo "тема: $old → " . get_option( 'stylesheet' ) . "\n";
	exit( 0 );
}


if ( 'materials' === $cmd ) {
	/* диагностика: материалы и страницы с языками */
	$lang_of = function ( $id ) { return function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $id ) : '-'; };
	$ps = get_posts( array( 'post_type' => 'material', 'posts_per_page' => -1, 'post_status' => 'any', 'orderby' => 'ID', 'order' => 'ASC', 'lang' => '' ) );
	echo "материалов: " . count( $ps ) . "\n";
	foreach ( $ps as $p ) {
		printf( "  #%d %-14s lang=%-3s code=%-7s %s\n", $p->ID, $p->post_name, $lang_of( $p->ID ), get_post_meta( $p->ID, 'k2_code', true ), mb_substr( $p->post_title, 0, 40 ) );
	}
	$pg = get_posts( array( 'post_type' => 'page', 'posts_per_page' => -1, 'post_status' => 'any', 'orderby' => 'ID', 'order' => 'ASC', 'lang' => '' ) );
	echo "страницы:\n";
	foreach ( $pg as $p ) {
		printf( "  #%d %-14s lang=%-3s %s\n", $p->ID, $p->post_name, $lang_of( $p->ID ), mb_substr( $p->post_title, 0, 40 ) );
	}
	exit( 0 );
}

fwrite( STDERR, "неизвестная команда: $cmd\n" );
exit( 1 );
