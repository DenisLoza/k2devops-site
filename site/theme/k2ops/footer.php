<?php
/**
 * Подвал: 4 колонки + нижняя полоса. Открывается из всех шаблонов через get_footer().
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<footer class="k2-footer">
  <div class="k2-footer-inner">
    <div class="k2-footer-brand">
      <a class="k2-footer-logo" href="<?php echo esc_url( k2_home_url() ); ?>" aria-label="<?php echo esc_attr( k2_t( 'K2DevOps — на главную' ) ); ?>">
        <img src="<?php echo esc_url( get_theme_file_uri( 'assets/img/k2ops-orby-mark.svg' ) ); ?>" alt="" width="36" height="36">
        <b class="k2-footer-name">K2<i>DevOps</i></b>
      </a>
      <p class="k2-footer-tagline"><?php echo esc_html( k2_t( 'Маршрут инженера. Пишу о том, что проверил сам.' ) ); ?></p>
      <p class="k2-footer-note"><?php echo esc_html( k2_t( 'открытый путь: без регистрации и расписания' ) ); ?></p>
    </div>

    <nav class="k2-footer-col" aria-label="<?php echo esc_attr( k2_t( 'Разделы сайта' ) ); ?>">
      <h2 class="k2-footer-h"><?php echo esc_html( k2_t( 'Разделы' ) ); ?></h2>
      <ul class="k2-footer-list">
        <li><a href="<?php echo esc_url( k2_home_url() ); ?>"><?php echo esc_html( k2_t( 'Орбита' ) ); ?></a></li>
        <li><a href="<?php echo esc_url( k2_page_url( 'journal' ) ); ?>"><?php echo esc_html( k2_t( 'Бортовой журнал' ) ); ?></a></li>
        <li><a href="<?php echo esc_url( k2_page_url( 'atlas' ) ); ?>"><?php echo esc_html( k2_t( 'Атлас' ) ); ?></a></li>
        <li><a href="<?php echo esc_url( k2_page_url( 'mission' ) ); ?>"><?php echo esc_html( k2_t( 'Миссия' ) ); ?></a></li>
        <li><a href="<?php echo esc_url( home_url( '/tag/' ) ); ?>"><?php echo esc_html( k2_t( 'Теги' ) ); ?></a></li>
      </ul>
    </nav>

    <nav class="k2-footer-col" aria-label="<?php echo esc_attr( k2_t( 'Журнал' ) ); ?>">
      <h2 class="k2-footer-h"><?php echo esc_html( k2_t( 'В журнале' ) ); ?></h2>
      <ul class="k2-footer-list">
        <li><a href="<?php echo esc_url( k2_page_url( 'journal' ) ); ?>"><?php echo esc_html( k2_t( 'Все записи' ) ); ?></a></li>
      </ul>
    </nav>

    <nav class="k2-footer-col" aria-label="<?php echo esc_attr( k2_t( 'Связь и подписка' ) ); ?>">
      <h2 class="k2-footer-h"><?php echo esc_html( k2_t( 'Связь' ) ); ?></h2>
      <ul class="k2-footer-list">
        <li><a href="<?php echo esc_url( k2_home_url() . 'lenta/' ); ?>">RSS</a></li>
        <li><a href="https://t.me/k2devops_ai" target="_blank" rel="noopener">Telegram</a></li>
        <li><a href="https://github.com/DenisLoza" target="_blank" rel="noopener">GitHub</a></li>
      </ul>
    </nav>
  </div>

  <div class="k2-footer-bottom">
    <div class="k2-footer-bottom-inner">
      <span><?php echo esc_html( k2_t( '© 2026 K2DevOps · Denis Loza · «На страже галактики»' ) ); ?></span>
      <a class="k2-footer-top" href="#top"><?php echo esc_html( k2_t( 'Наверх ↑' ) ); ?></a>
    </div>
  </div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
