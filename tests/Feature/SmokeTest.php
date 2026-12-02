<?php

it('redirects home to the panel login', function () {
    $this->get('/')->assertRedirect('/admin');
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('has constancias config and legacy connection', function () {
    expect(config('constancias.public_base_url'))->toBeString()->not->toEndWith('/')
        ->and(config('database.connections.legacy'))->toBeArray()
        ->and(config('app.timezone'))->toBe('America/Mexico_City');
});
