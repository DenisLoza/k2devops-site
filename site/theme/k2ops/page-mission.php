<?php
/**
 * Template Name: Миссия (страница раздела K2DevOps)
 */
/**
 * Страница «Миссия» (/mission/): текст из inc/mission.html + ссылки через k2_fix_links().
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

get_header();
$k2_file = ( 'en' === k2_lang() && file_exists( get_stylesheet_directory() . '/inc/mission-en.html' ) ) ? '/inc/mission-en.html' : '/inc/mission.html';
$k2_html = file_get_contents( get_stylesheet_directory() . $k2_file );
$k2_html = str_replace( '{{THEME}}', trailingslashit( get_stylesheet_directory_uri() ), $k2_html );
echo k2_fix_links( $k2_html );
get_footer();
