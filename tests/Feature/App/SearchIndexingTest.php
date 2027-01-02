<?php

declare(strict_types=1);

test('app pages tell search engines not to index or follow them', function (): void {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, nofollow">', escape: false);
});
