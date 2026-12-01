@if (file_exists(public_path('logo.png')))
    <link rel="icon" type="image/png" href="{{ asset('logo.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('logo.png') }}">
@endif
<meta name="theme-color" content="#0b0b0d" media="(prefers-color-scheme: dark)">
<meta name="theme-color" content="#f4f5f7" media="(prefers-color-scheme: light)">
<script>
    document.documentElement.className = 'js'
</script>
<style>
    .reveal {
        transition: max-height .35s ease, opacity .3s ease, transform .3s ease;
    }

    .js .reveal {
        max-height: 0;
        opacity: 0;
        transform: translateY(8px);
        overflow: hidden;
        pointer-events: none;
    }

    .js .reveal.on {
        max-height: 90px;
        opacity: 1;
        transform: none;
        overflow: visible;
        pointer-events: auto;
    }

    :root {
        --bg: #f4f5f7;
        --card: rgba(255, 255, 255, .8);
        --fg: #111827;
        --muted: #6b7280;
        --line: rgba(17, 24, 39, .14);
        --brand: #d97706;
        --err: #dc2626;
        --dot: 217, 119, 6;
        --glow: rgba(217, 119, 6, .16);
    }

    @media (prefers-color-scheme: dark) {
        :root {
            --bg: #09090b;
            --card: rgba(24, 24, 28, .72);
            --fg: #f3f4f6;
            --muted: #a1a1aa;
            --line: rgba(255, 255, 255, .12);
            --brand: #f59e0b;
            --err: #f87171;
            --dot: 245, 158, 11;
            --glow: rgba(245, 158, 11, .18);
        }
    }

    * {
        box-sizing: border-box;
    }

    body {
        margin: 0;
        min-height: 100vh;
        min-height: 100dvh;
        display: grid;
        place-items: center;
        padding: 1rem;
        background: var(--bg);
        color: var(--fg);
        overflow-x: hidden;
        font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    }

    #net {
        position: fixed;
        inset: 0;
        width: 100%;
        height: 100%;
        z-index: 0;
    }

    .glow {
        position: fixed;
        inset: 0;
        z-index: 0;
        pointer-events: none;
        background: radial-gradient(420px circle at var(--mx, 50%) var(--my, 40%), var(--glow), transparent 70%);
    }

    .card {
        position: relative;
        z-index: 1;
        width: 100%;
        max-width: 24rem;
        background: var(--card);
        border: 1px solid var(--line);
        border-radius: 1.25rem;
        padding: 1.6rem;
        backdrop-filter: blur(14px) saturate(1.2);
        -webkit-backdrop-filter: blur(14px) saturate(1.2);
        box-shadow: 0 18px 50px -18px rgba(0, 0, 0, .45);
        animation: rise .5s ease both;
    }

    @keyframes rise {
        from {
            opacity: 0;
            transform: translateY(12px);
        }

        to {
            opacity: 1;
            transform: none;
        }
    }

    .brand-logo {
        display: block;
        height: 3.6rem;
        width: auto;
        margin: 0 auto .6rem;
        filter: drop-shadow(0 6px 16px rgba(0, 0, 0, .25));
    }

    .brand {
        font-size: 1.6rem;
        font-weight: 800;
        letter-spacing: -.02em;
        text-align: center;
    }

    .brand span {
        color: var(--brand);
    }

    .sub {
        color: var(--muted);
        font-size: .9rem;
        margin: .3rem 0 1.25rem;
        text-align: center;
    }

    label {
        display: block;
        font-size: .8rem;
        font-weight: 600;
        margin: .9rem 0 .3rem;
    }

    input[type=text],
    input[type=password] {
        width: 100%;
        padding: .75rem .85rem;
        font-size: 1rem;
        border-radius: .7rem;
        border: 1px solid var(--line);
        background: rgba(127, 127, 127, .08);
        color: inherit;
        transition: border-color .15s, box-shadow .15s;
    }

    input:focus {
        outline: 0;
        border-color: var(--brand);
        box-shadow: 0 0 0 4px var(--glow);
    }

    .check {
        display: flex;
        gap: .5rem;
        align-items: center;
        font-weight: 400;
        color: var(--muted);
        margin-top: 1rem;
    }

    button {
        width: 100%;
        margin-top: 1.25rem;
        padding: .85rem;
        border: 0;
        border-radius: .7rem;
        background: var(--brand);
        color: #111;
        font-size: 1rem;
        font-weight: 700;
        cursor: pointer;
        box-shadow: 0 10px 26px -10px var(--brand);
        transition: transform .15s, box-shadow .15s, filter .15s;
    }

    button:hover,
    .btn:hover {
        transform: translateY(-1px);
        filter: brightness(1.07);
    }

    button:active {
        transform: none;
    }

    button.ghost {
        background: transparent;
        color: var(--muted);
        border: 1px solid var(--line);
        margin-top: 0;
        font-weight: 500;
        box-shadow: none;
    }

    .err {
        color: var(--err);
        font-size: .82rem;
        margin: .35rem 0 0;
    }

    .hint {
        color: var(--muted);
        font-size: .78rem;
        margin: 1rem 0 0;
    }

    /* HP: terasa seperti aplikasi native — tanpa kartu/bingkai, form langsung di atas latar */
    @media (max-width: 560px) {
        body {
            padding: 1.5rem 1.25rem;
        }

        .card {
            max-width: 100%;
            background: transparent;
            border: 0;
            border-radius: 0;
            padding: 0;
            box-shadow: none;
            backdrop-filter: none;
            -webkit-backdrop-filter: none;
        }

        input[type=text],
        input[type=password] {
            background: rgba(127, 127, 127, .12);
            padding: .9rem 1rem;
            border-radius: .85rem;
        }

        button {
            padding: .95rem;
            border-radius: .85rem;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .card {
            animation: none;
        }

        button,
        .reveal {
            transition: none;
        }
    }
</style>
