<?php
/**
 * Шапка сайта: <head>, меню, бургер, мобильное меню.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

$k2_nav = array(
	array( 'key' => 'home',    'url' => k2_home_url(),          'label' => k2_t( 'Орбита' ) ),
	array( 'key' => 'journal', 'url' => k2_page_url( 'journal' ), 'label' => k2_t( 'Бортовой журнал' ) ),
	array( 'key' => 'atlas',   'url' => k2_page_url( 'atlas' ),   'label' => k2_t( 'Атлас' ) ),
	array( 'key' => 'mission', 'url' => k2_page_url( 'mission' ), 'label' => k2_t( 'Миссия' ) ),
);

$k2_cur = 'home';
if ( is_page( 'journal' ) ) {
	$k2_cur = 'journal';
} elseif ( is_page( 'atlas' ) ) {
	$k2_cur = 'atlas';
} elseif ( is_page( 'mission' ) ) {
	$k2_cur = 'mission';
} elseif ( is_singular( 'material' ) ) {
	$k2_cur = ( 'journal' === get_post_meta( get_the_ID(), 'k2_kind', true ) ) ? 'journal' : 'atlas';
} elseif ( is_tag() ) {
	$k2_cur = '';
}

$k2_langs = function_exists( 'pll_the_languages' ) ? pll_the_languages( array( 'raw' => true ) ) : array();
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/svg+xml" href="<?php echo esc_url( get_theme_file_uri( 'assets/img/k2ops-orby-mark.svg' ) ); ?>">
<link rel="apple-touch-icon" href="<?php echo esc_url( get_theme_file_uri( 'assets/img/apple-touch-icon-180.png' ) ); ?>">
<?php wp_head(); ?>
</head>
<body <?php body_class( 'k2-body' ); ?>>
<?php wp_body_open(); ?>

<header class="k2-header">
  <div class="k2-header-inner">
    <a class="k2-brand" href="<?php echo esc_url( k2_home_url() ); ?>"><img class="k2-brand-logo" src="<?php echo esc_url( get_theme_file_uri( 'assets/img/k2ops-orby-mark.svg' ) ); ?>" alt="K2DevOps" width="38" height="38"><b class="k2-brand-name">K2<i class="k2-brand-accent">DevOps</i></b></a>
    <nav class="k2-nav" aria-label="<?php echo esc_attr( k2_t( 'Основное меню' ) ); ?>">
<?php foreach ( $k2_nav as $item ) : ?>
      <a class="k2-nav-link<?php echo ( $item['key'] === $k2_cur ) ? ' k2-nav-link-current' : ''; ?>" href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['label'] ); ?></a>
<?php endforeach; ?>
    </nav>
<?php if ( $k2_langs ) : ?>
    <div class="k2-lang" aria-label="<?php echo esc_attr( k2_t( 'Язык' ) ); ?>">
<?php foreach ( $k2_langs as $l ) : ?>
      <a class="k2-lang-link<?php echo ! empty( $l['current_lang'] ) ? ' is-active' : ''; ?>" href="<?php echo esc_url( $l['url'] ); ?>" hreflang="<?php echo esc_attr( $l['slug'] ); ?>"><?php echo esc_html( strtoupper( $l['slug'] ) ); ?></a>
<?php endforeach; ?>
    </div>
<?php endif; ?>
    <button class="k2-burger" id="k2-burger" type="button" aria-label="<?php echo esc_attr( k2_t( 'меню' ) ); ?>" aria-expanded="false" aria-controls="k2-mobile-nav"><span class="k2-burger-line"></span></button>
  </div>

  <div class="k2-mobile-nav" id="k2-mobile-nav">
<?php foreach ( $k2_nav as $item ) : ?>
    <a class="k2-mobile-nav-link" href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['label'] ); ?></a>
<?php endforeach; ?>
<?php if ( $k2_langs ) : ?>
    <div class="k2-lang k2-lang-mobile" aria-label="<?php echo esc_attr( k2_t( 'Язык' ) ); ?>">
<?php foreach ( $k2_langs as $l ) : ?>
      <a class="k2-lang-link<?php echo ! empty( $l['current_lang'] ) ? ' is-active' : ''; ?>" href="<?php echo esc_url( $l['url'] ); ?>" hreflang="<?php echo esc_attr( $l['slug'] ); ?>"><?php echo esc_html( strtoupper( $l['slug'] ) ); ?></a>
<?php endforeach; ?>
    </div>
<?php endif; ?>
  </div>
</header>
