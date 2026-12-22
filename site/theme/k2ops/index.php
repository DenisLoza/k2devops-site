<?php
/**
 * Обязательный fallback-шаблон WordPress: используется, когда ни один другой шаблон
 * (front-page.php, single-material.php, page-*.php, tag.php, 404.php) не подошёл.
 * Вёрстка — на классах нового дизайна (k2-guide-page / k2-page-head / k2-article).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

get_header();
?>
<main class="k2-guide-page k2-inner">
  <section class="k2-page-head">
    <p class="k2-guide-kicker"><?php echo esc_html( k2_pick( 'страница', 'page' ) ); ?></p>
    <h1 class="k2-page-title"><?php echo esc_html( wp_get_document_title() ); ?></h1>
  </section>

  <div class="k2-article">
<?php if ( have_posts() ) : ?>
<?php while ( have_posts() ) : the_post(); ?>
    <article <?php post_class(); ?>>
      <h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
<?php if ( is_singular() ) : ?>
      <?php the_content(); ?>
<?php else : ?>
      <?php the_excerpt(); ?>
<?php endif; ?>
    </article>
<?php endwhile; ?>
<?php else : ?>
    <p><?php echo esc_html( k2_pick( 'Здесь пока ничего нет.', 'Nothing here yet.' ) ); ?></p>
<?php endif; ?>
  </div>
</main>
<?php
get_footer();
