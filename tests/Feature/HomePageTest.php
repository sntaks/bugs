<?php

test('the home page shows the kadi logo and a log in button for guests', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('images/kadi-logo.webp', false)
        ->assertSee('Tester Programme')
        ->assertSee(route('login'), false);
});

test('the login page renders in the kadi theme', function () {
    $this->get('/login')->assertOk()->assertSee('Tester Programme')->assertSee('images/kadi-logo.webp', false);
});
