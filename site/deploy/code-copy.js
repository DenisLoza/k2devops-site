/* Кнопка «Копировать» у каждого блока кода .k2-code */
( function () {
    Array.prototype.forEach.call( document.querySelectorAll( '.k2-code' ), function ( box ) {
        var langEl = box.querySelector( '.k2-code-lang' );
        var lang = langEl ? langEl.textContent.trim().toLowerCase() : '';
        if ( box.classList.contains( 'k2-code-example' ) || lang === 'text' || lang === 'пример' ) return;   /* пример/вывод — не код, кнопки нет */
        var bar = box.querySelector( '.k2-code-bar' ), pre = box.querySelector( '.k2-code-pre' );
        if ( ! bar || ! pre ) return;
        var btn = document.createElement( 'button' );
        btn.type = 'button';
        btn.className = 'k2-code-copy';
        btn.textContent = 'Копировать';
        btn.title = 'Скопировать команды из блока';
        btn.setAttribute( 'aria-label', 'Скопировать команды' );
        btn.addEventListener( 'click', function () {
            var text = pre.textContent;
            function ok() {
                btn.textContent = 'Скопировано ✓';
                btn.classList.add( 'k2-code-copy-done' );
                setTimeout( function () { btn.textContent = 'Копировать'; btn.classList.remove( 'k2-code-copy-done' ); }, 1600 );
            }
            function fallback() {
                try {
                    var ta = document.createElement( 'textarea' );
                    ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
                    document.body.appendChild( ta ); ta.select();
                    document.execCommand( 'copy' ); ta.remove(); ok();
                } catch ( e ) { btn.textContent = 'Не вышло'; }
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
        el.title = 'Нажми, чтобы скопировать';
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
