<?php

declare(strict_types=1);

test('a link a network sent is kept only when it is an absolute http or https address', function (): void {
    $hrefs = callTypeScript('lib/app/safeHref', 'safeHref', [
        ['https://a.test/x?y=1'],
        ['http://a.test'],
        ['HTTPS://A.test'],
        ['javascript:alert(1)'],
        ['data:text/html,<b>x</b>'],
        ['/relative/path'],
        ['a.test'],
        [''],
        [null],
    ]);

    expect($hrefs)->toBe([
        'https://a.test/x?y=1',
        'http://a.test',
        'HTTPS://A.test',
        null,
        null,
        null,
        null,
        null,
        null,
    ]);
});
