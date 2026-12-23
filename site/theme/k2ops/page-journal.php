<?php
/**
 * Template Name: Бортовой журнал (страница раздела K2DevOps)
 */
/**
 * Страница «Бортовой журнал» (/journal/): карточки записей (k2_kind = journal).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

get_header();
$k2_by = k2_materials_by_stage();
$journ = array();
foreach ( $k2_by as $items ) {
	foreach ( $items as $it ) {
		if ( 'journal' === $it['kind'] ) { $journ[] = $it; }
	}
}
?>
<main class="k2-guide-page k2-inner">
  <section class="k2-page-head">
    <p class="k2-guide-kicker"><?php echo esc_html( k2_pick( 'истории с места событий', 'stories from the field' ) ); ?></p>
    <h1 class="k2-page-title"><?php echo esc_html( k2_t( 'Бортовой журнал' ) ); ?></h1>
    <p class="k2-guide-lede"><?php echo esc_html( k2_pick( 'Бортовой журнал — то, что реально произошло вне теории: ошибки, находки и решения, которые не планировались. Записи с места событий — с командами, выводом и результатом.', 'The ship\'s log — what actually happened outside of theory: mistakes, discoveries and unplanned fixes. Field entries with commands, output and results.' ) ); ?></p>
  </section>

  <section class="k2-journal k2-journal-list" aria-label="<?php echo esc_attr( k2_t( 'записи' ) ); ?>">
    <div class="k2-journal-grid">
<?php foreach ( $journ as $it ) : ?>
<?php $k2_rub = k2_rubric( isset( $it['rubric'] ) ? $it['rubric'] : '' ); ?>
      <a class="k2-jcard" href="<?php echo esc_url( $it['url'] ); ?>">
<?php $k2_thumb = get_post_meta( $it['id'], 'k2_cover_thumb', true ); ?>
<?php if ( $k2_thumb ) : ?>
        <span class="k2-jcard-thumb">
          <img class="k2-jcard-thumb-img" src="<?php echo esc_url( $k2_thumb ); ?>" alt="" width="480" height="270" loading="lazy" decoding="async">
          <img class="k2-jcard-badge" src="<?php echo esc_url( get_theme_file_uri( 'assets/img/' . ( $k2_rub ? $k2_rub['img'] : 'orby-success-192.webp' ) ) ); ?>" alt="" width="34" height="34" loading="lazy">
        </span>
<?php else : ?>
        <img class="k2-jcard-img" src="<?php echo esc_url( get_theme_file_uri( 'assets/img/' . ( $k2_rub ? $k2_rub['img'] : 'orby-success-192.webp' ) ) ); ?>" alt="Orby" width="68" height="68" loading="lazy">
<?php endif; ?>
        <span class="k2-jcard-tag<?php echo $k2_rub ? ' ' . esc_attr( $k2_rub['cls'] ) : ''; ?>"><?php echo esc_html( $it['code'] . ' · ' . k2_t( 'Запись журнала' ) . ( $k2_rub ? ' · ' . $k2_rub['title'] : '' ) ); ?></span>
        <span class="k2-jcard-name"><?php echo esc_html( $it['title'] ); ?></span>
        <span class="k2-jcard-text"><?php echo esc_html( get_post_meta( $it['id'], 'k2_lede', true ) ); ?></span>
      </a>
<?php endforeach; ?>
    </div>
  </section>
</main>
<?php
get_footer();
