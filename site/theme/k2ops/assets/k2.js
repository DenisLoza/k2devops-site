/* ============================================================================
   K2DevOps · k2.js — единственный JS сайта.
   Секции: 1) мобильное меню · 2) «наверх»/логотип · 3) копирование кода ·
   4) орбита-переключатель этапов (главная) · 5) Orby спрашивает (главная) ·
   6) скролл-поле материалов этапа (главная) · 7) список Атласа (10 строк) ·
   8) страница тегов.
   Все блоки проверяют наличие своих элементов — на чужих страницах молча выходят.
   Подключается одним <script src="…/k2.js" defer>.
   ========================================================================== */


/* Подписи, которые JS ставит сам (кнопки/счётчики): язык берём из <html lang> (en-US → en). */
var K2_EN = ( ( document.documentElement.lang || '' ).toLowerCase().indexOf( 'en' ) === 0 );
var KT = {
    copy:       K2_EN ? 'Copy' : 'Копировать',
    copyTitle:  K2_EN ? 'Copy the commands from this block' : 'Скопировать команды из блока',
    copyAria:   K2_EN ? 'Copy commands' : 'Скопировать команды',
    copied:     K2_EN ? 'Copied ✓' : 'Скопировано ✓',
    copyFail:   K2_EN ? 'Copy failed' : 'Не вышло',
    clickCopy:  K2_EN ? 'Click to copy' : 'Нажми, чтобы скопировать',
    reset:      K2_EN ? 'reset' : 'сброс',
    resetTitle: K2_EN ? 'Forget which questions you marked as known' : 'Забыть, какие вопросы ты уже отметил как «знаю»',
    show:       K2_EN ? 'Show answer ↓' : 'Показать ответ ↓',
    hide:       K2_EN ? 'Hide ↑' : 'Скрыть ↑',
    journalEmpty: function ( n ) {
        return K2_EN ? 'No entries in the ship’s log for stage «' + n + '» yet.' : 'Для этапа «' + n + '» записей в бортовом журнале пока нет.';
    },
    fresh: function ( a, b ) {
        return K2_EN ? 'new for you: ' + a + ' of ' + b : 'новых для тебя: ' + a + ' из ' + b;
    }
};

/* --- 1. мобильное меню --- */
/* мобильное меню: сворачивает/разворачивает панель под шапкой.
   Работает независимо от переключателя этапов ниже. */
( function () {
    var btn  = document.getElementById( 'k2-burger' );
    var menu = document.getElementById( 'k2-mobile-nav' );
    if ( ! btn || ! menu ) return;

    btn.addEventListener( 'click', function () {
        var open = menu.classList.toggle( 'k2-mobile-nav-open' );
        btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
    } );
} )();

/* --- 2. «Наверх ↑» и логотип --- */
/* «Наверх ↑» и логотип: плавный подъём наверх; на своей странице логотип не перезагружает её
   (иначе мелькает fallback-шрифт — «K2DevOps» на миг меньше) */
( function () {
    Array.prototype.forEach.call( document.querySelectorAll( '.k2-footer-top' ), function ( a ) {
        a.addEventListener( 'click', function ( e ) {
            e.preventDefault();
            try { window.scrollTo( { top: 0, behavior: 'smooth' } ); }
            catch ( err ) { window.scrollTo( 0, 0 ); }
        } );
    } );
    Array.prototype.forEach.call( document.querySelectorAll( '.k2-brand' ), function ( a ) {
        a.addEventListener( 'click', function ( e ) {
            var href = ( a.getAttribute( 'href' ) || '' ).split( '/' ).pop();
            var cur = ( location.pathname.split( '/' ).pop() || 'index.html' );
            if ( href === cur ) {
                e.preventDefault();
                try { window.scrollTo( { top: 0, behavior: 'smooth' } ); }
                catch ( err ) { window.scrollTo( 0, 0 ); }
            }
        } );
    } );
} )();

/* --- 3. копирование кода (кнопка + инлайн-клик) --- */
/* Кнопка «Копировать» у каждого блока кода .k2-code */
( function () {
    Array.prototype.forEach.call( document.querySelectorAll( '.k2-code' ), function ( box ) {
        var langEl = box.querySelector( '.k2-code-lang' );
        var lang = langEl ? langEl.textContent.trim().toLowerCase() : '';
        if ( box.classList.contains( 'k2-code-example' ) || lang === 'text' || lang === 'пример' || lang === 'example' ) return;   /* пример/вывод — не код, кнопки нет */
        var bar = box.querySelector( '.k2-code-bar' ), pre = box.querySelector( '.k2-code-pre' );
        if ( ! bar || ! pre ) return;
        var btn = document.createElement( 'button' );
        btn.type = 'button';
        btn.className = 'k2-code-copy';
        btn.textContent = KT.copy;
        btn.title = KT.copyTitle;
        btn.setAttribute( 'aria-label', KT.copyAria );
        btn.addEventListener( 'click', function () {
            var text = pre.textContent;
            function ok() {
                btn.textContent = KT.copied;
                btn.classList.add( 'k2-code-copy-done' );
                setTimeout( function () { btn.textContent = KT.copy; btn.classList.remove( 'k2-code-copy-done' ); }, 1600 );
            }
            function fallback() {
                try {
                    var ta = document.createElement( 'textarea' );
                    ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
                    document.body.appendChild( ta ); ta.select();
                    document.execCommand( 'copy' ); ta.remove(); ok();
                } catch ( e ) { btn.textContent = KT.copyFail; }
            }
            if ( navigator.clipboard && navigator.clipboard.writeText ) {
                navigator.clipboard.writeText( text ).then( ok, fallback );
            } else fallback();
        } );
        bar.appendChild( btn );
    } );

    /* инлайн-код в статье (таблицы «Шаги», текст): клик — скопировать */
    Array.prototype.forEach.call( document.querySelectorAll( '.k2-article code' ), function ( el ) {
        if ( el.closest( 'pre' ) ) return;
        el.classList.add( 'k2-code-inline' );
        el.title = KT.clickCopy;
        el.addEventListener( 'click', function () {
            var text = el.textContent;
            function ok() {
                el.classList.add( 'k2-code-copied' );
                setTimeout( function () { el.classList.remove( 'k2-code-copied' ); }, 900 );
            }
            function fallback() {
                try {
                    var ta = document.createElement( 'textarea' );
                    ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
                    document.body.appendChild( ta ); ta.select();
                    document.execCommand( 'copy' ); ta.remove(); ok();
                } catch ( e ) {}
            }
            if ( navigator.clipboard && navigator.clipboard.writeText ) navigator.clipboard.writeText( text ).then( ok, fallback );
            else fallback();
        } );
    } );
} )();


/* --- 4. орбита-переключатель этапов (главная) --- */
/* D5: орбита-переключатель в hero. Клик по узлу — только смена этапа, без прокрутки страницы. */
( function () {
    var wrap = document.getElementById( 'k2-orbit-panels' );
    if ( ! wrap ) return;
    var panels = Array.prototype.slice.call( wrap.querySelectorAll( '.k2-guide-panel' ) );
    var nodes  = Array.prototype.slice.call( document.querySelectorAll( '.k2-onode' ) );
    var tags   = Array.prototype.slice.call( document.querySelectorAll( '.k2-otag' ) );
    var stops  = Array.prototype.slice.call( document.querySelectorAll( '.k2-stop' ) );
    var arc    = document.getElementById( 'k2-orbit-progress' );
    var numEl  = document.getElementById( 'k2-ostage-num' );
    var nameEl = document.getElementById( 'k2-ostage-name' );
    var N = panels.length, cur = 0;

    /* Узлы стоят на эллипсе по равным углам (60°), а дуга измеряет длину пути —
       доли длины у узлов разные. Раньше их искали перебором getPointAtLength()
       (≈14 000 вызовов → длинный таск 1–2 с на медленном CPU, TBT 1 380 мс в PageSpeed 20.12).
       Теперь — аналитически: угол узла на эллипсе (из cx/cy) + численное интегрирование
       длины дуги эллипса (чистая математика, <1 мс). Путь идёт от узла 0 до последнего
       узла (6 дуг из 7), поэтому нормируем на длину до последнего узла.
       Геометрия орбиты (CX/CY/RX/RY/ROT) — как у .k2-orbit-track/.k2-orbit-progress. */
    var STAGE_FRAC = ( function () {
        var CX = 260, CY = 260, RX = 232, RY = 128, ROT = -18 * Math.PI / 180;
        var c = Math.cos( -ROT ), s = Math.sin( -ROT );
        var th = nodes.map( function ( n ) {
            var d = n.querySelector( '.k2-onode-dot' );
            var vx = +d.getAttribute( 'cx' ) - CX, vy = +d.getAttribute( 'cy' ) - CY;
            var x = vx * c - vy * s, y = vx * s + vy * c;
            var a = Math.atan2( y / RY, x / RX );
            return a < 0 ? a + Math.PI * 2 : a;
        } );
        function arcLen( a, b ) {   /* длина дуги эллипса от a до b (b > a, радианы) */
            var N = 400, h = ( b - a ) / N, sum = 0, i, t;
            for ( i = 0; i < N; i++ ) {
                t = a + ( i + 0.5 ) * h;
                sum += Math.sqrt( Math.pow( RX * Math.sin( t ), 2 ) + Math.pow( RY * Math.cos( t ), 2 ) ) * h;
            }
            return sum;
        }
        var t0 = th[ 0 ], tE = th[ th.length - 1 ];
        var total = arcLen( t0, tE > t0 ? tE : tE + Math.PI * 2 );
        return th.map( function ( a ) {
            var dd = a - t0; if ( dd < 0 ) dd += Math.PI * 2;
            return arcLen( t0, t0 + dd ) / total;
        } );
    } )();

    /* Бортовой журнал: записи привязаны к этапу; блок на главной показывает записи активного этапа */
    var JOURNAL = window.K2_JOURNAL || {
        '0': [], '1': [], '2': [], '3': [], '4': [], '5': [],
        '6': [ {
            href: 'atlas-06-002.html',
            img: '../brand/orb/hero/success-512.png',
            tagClass: 'k2-jcard-tag k2-jcard-tag-ok',
            tag: '06-002 · Запись журнала · Success',
            name: 'PageSpeed 58 → 100: четыре виновника, которых я искал по очереди',
            text: 'Четыре отчёта PageSpeed и четыре разных виновника: картинки, nginx, k2.js и 186 КБ аналитики, которую не видно глазами.'
        }, {
            href: 'atlas-06-001.html',
            img: '../brand/orb/hero/success-512.png',
            tagClass: 'k2-jcard-tag k2-jcard-tag-ok',
            tag: '06-001 · Запись журнала · Success',
            name: 'Бэкап базы WordPress и проверка восстановления',
            text: 'Снимок базы, разворот в тестовую базу и сверка счётчиков — доказательство, что из копии реально можно восстановиться.'
        } ]
    };
    var journalGrid = document.getElementById( 'k2-journal-grid' );
    var journalStage = document.getElementById( 'k2-journal-stage' );
    function escHtml( s ) { return String( s ).replace( /[&<>"]/g, function ( c ) {
        return ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' } )[ c ]; } ); }
    function renderJournal( idx ) {
        if ( ! journalGrid ) return;
        var name = nodes[ idx ].dataset.name || '';
        if ( journalStage ) journalStage.textContent = name ? '· ' + name : '';
        var list = JOURNAL[ String( idx ) ] || [];
        if ( ! list.length ) {
            journalGrid.innerHTML = '<p class="k2-journal-empty">' + escHtml( KT.journalEmpty( name ) ) + '</p>';
            return;
        }
        journalGrid.innerHTML = list.map( function ( it ) {
            var head = it.thumb
                ? '<span class="k2-jcard-thumb"><img class="k2-jcard-thumb-img" src="' + it.thumb +
                  '" alt="" width="480" height="270" loading="lazy" decoding="async"><img class="k2-jcard-badge" src="' + it.img +
                  '" alt="" width="34" height="34" loading="lazy"></span>'
                : '<img class="k2-jcard-img" src="' + it.img + '" alt="Orby" width="68" height="68" loading="lazy">';
            return '<a class="k2-jcard" href="' + it.href + '">' + head +
                '<span class="' + it.tagClass + '">' + escHtml( it.tag ) +
                '</span><span class="k2-jcard-name">' + escHtml( it.name ) + '</span><span class="k2-jcard-text">' +
                escHtml( it.text ) + '</span></a>';
        } ).join( '' );
    }

    function activate( idx ) {
        idx = Math.max( 0, Math.min( N - 1, idx ) );
        cur = idx;
        panels.forEach( function ( p, k ) { p.classList.toggle( 'k2-guide-panel-active', k === idx ); } );
        nodes.forEach( function ( n, k ) {
            n.classList.toggle( 'is-active', k === idx );
            n.classList.toggle( 'is-done', k < idx );
        } );
        tags.forEach( function ( t, k ) { t.classList.toggle( 'is-active', k === idx ); } );
        stops.forEach( function ( s, k ) {
            s.classList.toggle( 'k2-stop-active', k === idx );
            s.setAttribute( 'aria-current', k === idx ? 'true' : 'false' );
        } );
        arc.style.strokeDashoffset = String( 100 - STAGE_FRAC[ idx ] * 100 );
        numEl.textContent = ( '0' + idx ).slice( -2 );
        nameEl.textContent = nodes[ idx ].dataset.name || '';
        renderJournal( idx );
    }

    nodes.forEach( function ( n, k ) {
        n.addEventListener( 'click', function () { activate( k ); } );
        n.addEventListener( 'keydown', function ( e ) {
            if ( e.key === 'Enter' || e.key === ' ' ) { e.preventDefault(); activate( k ); }
        } );
    } );
    stops.forEach( function ( s, k ) { s.addEventListener( 'click', function () { activate( k ); } ); } );

    document.addEventListener( 'keydown', function ( e ) {
        if ( e.target && /INPUT|TEXTAREA/.test( e.target.tagName ) ) return;
        if ( e.key === 'ArrowRight' ) activate( cur + 1 );
        if ( e.key === 'ArrowLeft' ) activate( cur - 1 );
    } );

    activate( 0 );

    /* CTA «С первого этапа» — выбирает этап 00 на орбите и подводит к панели */
    var gotoStart = document.getElementById( 'k2-goto-start' );
    if ( gotoStart ) gotoStart.addEventListener( 'click', function ( e ) {
        e.preventDefault();
        activate( 0 );
        wrap.scrollIntoView( { behavior: 'smooth', block: 'center' } );
    } );

    /* комета летит по орбите: яркое ядро + затухающий хвост; пролетая мимо узла,
       на миг подсвечивает его — подсказка, что по узлам можно кликать */
    var comet = document.getElementById( 'k2-comet' );
    if ( comet ) {   /* специально не смотрим на prefers-reduced-motion: в Windows выключены эффекты анимации, из-за чего комета не показывалась */
        var CX = 260, CY = 260, RX = 232, RY = 128, ROT = -18 * Math.PI / 180, PERIOD = 11000, TAIL = 16;
        var tailG = document.getElementById( 'k2-comet-tail' ), tail = [];
        for ( var k = 0; k < TAIL; k++ ) {
            var c = document.createElementNS( 'http://www.w3.org/2000/svg', 'circle' );
            var f = 1 - k / TAIL;
            c.setAttribute( 'class', 'k2-comet-dot' );
            c.setAttribute( 'r', ( 5.2 * f * f ).toFixed( 2 ) );
            c.setAttribute( 'opacity', ( 0.85 * f * f ).toFixed( 3 ) );
            tailG.appendChild( c );
            tail.push( c );
        }
        function cpt( phi ) {
            var ex = RX * Math.cos( phi ), ey = RY * Math.sin( phi );
            return [ CX + ex * Math.cos( ROT ) - ey * Math.sin( ROT ),
                     CY + ex * Math.sin( ROT ) + ey * Math.cos( ROT ) ];
        }
        var t0 = performance.now(), prevPass = -1;
        function frame( now ) {
            var u = ( ( now - t0 ) % PERIOD ) / PERIOD;
            var phi = u * Math.PI * 2 - Math.PI / 2;
            var pt = cpt( phi );
            comet.setAttribute( 'transform', 'translate(' + pt[ 0 ].toFixed( 1 ) + ' ' + pt[ 1 ].toFixed( 1 ) + ')' );
            for ( var k = 0; k < TAIL; k++ ) {
                var q = cpt( phi - ( k + 1 ) * 0.075 );
                tail[ k ].setAttribute( 'cx', q[ 0 ].toFixed( 1 ) );
                tail[ k ].setAttribute( 'cy', q[ 1 ].toFixed( 1 ) );
            }
            var pass = -1;
            for ( var i = 0; i < nodes.length; i++ ) {
                var np = -Math.PI / 2 + i * ( Math.PI * 2 / nodes.length );
                var dphi = Math.atan2( Math.sin( phi - np ), Math.cos( phi - np ) );
                if ( Math.abs( dphi ) < 0.17 ) { pass = i; break; }
            }
            if ( pass !== prevPass ) {
                nodes.forEach( function ( n, idx ) { n.classList.toggle( 'is-passing', idx === pass ); } );
                tags.forEach( function ( t, idx ) { t.classList.toggle( 'is-passing', idx === pass ); } );
                prevPass = pass;
            }
            requestAnimationFrame( frame );
        }
        requestAnimationFrame( frame );
    }
} )();

/* --- 5. Orby спрашивает (главная) --- */
/* Orby спрашивает: на этап пул из 10 вопросов; показываем 5 случайных — сначала те, что ещё не отмечены как «знаю».
   «Знаю ✓» — запомнить в localStorage (вопрос уходит из новых), «Показать ответ ↓» — раскрыть. */
( function () {
    var STORE_KEY = 'k2orby.known', SHOW = 5;
    function loadKnown() { try { return JSON.parse( localStorage.getItem( STORE_KEY ) || '{}' ) || {}; } catch ( e ) { return {}; } }
    function saveKnown( o ) { try { localStorage.setItem( STORE_KEY, JSON.stringify( o ) ); } catch ( e ) {} }
    function shuffle( a ) { for ( var i = a.length - 1; i > 0; i-- ) { var j = Math.floor( Math.random() * ( i + 1 ) ); var t = a[ i ]; a[ i ] = a[ j ]; a[ j ] = t; } return a; }

    Array.prototype.forEach.call( document.querySelectorAll( '.k2-orby-ask' ), function ( box ) {
        var stage = box.getAttribute( 'data-stage' );
        var all = Array.prototype.slice.call( box.querySelectorAll( '.k2-orby-slide' ) );
        if ( ! all.length ) return;
        var prev = box.querySelector( '.k2-orby-prev' ), next = box.querySelector( '.k2-orby-next' );
        var count = box.querySelector( '.k2-orby-count' );
        var freshEl = document.createElement( 'span' );
        freshEl.className = 'k2-orby-fresh';
        if ( count && count.parentNode ) count.parentNode.insertBefore( freshEl, count );
        var forget = document.createElement( 'button' );
        forget.type = 'button'; forget.className = 'k2-orby-forget'; forget.textContent = KT.reset;
        forget.title = KT.resetTitle;
        if ( next && next.parentNode ) next.parentNode.appendChild( forget );

        var known = loadKnown();
        function knownList() { return known[ stage ] || []; }
        var slides = [], cur = 0;

        function pick() {
            var k = knownList();
            var fresh = all.filter( function ( sl ) { return k.indexOf( sl.getAttribute( 'data-qid' ) ) === -1; } );
            var rest = all.filter( function ( sl ) { return k.indexOf( sl.getAttribute( 'data-qid' ) ) !== -1; } );
            shuffle( fresh );
            if ( fresh.length ) return fresh;          /* показываем ВСЕ новые — сколько есть */
            shuffle( rest );
            return rest.slice( 0, SHOW );              /* новых нет — 5 случайных из отмеченных */
        }
        function collapse( sl ) {
            var q = sl.querySelector( '.k2-orby-q' ), a = sl.querySelector( '.k2-orby-answer' ), m = sl.querySelector( '.k2-orby-more' );
            if ( q ) q.setAttribute( 'aria-expanded', 'false' );
            if ( a ) a.hidden = true;
            if ( m ) m.textContent = KT.show;
            sl.classList.remove( 'is-revealed' );
        }
        function show( n ) {
            if ( ! slides.length ) return;
            cur = ( ( n % slides.length ) + slides.length ) % slides.length;
            all.forEach( function ( sl ) { if ( slides.indexOf( sl ) === -1 ) sl.classList.remove( 'is-active' ); } );
            slides.forEach( function ( sl, i ) {
                var on = i === cur;
                sl.classList.toggle( 'is-active', on );
                if ( ! on ) collapse( sl );
            } );
            if ( count ) count.textContent = ( cur + 1 ) + ' / ' + slides.length;
            var k = knownList();
            var freshCount = all.filter( function ( sl ) { return k.indexOf( sl.getAttribute( 'data-qid' ) ) === -1; } ).length;
            if ( freshEl ) freshEl.textContent = KT.fresh( freshCount, all.length );
        }
        if ( prev ) prev.addEventListener( 'click', function () { show( cur - 1 ); } );
        if ( next ) next.addEventListener( 'click', function () { show( cur + 1 ); } );
        Array.prototype.forEach.call( box.querySelectorAll( '.k2-orby-q' ), function ( btn ) {
            btn.addEventListener( 'click', function () {
                var ans = document.getElementById( btn.getAttribute( 'aria-controls' ) );
                var open = btn.getAttribute( 'aria-expanded' ) === 'true';
                btn.setAttribute( 'aria-expanded', open ? 'false' : 'true' );
                if ( ans ) ans.hidden = open;
                var more = btn.querySelector( '.k2-orby-more' );
                if ( more ) more.textContent = open ? KT.show : KT.hide;
                var sl = btn.closest( '.k2-orby-slide' );
                if ( sl ) sl.classList.toggle( 'is-revealed', ! open );
            } );
        } );
        Array.prototype.forEach.call( box.querySelectorAll( '.k2-orby-know' ), function ( kb ) {
            kb.addEventListener( 'click', function () {
                var sl = kb.closest( '.k2-orby-slide' );
                var qid = sl.getAttribute( 'data-qid' );
                known = loadKnown();
                known[ stage ] = known[ stage ] || [];
                if ( known[ stage ].indexOf( qid ) === -1 ) known[ stage ].push( qid );
                saveKnown( known );
                slides = pick();
                show( Math.min( cur, slides.length - 1 ) );
            } );
        } );
        forget.addEventListener( 'click', function () {
            known = loadKnown(); delete known[ stage ]; saveKnown( known );
            slides = pick(); show( 0 );
        } );

        slides = pick();
        show( 0 );
    } );
} )();

/* --- 6. скролл-поле материалов этапа (главная) --- */
/* Материалы этапа: блок прокручивается (видно ~5 строк), хэштеги сверху — по тем строкам, что в видимой области */
( function () {
    Array.prototype.forEach.call( document.querySelectorAll( '.k2-guide-links' ), function ( box ) {
        var links = Array.prototype.slice.call( box.querySelectorAll( '.k2-guide-link' ) );
        if ( ! links.length ) return;
        var panel = box.closest ? box.closest( '.k2-guide-panel' ) : null;
        var topics = panel ? panel.querySelector( '.k2-guide-topics' ) : null;

        var scrollable = links.length > 5;
        function fit() {
            if ( ! scrollable ) return;
            var rowH = links[ 0 ].offsetHeight, gap = parseFloat( getComputedStyle( box ).gap ) || 0;
            if ( rowH > 0 ) box.style.maxHeight = Math.round( rowH * 5 + gap * 4 + 2 ) + 'px';
        }
        if ( scrollable ) { box.classList.add( 'is-scrollable' ); fit(); }
        window.addEventListener( 'resize', function () { fit(); } );
        if ( document.fonts && document.fonts.ready ) document.fonts.ready.then( function () { fit(); update(); } );
        window.addEventListener( 'load', function () { fit(); update(); } );
        setTimeout( function () { fit(); update(); }, 400 );
        setTimeout( function () { fit(); update(); }, 1500 );
        function update() {
            if ( ! topics ) return;
            var br = box.getBoundingClientRect(), seen = [];
            links.forEach( function ( l ) {
                var r = l.getBoundingClientRect();
                var inter = Math.min( r.bottom, br.bottom ) - Math.max( r.top, br.top );
                if ( inter < r.height * 0.55 ) return;
                String( l.getAttribute( 'data-tags' ) || '' ).split( ',' ).forEach( function ( t ) {
                    t = t.trim(); if ( t && seen.indexOf( t ) === -1 ) seen.push( t );
                } );
            } );
            if ( ! seen.length ) return;
            topics.innerHTML = seen.map( function ( t ) {
                return '<li><a href="' + ( window.K2_TAG_BASE || 'tag.html?tag=' ) + t + '">#' + t + '</a></li>';
            } ).join( '' );
        }
        var tt;
        box.addEventListener( 'scroll', function () {
            clearTimeout( tt ); tt = setTimeout( update, 60 );
        }, { passive: true } );
        update();
    } );
} )();

/* --- 7. список Атласа: максимум 10 строк --- */
/* Атлас: в списке группы максимум 10 строк; если больше — внутренняя прокрутка */
( function () {
    var MAX = 10;
    Array.prototype.forEach.call( document.querySelectorAll( '.k2-atlas-list' ), function ( list ) {
        var items = list.querySelectorAll( 'li' );
        if ( items.length <= MAX ) return;
        list.classList.add( 'is-scrollable' );
        function fit() {
            var h = items[ 0 ].offsetHeight, gap = parseFloat( getComputedStyle( list ).gap ) || 0;
            if ( h > 0 ) list.style.maxHeight = Math.round( h * MAX + gap * ( MAX - 1 ) ) + 'px';
        }
        fit();
        window.addEventListener( 'resize', fit );
        window.addEventListener( 'load', fit );
        if ( document.fonts && document.fonts.ready ) document.fonts.ready.then( fit );
        setTimeout( fit, 400 ); setTimeout( fit, 1500 );
    } );
} )();

/* --- 8. страница тегов --- */
/* Страница тегов: tag.html?tag=ssh — подборка материалов; без параметра — список всех тегов. */
( function () {
    var D = window.K2_TAGS;
    if ( ! D ) return;
    var q = new URLSearchParams( location.search );
    var slug = ( q.get( 'tag' ) || '' ).trim().toLowerCase();
    var titleEl = document.getElementById( 'k2-tag-title' );
    var descEl  = document.getElementById( 'k2-tag-desc' );
    var body    = document.getElementById( 'k2-tag-body' );
    var allEl   = document.getElementById( 'k2-tag-all' );

    function esc( s ) { return String( s ).replace( /[&<>"]/g, function ( c ) {
        return ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' } )[ c ]; } ); }

    /* все теги — чипсы */
    allEl.innerHTML = Object.keys( D.registry ).map( function ( k ) {
        return '<a class="k2-rubic' + ( k === slug ? ' is-active' : '' ) + '" href="tag.html?tag=' + k + '">#' + esc( k ) + '</a>';
    } ).join( '' );

    if ( slug && D.registry[ slug ] ) {
        var reg = D.registry[ slug ];
        document.title = '#' + slug + ' — ' + reg.title + ' · K2DevOps';
        titleEl.textContent = '#' + slug;
        descEl.textContent = reg.title + ': ' + reg.desc + '.';
        var items = D.items.filter( function ( it ) { return ( it.tags || [] ).indexOf( slug ) !== -1; } );
        if ( items.length ) {
            body.innerHTML = '<div class="k2-atlas"><article class="k2-atlas-group">' +
                '<h2 class="k2-atlas-stage">Материалы по теме <span class="k2-atlas-sub">' + items.length + '</span></h2>' +
                '<ul class="k2-atlas-list">' + items.map( function ( it ) {
                    return '<li><a class="k2-atlas-link" href="' + it.url + '">' + esc( it.title ) +
                           '<span>' + esc( it.type ) + ( it.stage ? ' · ' + esc( it.stage ) : '' ) + '</span></a></li>';
                } ).join( '' ) + '</ul></article></div>';
        } else {
            body.innerHTML = '<p class="k2-tag-empty">По теме «' + esc( reg.title ) + '» материалов пока нет — ' +
                'записи и ранбуки появятся по мере продвижения по орбите. ' +
                'Пока можно посмотреть <a href="atlas.html">Атлас</a> и <a href="journal.html">Бортовой журнал</a>.</p>';
        }
    } else if ( slug ) {
        titleEl.textContent = '#' + slug;
        descEl.textContent = 'Такого тега у нас пока нет.';
        body.innerHTML = '<p class="k2-tag-empty">Тег не найден. Посмотрите список всех тегов ниже.</p>';
    }
} )();
