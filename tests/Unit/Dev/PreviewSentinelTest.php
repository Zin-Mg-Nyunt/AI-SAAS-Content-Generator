<?php

use Symfony\Component\Finder\Finder;

/*
 * Every preview-only Vue component carries the `data-preview-only` sentinel so a
 * production build scan (Stage E, D-012) can detect preview code that leaked into
 * the bundle. Unused string constants would be minified away; template attributes are not.
 */
it('marks every preview-only vue component with the sentinel attribute', function () {
    $files = Finder::create()
        ->files()
        ->name('*.vue')
        ->in([
            dirname(__DIR__, 3).'/resources/js/dev',
            dirname(__DIR__, 3).'/resources/js/pages/dev',
        ]);

    expect(iterator_count($files))->toBeGreaterThan(0);

    $unmarked = collect($files)
        ->reject(fn (SplFileInfo $file) => str_contains($file->getContents(), 'data-preview-only="__PREVIEW_ONLY__"'))
        ->map(fn (SplFileInfo $file) => $file->getRelativePathname())
        ->values()
        ->all();

    expect($unmarked)->toBe([]);
});
