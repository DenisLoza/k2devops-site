<?php
/**
 * Статья: и ранбук Атласа (k2_kind = atlas), и запись Бортового журнала (journal).
 * Шапка-паспорт, крошки, хлебные крошки — по типу.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

get_header();

while ( have_posts() ) :
	the_post();

	$k2_id     = get_the_ID();
	$k2_code   = get_post_meta( $k2_id, 'k2_code', true );
	$k2_kind   = get_post_meta( $k2_id, 'k2_kind', true );
	$k2_lede   = get_post_meta( $k2_id, 'k2_lede', true );
	$k2_terms  = wp_get_post_terms( $k2_id, 'k2_stage' );
	$k2_stage  = ( ! is_wp_error( $k2_terms ) && ! empty( $k2_terms ) ) ? (int) substr( $k2_terms[0]->slug, 0, 2 ) : 0;
	$k2_sname  = k2_stage_name( $k2_stage );
	$k2_journ  = ( 'journal' === $k2_kind );
	$k2_sec    = $k2_journ ? k2_t( 'Бортовой журнал' ) : k2_t( 'Атлас' );
	$k2_securl = $k2_journ ? k2_page_url( 'journal' ) : k2_page_url( 'atlas' );
	$k2_rub    = ( $k2_journ && function_exists( 'k2_rubric' ) ) ? k2_rubric( (string) get_post_meta( $k2_id, 'k2_rubric', true ) ) : null;
?>
<div class="k2-crumbs">
  <a class="k2-crumbs-link" href="<?php echo esc_url( k2_home_url() ); ?>"><?php echo esc_html( k2_t( 'Главная' ) ); ?></a><span class="k2-crumbs-separator">/</span><a class="k2-crumbs-link" href="<?php echo esc_url( $k2_securl ); ?>"><?php echo esc_html( $k2_sec ); ?></a><span class="k2-crumbs-separator">/</span><?php echo esc_html( $k2_code ); ?>
</div>

<main class="k2-main k2-article">
  <div class="k2-format" data-sec="1"><?php echo esc_html( $k2_sec . ' · ' . $k2_code . ' · ' . k2_t( 'этап' ) . ' ' . sprintf( '%02d', $k2_stage ) . ' ' . $k2_sname . ( $k2_rub ? ' · ' . $k2_rub['title'] : '' ) ); ?></div>
  <h1><?php echo esc_html( $k2_code ); ?> — <?php echo esc_html( get_the_title() ); ?></h1>
  <?php if ( $k2_lede ) : ?>
  <p class="k2-lede"><?php echo esc_html( $k2_lede ); ?></p>
  <?php endif; ?>
  <div class="k2-meta">
    <?php echo k2_meta_html( $k2_id ); ?>
  </div>
<?php $k2_cover = function_exists( 'k2_cover' ) ? k2_cover( $k2_id ) : null; ?>
<?php if ( $k2_cover ) : ?>
  <figure class="k2-article-cover">
    <img src="<?php echo esc_url( $k2_cover['url'] ); ?>" alt="<?php echo esc_attr( $k2_cover['alt'] ? $k2_cover['alt'] : get_the_title() ); ?>" width="<?php echo (int) $k2_cover['width']; ?>" height="<?php echo (int) $k2_cover['height']; ?>" loading="eager" decoding="async">
    <?php $k2_cap = get_post_meta( $k2_id, 'k2_cover_caption', true ); if ( $k2_cap ) : ?>
    <figcaption><?php echo esc_html( $k2_cap ); ?></figcaption>
    <?php endif; ?>
  </figure>
<?php endif; ?>
<?php
	echo k2_fix_links( get_the_content() );
	echo k2_tags_row( $k2_id );
?>
</main>
<?php
endwhile;

get_footer();
