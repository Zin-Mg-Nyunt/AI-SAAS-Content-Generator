<?php

use App\Domain\Content\ContentSanitizer;

function cleanHtml(string $html): string
{
    return (new ContentSanitizer)->clean($html);
}

test('the formatting the editor produces is kept', function (string $html) {
    expect(cleanHtml($html))->toBe($html);
})->with([
    'inline marks' => ['<p><strong>a</strong> <em>b</em> <u>c</u> <s>d</s> <code>e</code></p>'],
    'headings' => ['<h1>a</h1><h2>b</h2><h3>c</h3>'],
    'lists' => ['<ul><li><p>a</p></li></ul><ol><li><p>b</p></li></ol>'],
    'quote, code block and rule' => ['<blockquote><p>a</p></blockquote><pre><code>if (a) {}</code></pre><hr />'],
    'alignment' => ['<p style="text-align: center">a</p><h2 style="text-align: right">b</h2>'],
    'burmese text' => ['<p>မင်္ဂလာပါ ကမ္ဘာ</p>'],
]);

test('safe links are kept and forced to open without a referrer', function (string $href) {
    expect(cleanHtml('<p><a href="'.$href.'" rel="opener" target="_self" onclick="x()">link</a></p>'))
        ->toBe('<p><a href="'.str_replace('@', '&#64;', $href).'" rel="noopener noreferrer" target="_blank">link</a></p>');
})->with(['http://example.com/a', 'https://example.com/a', 'mailto:someone@example.com']);

test('unsafe link addresses are removed', function (string $href) {
    expect(cleanHtml('<p><a href="'.$href.'">link</a></p>'))->not->toContain('href')->toContain('link');
})->with([
    'script' => ['javascript:alert(1)'],
    'mixed case script' => ['JaVaScRiPt:alert(1)'],
    'encoded script' => ['jav&#x09;ascript:alert(1)'],
    'data' => ['data:text/html;base64,PHNjcmlwdD4='],
    'telephone' => ['tel:+123'],
    'protocol relative' => ['//evil.example/a'],
    'relative' => ['/settings'],
]);

test('code and embedded material are removed with their content', function (string $html) {
    expect(cleanHtml('<p>before</p>'.$html.'<p>after</p>'))->toBe('<p>before</p><p>after</p>');
})->with([
    'script' => ['<script>alert(1)</script>'],
    'iframe' => ['<iframe src="https://evil.example"></iframe>'],
    'svg' => ['<svg><script>alert(1)</script></svg>'],
    'math' => ['<math><mtext><img src=x onerror=alert(1)></mtext></math>'],
    'image' => ['<img src="https://evil.example/pixel.png" onerror="alert(1)">'],
    'comment' => ['<!-- <script>alert(1)</script> -->'],
]);

test('the text left behind by a style or title tag is escaped', function (string $tag) {
    expect(cleanHtml("<p><{$tag}><img src=x onerror=alert(1)></{$tag}></p>"))
        ->not->toContain("<{$tag}")->not->toContain('<img');
})->with(['style', 'title']);

test('other tags are removed but their text is kept', function () {
    expect(cleanHtml('<div class="x"><h4>Title</h4><span onclick="x()">body</span></div>'))->toBe('Titlebody');
});

test('no attribute other than a link address or an alignment survives', function () {
    expect(cleanHtml('<p id="a" class="b" onmouseover="x()" data-x="1">a</p><ol start="3"><li style="text-align: center">b</li></ol>'))
        ->toBe('<p>a</p><ol><li>b</li></ol>');
});

test('a style that is anything but one text alignment is removed', function (string $style) {
    expect(cleanHtml('<p style="'.$style.'">a</p>'))->toBe('<p>a</p>');
})->with([
    'another property' => ['position: fixed'],
    'appended property' => ['text-align: center; background: url(https://evil.example)'],
    'bad value' => ['text-align: expression(alert(1))'],
]);

test('long content is not cut off', function () {
    $html = '<p>'.str_repeat('a', 60_000).'</p>';

    expect(cleanHtml($html))->toBe($html);
});
