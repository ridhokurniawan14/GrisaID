{{-- Tombol mata (lihat/sembunyikan) untuk semua isian password di halaman ini. Pasang: @include('sso.password-toggle') sebelum </body>. --}}
<style>
    .pw-wrap {
        position: relative;
        display: block;
        width: 100%;
    }

    .pw-wrap>input {
        padding-right: 3rem !important;
        margin-bottom: 0 !important;
    }

    .pw-wrap>.pw-eye {
        position: absolute !important;
        top: 0;
        right: .3rem;
        bottom: auto;
        left: auto;
        width: 2.5rem !important;
        min-width: 0 !important;
        height: var(--pw-h, 3rem) !important;
        display: flex !important;
        align-items: center;
        justify-content: center;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        border-radius: .6rem;
        background: transparent !important;
        box-shadow: none !important;
        transform: none !important;
        color: inherit;
        opacity: .6;
        cursor: pointer;
    }

    .pw-wrap>.pw-eye:hover,
    .pw-wrap>.pw-eye:focus-visible {
        opacity: 1;
        background: rgba(127, 127, 127, .15) !important;
        outline: 0;
    }

    .pw-eye svg {
        width: 1.3rem;
        height: 1.3rem;
        display: block;
    }
</style>
<script>
    (function() {
        var open =
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2.5 12S6 5 12 5s9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7z"/><circle cx="12" cy="12" r="3"/></svg>';
        var shut =
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3l18 18"/><path d="M10.6 5.1A9.6 9.6 0 0 1 12 5c6 0 9.5 7 9.5 7a15.7 15.7 0 0 1-3.2 4.2M6.6 6.6A15.5 15.5 0 0 0 2.5 12S6 19 12 19a9.4 9.4 0 0 0 4.3-1"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';

        document.querySelectorAll('input[type=password]').forEach(function(inp) {
            var wrap = document.createElement('div');
            wrap.className = 'pw-wrap';
            var cs = getComputedStyle(inp);
            wrap.style.marginBottom = cs.marginBottom;
            wrap.style.marginTop = cs.marginTop;
            inp.parentNode.insertBefore(wrap, inp);
            wrap.appendChild(inp);
            inp.style.setProperty('margin', '0', 'important');

            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'pw-eye';
            b.setAttribute('aria-label', 'Tampilkan password');
            b.innerHTML = open;
            b.addEventListener('click', function() {
                var show = inp.type === 'password';
                inp.type = show ? 'text' : 'password';
                b.innerHTML = show ? shut : open;
                b.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
                inp.focus();
            });
            wrap.appendChild(b);
            wrap.style.setProperty('--pw-h', inp.offsetHeight + 'px');
        });
    })();
</script>
