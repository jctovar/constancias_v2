<div>
    <h1 class="const-login__title">{{ $this->getHeading() }}</h1>
    <p class="const-login__lead">{{ $this->getSubheading() }}</p>

    {{ $this->content }}

    <p class="const-login__help">
        ¿No puedes entrar? Escribe a
        <a href="mailto:constancias@iztacala.unam.mx">constancias@iztacala.unam.mx</a>
        con tu correo electrónico.
    </p>

    <x-filament-actions::modals />
</div>
