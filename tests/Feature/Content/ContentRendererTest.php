<?php

use App\Domain\Content\ContentRenderer;

test('images are removed and only their alt text stays', function () {
    $html = (new ContentRenderer)->toHtml('Look: ![alt text](https://evil.example/x.png) done');

    expect($html)->not->toContain('<img')
        ->not->toContain('evil.example')
        ->toContain('alt text');
});

test('raw html is stripped', function () {
    $html = (new ContentRenderer)->toHtml("Hello\n\n<script>alert(1)</script>\n\n<img src=\"https://evil.example/y.png\">");

    expect($html)->not->toContain('<script')->not->toContain('<img');
});

test('javascript links are not rendered as links', function () {
    $html = (new ContentRenderer)->toHtml('[click](javascript:alert(1))');

    expect($html)->not->toContain('href="javascript:')->toContain('click');
});

test('normal markdown still renders', function () {
    $html = (new ContentRenderer)->toHtml("# Title\n\nSome **bold** text and [a link](https://example.com).\n\n- one\n- two");

    expect($html)->toContain('<h1>Title</h1>')
        ->toContain('<strong>bold</strong>')
        ->toContain('<a href="https://example.com">a link</a>')
        ->toContain('<li>two</li>');
});

test('GitHub-flavoured tables and strikethrough still render', function () {
    $html = app(ContentRenderer::class)->toHtml("| A | B |\n| - | - |\n| 1 | 2 |\n\n~~old~~");

    expect($html)->toContain('<table>')->toContain('<td>1</td>')->toContain('<del>old</del>');
});
