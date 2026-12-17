<?php

declare(strict_types=1);

test('app pages tell search engines not to index them', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('api responses tell search engines not to index them', function () {
    $this->getJson(route('api.posts.index'))
        ->assertUnauthorized()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('redirects tell search engines not to index them', function () {
    $this->get(route('app.home'))
        ->assertRedirect()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});
