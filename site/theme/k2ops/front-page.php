<?php
/**
 * Главная: орбита-переключатель этапов, панели, Orby, журнал, CTA.
 * Вёрстка лежит в inc/front-page.html (перенесена из макета D5), ссылки
 * переписываются на реальные адреса WP через k2_fix_links().
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

get_header();

$k2_file = ( 'en' === k2_lang() && file_exists( get_stylesheet_directory() . '/inc/front-page-en.html' ) ) ? '/inc/front-page-en.html' : '/inc/front-page.html';
$html = file_get_contents( get_stylesheet_directory() . $k2_file );
$html = str_replace( '{{IMG}}', esc_url( get_theme_file_uri( 'assets/img/' ) ), $html );
echo k2_fix_links( $html );

get_footer();
