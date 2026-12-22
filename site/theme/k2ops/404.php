<?php
/**
 * 404 — «страница не найдена».
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
get_header();
?>
<main class="k2-guide-page k2-inner">
  <section class="k2-page-head">
    <p class="k2-guide-kicker"><?php echo esc_html( k2_pick( 'ошибка 404', 'error 404' ) ); ?></p>
    <h1 class="k2-page-title"><?php echo esc_html( k2_pick( 'Такой страницы нет', 'This page does not exist' ) ); ?></h1>
    <p class="k2-guide-lede"><?php echo esc_html( k2_pick( 'Возможно, она переехала или ещё не написана. Начните с', 'It may have moved or is not written yet. Start with' ) ); ?> <a href="<?php echo esc_url( k2_home_url() ); ?>"><?php echo esc_html( k2_pick( 'орбиты', 'the orbit' ) ); ?></a> <?php echo esc_html( k2_pick( 'или загляните в', 'or check out the' ) ); ?> <a href="<?php echo esc_url( k2_page_url( 'atlas' ) ); ?>"><?php echo esc_html( k2_t( 'Атлас' ) ); ?></a>.</p>
  </section>
</main>
<?php
get_footer();
