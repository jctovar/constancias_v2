@php
    $livewire ??= null;
@endphp

<x-filament-panels::layout.base :livewire="$livewire">
    <style>
        .const-login {
            --c-bg: #fdf2f8;
            --c-surface: #ffffff;
            --c-text: #3f3f46;
            --c-muted: #71717a;
            --c-border: #f1e6f5;
            --c-accent: #8b5cf6;
            --c-accent-soft: #ede9fe;
            --c-rose: #fbcfe8;
            --c-mint: #a7f3d0;
            --c-lav: #ddd6fe;
            --c-sky: #bae6fd;
            display: grid;
            grid-template-columns: minmax(0, 1.05fr) minmax(0, 0.95fr);
            min-height: 100vh;
            color: var(--c-text);
            background: linear-gradient(150deg, #fdf2f8 0%, #f5f3ff 45%, #ecfeff 100%);
            -webkit-font-smoothing: antialiased;
        }

        .const-login__panel {
            display: flex;
            flex-direction: column;
            padding: 2.5rem 3rem;
            min-width: 0;
        }

        .const-login__brand {
            display: inline-flex;
            align-items: center;
            gap: .8rem;
            align-self: flex-start;
            text-decoration: none;
            color: inherit;
        }
        .const-login__brand img {
            height: 2.75rem;
            width: auto;
        }
        .const-login__brand strong {
            display: block;
            font-size: 1rem;
            line-height: 1.2;
            color: var(--c-text);
        }
        .const-login__brand span {
            display: block;
            font-size: .82rem;
            color: var(--c-muted);
        }

        .const-login__main {
            flex: 1;
            width: 100%;
            max-width: 26rem;
            margin: 0 auto;
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 2.5rem 0;
        }

        .const-login__card {
            background: var(--c-surface);
            border: 1px solid var(--c-border);
            border-radius: 1.25rem;
            box-shadow: 0 1px 2px rgb(139 92 246 / 0.05), 0 20px 45px -20px rgb(139 92 246 / 0.35);
            padding: 2.25rem 2.25rem 1.75rem;
        }

        .const-login__title {
            margin: 0 0 .4rem;
            font-size: 1.75rem;
            font-weight: 700;
            letter-spacing: -.02em;
            line-height: 1.15;
        }
        .const-login__lead {
            margin: 0 0 1.5rem;
            color: var(--c-muted);
        }
        .const-login__help {
            margin: 1.5rem 0 0;
            color: var(--c-muted);
            font-size: .9rem;
            line-height: 1.55;
        }
        .const-login a:not(.const-login__brand) {
            color: var(--c-accent);
        }

        .const-login__footer {
            color: var(--c-muted);
            font-size: .8rem;
            line-height: 1.6;
        }

        .const-login__hero {
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 1.25rem;
            text-align: center;
            padding: 3rem;
            background:
                radial-gradient(1100px 500px at 80% -10%, #fbcfe8 0%, transparent 60%),
                radial-gradient(900px 500px at 10% 110%, #a7f3d0 0%, transparent 55%),
                radial-gradient(700px 500px at 50% 50%, #ddd6fe 0%, transparent 65%),
                linear-gradient(160deg, #fdf2f8, #f5f3ff);
        }
        .const-login__hero img {
            height: 7.5rem;
            width: auto;
            filter: drop-shadow(0 12px 24px rgb(139 92 246 / 0.25));
        }
        .const-login__hero h2 {
            margin: 0;
            font-size: 1.5rem;
            font-weight: 700;
            letter-spacing: -.01em;
            color: #4c1d95;
        }
        .const-login__hero p {
            margin: 0;
            max-width: 22rem;
            color: #6d28d9;
            font-size: .95rem;
            line-height: 1.5;
        }

        @media (max-width: 900px) {
            .const-login { grid-template-columns: minmax(0, 1fr); }
            .const-login__hero { display: none; }
            .const-login__panel { padding: 1.5rem 1.25rem; }
        }

        /* Suaviza los campos y el botón dentro del formulario */
        .const-login .fi-input {
            border-radius: 0.75rem;
        }
        .const-login .fi-btn {
            border-radius: 0.75rem;
            box-shadow: 0 10px 24px -12px rgb(139 92 246 / 0.6);
        }
    </style>

    <div class="const-login">
        <div class="const-login__panel">
            <a class="const-login__brand" href="{{ url('/') }}">
                <img src="{{ asset('images/coatl.png') }}" alt="FES Iztacala">
                <div>
                    <strong>Constancias de la FES Iztacala</strong>
                    <span>Universidad Nacional Autónoma de México</span>
                </div>
            </a>

            <main id="fi-main-content" tabindex="-1" class="const-login__main">
                <div class="const-login__card">
                    {{ $slot }}
                </div>
            </main>

            <footer class="const-login__footer">
                Facultad de Estudios Superiores Iztacala · UNAM
            </footer>
        </div>

        <aside class="const-login__hero" aria-hidden="true">
            <img src="{{ asset('images/coatl.png') }}" alt="">
            <h2>Constancias de la FES Iztacala</h2>
            <p>Coordinación de Educación a Distancia</p>
        </aside>
    </div>
</x-filament-panels::layout.base>
