<?php
/**
 * Страница тега (/tag/<slug>/): подборка материалов по тегу + чипсы всех тегов.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

get_header();
$k2_term = get_queried_object();
$k2_slug = $k2_term ? $k2_term->slug : '';
$k2_name = ( $k2_term && $k2_term->description ) ? $k2_term->description : k2_pick( 'Материалы K2DevOps по теме #' . ( $k2_term ? $k2_term->name : '' ), 'K2DevOps materials on #' . ( $k2_term ? $k2_term->name : '' ) );
$k2_tname = $k2_term ? $k2_term->name : $k2_slug;
$k2_q    = new WP_Query( array(
	'post_type'      => 'material',
	'posts_per_page' => -1,
	'meta_key'       => 'k2_code',
	'orderby'        => 'meta_value',
	'order'          => 'ASC',
	'tag'            => $k2_slug,
	'lang'           => k2_lang(),
) );
$k2_all  = get_terms( array( 'taxonomy' => 'post_tag', 'hide_empty' => false ) );
?>
<main class="k2-guide-page k2-inner">
  <section class="k2-page-head">
    <p class="k2-guide-kicker"><?php echo esc_html( k2_pick( 'подборка по тегу', 'posts by tag' ) ); ?></p>
    <h1 class="k2-page-title">#<?php echo esc_html( $k2_tname ); ?></h1>
    <p class="k2-guide-lede"><?php echo esc_html( $k2_name ); ?></p>
  </section>

  <div class="k2-atlas">
    <article class="k2-atlas-group">
      <h2 class="k2-atlas-stage"><?php echo esc_html( k2_pick( 'Материалы по теме', 'Materials on this topic' ) ); ?> <span class="k2-atlas-sub"><?php echo esc_html( $k2_q->post_count ); ?></span></h2>
<?php if ( $k2_q->have_posts() ) : ?>
      <ul class="k2-atlas-list">
<?php while ( $k2_q->have_posts() ) : $k2_q->the_post(); ?>
<?php
	$k2_id   = get_the_ID();
	$k2_code = get_post_meta( $k2_id, 'k2_code', true );
	$k2_kind = get_post_meta( $k2_id, 'k2_kind', true );
	$k2_t    = wp_get_post_terms( $k2_id, 'k2_stage' );
	$k2_st   = ( ! is_wp_error( $k2_t ) && ! empty( $k2_t ) ) ? (int) substr( $k2_t[0]->slug, 0, 2 ) : 0;
	$k2_type = k2_pick( ( 'journal' === $k2_kind ) ? 'журнал' : 'ранбук', ( 'journal' === $k2_kind ) ? 'log entry' : 'runbook' );
?>
        <li><a class="k2-atlas-link" href="<?php the_permalink(); ?>"><?php echo esc_html( $k2_code . ' — ' . get_the_title() ); ?><span><?php echo esc_html( $k2_type . ' · ' . sprintf( '%02d', $k2_st ) . ' ' . k2_stage_name( $k2_st ) ); ?></span></a></li>
<?php endwhile; wp_reset_postdata(); ?>
      </ul>
<?php else : ?>
      <?php echo esc_html( k2_pick( 'По теме «' . $k2_tname . '» материалов пока нет — записи и ранбуки появятся по мере продвижения по орбите. Пока можно посмотреть', 'No materials on «' . $k2_tname . '» yet — entries and runbooks will appear as the path goes on. Meanwhile you can browse' ) ); ?> <a href="<?php echo esc_url( k2_page_url( 'atlas' ) ); ?>"><?php echo esc_html( k2_t( 'Атлас' ) ); ?></a> <?php echo esc_html( k2_pick( 'и', 'and' ) ); ?> <a href="<?php echo esc_url( k2_page_url( 'journal' ) ); ?>"><?php echo esc_html( k2_t( 'Бортовой журнал' ) ); ?></a>.</p>
<?php endif; ?>
    </article>
  </div>

  <nav class="k2-rubrics k2-tag-all" aria-label="<?php echo esc_attr( k2_pick( 'все теги', 'all tags' ) ); ?>">
<?php foreach ( $k2_all as $t ) : ?>
    <a class="k2-rubic<?php echo ( $t->slug === $k2_slug ) ? ' is-active' : ''; ?>" href="<?php echo esc_url( get_term_link( $t ) ); ?>">#<?php echo esc_html( $t->slug ); ?></a>
<?php endforeach; ?>
  </nav>
</main>
<?php
get_footer();
