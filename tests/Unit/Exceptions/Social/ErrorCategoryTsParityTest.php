<?php

declare(strict_types=1);

use App\Exceptions\Social\ErrorCategory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

test('the typescript error categories match the php enum', function (): void {
    $union = Str::match('/export type ErrorCategory =([^;]+);/s', File::get(resource_path('js/types/error-category.ts')));

    expect(Str::matchAll("/'([a-z_]+)'/", $union)->all())->toEqualCanonicalizing(collect(ErrorCategory::cases())->pluck('value')->all());
});
