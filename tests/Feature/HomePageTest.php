<?php

use App\Models\Category;
use Database\Seeders\CategorySeeder;

test('the home page lists the live reward range for each active bug category', function () {
    $this->seed(CategorySeeder::class);
    Category::query()->where('name', 'UI/UX')->update(['is_active' => false]);

    $this->get('/')
        ->assertOk()
        ->assertSee('Test Kadi Kings games. Get paid for what you find.')
        ->assertSee('Critical Security')
        ->assertSee('KES 500–5,000')
        ->assertDontSee('UI/UX');
});

test('the login page renders in the kadi theme', function () {
    $this->get('/login')->assertOk()->assertSee('Kadi Kings Testers')->assertSee('images/kadi-logo.webp', false);
});
