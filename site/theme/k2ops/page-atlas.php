<?php
/**
 * Template Name: Атлас (страница раздела K2DevOps)
 */
/**
 * Страница «Атлас» (/atlas/): группы по этапам, только ранбуки (k2_kind = atlas).
 * Шаблон страницы: WordPress сам подхватывает page-atlas.php для страницы со slug «atlas».
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

get_header();

$k2_subs   = ( 'en' === k2_lang() ) ? array( 0 => 'server, access, security', 1 => 'fundamentals' ) : array( 0 => 'сервер, доступ, безопасность', 1 => 'фундамент' );
$k2_data   = k2_data();
$k2_by     = k2_materials_by_stage();
?>
<main class="k2-guide-page k2-inner">
  <section class="k2-page-head">
    <p class="k2-guide-kicker"><?php echo esc_html( k2_pick( 'ранбуки по этапам', 'runbooks by stage' ) ); ?></p>
    <h1 class="k2-page-title"><?php echo esc_html( k2_t( 'Атлас' ) ); ?></h1>
    <p class="k2-guide-lede"><?php echo esc_html( k2_pick( 'Проверенные маршруты: команды, порядок шагов, что считаем результатом. Начните с раздела «Start» — он отвечает на первые вопросы: как зайти на сервер и как не отдать его злоумышленнику. Дальше — по этапам.', 'Verified routes: commands, step order, definition of done. Start with the «Start» stage — it answers the first questions: how to log in to a server and how not to hand it over to an attacker. Then go stage by stage.' ) ); ?></p>
    <p class="k2-atlas-legend"><?php echo k2_pick( '<b>Уровень:</b> <em>новичку</em> — можно с нуля, опыт не нужен; <em>мидлу</em> — нужен базовый опыт.<br><span class="k2-atlas-ok"><b>Проверено ✓</b></span> — все шаги по этому руководству выполнены вручную, результат сошёлся.', '<b>Level:</b> <em>beginner</em> — no experience needed; <em>mid-level</em> — basic experience required.<br><span class="k2-atlas-ok"><b>Verified ✓</b></span> — all steps in this guide were performed manually and the result matched.' ); ?></p>
  </section>

  <div class="k2-atlas">
<?php foreach ( $k2_by as $stage => $items ) : ?>
<?php
	$atlas = array_values( array_filter( $items, function ( $it ) { return 'atlas' === $it['kind']; } ) );
	if ( ! $atlas ) { continue; }
	$st  = isset( $k2_data['stages'][ $stage ] ) ? $k2_data['stages'][ $stage ] : null;
	$num = $st ? $st['num'] : sprintf( '%02d', $stage );
	$nm  = $st ? $st['name'] : '';
	$sub = isset( $k2_subs[ $stage ] ) ? $k2_subs[ $stage ] : '';
?>
    <article class="k2-atlas-group">
      <h2 class="k2-atlas-stage"><span class="k2-atlas-num"><?php echo esc_html( $num ); ?></span> <?php echo esc_html( $nm ); ?><?php if ( $sub ) : ?> <span class="k2-atlas-sub"><?php echo esc_html( $sub ); ?></span><?php endif; ?></h2>
      <ul class="k2-atlas-list">
<?php foreach ( $atlas as $it ) : ?>
<?php
	$lv = get_post_meta( $it['id'], 'k2_level', true );
	$vf = get_post_meta( $it['id'], 'k2_verified', true );
	$lab = k2_t( $lv );
	if ( $vf && 'новичку' !== $lv ) { $lab = k2_t( $lv ) . ' · ' . k2_t( 'проверено ✓' ); }
?>
        <li><a class="k2-atlas-link" href="<?php echo esc_url( $it['url'] ); ?>"><?php echo esc_html( $it['code'] . ' — ' . $it['title'] ); ?><span><?php echo esc_html( $lab ); ?></span></a></li>
<?php endforeach; ?>
      </ul>
    </article>
<?php endforeach; ?>
  </div>
</main>
<?php
get_footer();
