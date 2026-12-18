<?php

declare(strict_types=1);

use App\Exceptions\Social\ErrorCategory;

test('the typescript error categories match the php enum', function () {
    $source = file_get_contents(resource_path('js/types/error-category.ts'));

    preg_match('/export type ErrorCategory =([^;]+);/s', $source, $union);
    preg_match_all("/'([a-z_]+)'/", data_get($union, 1, ''), $values);

    expect(data_get($values, 1))->toEqualCanonicalizing(collect(ErrorCategory::cases())->pluck('value')->all());
});
