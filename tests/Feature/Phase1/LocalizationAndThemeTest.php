<?php

use App\Models\User;

it('renders Arabic RTL light theme by default on home page', function () {
    $res = $this->get('/');

    $res->assertOk();
    $res->assertSee('"locale":"ar"', false);
    $res->assertSee('"dir":"rtl"', false);
    $res->assertSee('"theme":"light"', false);
});

it('switches locale to English LTR and theme to dark', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/preferences/locale', ['locale' => 'en'])
        ->assertRedirect();

    $this->actingAs($user)
        ->post('/preferences/theme', ['theme' => 'dark'])
        ->assertRedirect();

    $user->refresh();
    expect($user->preferred_locale)->toBe('en');
    expect($user->preferred_theme)->toBe('dark');

    $res = $this->actingAs($user)->get('/');
    $res->assertOk();
    $res->assertSee('"locale":"en"', false);
    $res->assertSee('"dir":"ltr"', false);
    $res->assertSee('"theme":"dark"', false);
});
