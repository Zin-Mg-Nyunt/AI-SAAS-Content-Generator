<?php

use App\Domain\Content\ContentRenderer;
use App\Domain\Content\ContentSanitizer;
use App\Domain\Content\GeneratedContentSanitizer;

function cleanGenerated(string $html): string
{
    return (new GeneratedContentSanitizer)->clean($html);
}

test('the structure generated Markdown produces is kept, tables and H4-H6 included', function (string $html) {
    expect(cleanGenerated($html))->toBe($html);
})->with([
    'headings 1-6' => ['<h1>a</h1><h2>b</h2><h3>c</h3><h4>d</h4><h5>e</h5><h6>f</h6>'],
    'inline marks' => ['<p><strong>a</strong> <em>b</em> <del>c</del> <s>d</s> <code>e</code><br />f</p>'],
    'lists' => ['<ul><li>a</li></ul><ol start="3"><li>b</li></ol>'],
    'quote, code block and rule' => ['<blockquote><p>a</p></blockquote><pre><code>if (a) {}</code></pre><hr />'],
    'table with alignment' => ['<table><thead><tr><th align="left">a</th><th align="right">b</th></tr></thead><tbody><tr><td align="center">1</td><td>2</td></tr></tbody></table>'],
    'burmese text' => ['<p>မင်္ဂလာပါ ကမ္ဘာ</p>'],
]);

test('safe links stay usable and always get rel and target', function (string $href) {
    // The sanitizer entity-encodes `=` and `@` in attributes; the browser decodes them again.
    expect(html_entity_decode(cleanGenerated("<p><a href=\"{$href}\">x</a></p>"), ENT_QUOTES | ENT_HTML5))
        ->toBe("<p><a href=\"{$href}\" rel=\"noopener noreferrer\" target=\"_blank\">x</a></p>");
})->with(['https://example.com/a?b=1', 'http://example.com', 'mailto:me@example.com']);

test('links with any other scheme lose their href', function (string $href) {
    expect(cleanGenerated("<a href=\"{$href}\">x</a>"))->not->toContain('href=')->toContain('x');
})->with([
    'javascript:alert(1)', 'JaVaScRiPt:alert(1)', " java\tscript:alert(1)", 'javascript&colon;alert(1)',
    'data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==', 'vbscript:msgbox(1)', 'file:///etc/passwd',
]);

test('active content is removed together with its content', function (string $html) {
    expect(cleanGenerated("<p>keep</p>{$html}"))->toBe('<p>keep</p>');
})->with([
    '<script>alert(1)</script>', '<iframe src="https://evil.example"></iframe>', '<object data="x.swf">fallback</object>',
    '<embed src="x.swf">', '<svg><script>alert(1)</script></svg>', '<math><mi>x</mi></math>', '<template><p>x</p></template>',
    '<noscript>x</noscript>', '<textarea>x</textarea>',
]);

test('images, forms and media never survive', function (string $html) {
    expect(cleanGenerated($html))->not->toMatch('/<(img|input|form|button|video|audio|source|link|meta|base)\b/i');
})->with([
    '<img src="https://evil.example/x.png" alt="a">', '<img src=x onerror="alert(1)">', '<p><input type="checkbox" checked> task</p>',
    '<form action="https://evil.example"><button>Go</button></form>', '<video src="x.mp4"></video>', '<audio src="x.mp3"></audio>',
    '<link rel="stylesheet" href="https://evil.example/x.css">', '<meta http-equiv="refresh" content="0;url=https://evil.example">',
    '<base href="https://evil.example/">',
]);

test('event handlers, styles, classes and unknown attributes are removed', function (string $html) {
    expect(cleanGenerated($html))->not->toMatch('/\s(on\w+|style|class|id|title|srcdoc|formaction)=/i');
})->with([
    '<p onclick="alert(1)" onmouseover="x()">a</p>', '<h4 style="background:url(javascript:alert(1))">a</h4>',
    '<td style="position:fixed;top:0">a</td>', '<code class="language-php" id="x">a</code>',
    '<a href="https://ok.example" title="t" onfocus="x()" style="color:red">a</a>', '<table onload="x()"><tr><td>a</td></tr></table>',
]);

test('structural attributes keep only their closed set of values', function () {
    expect(cleanGenerated('<table><tr><td align="javascript:x">a</td><th align="justify;x">b</th></tr></table>'))->not->toContain('align=')
        ->and(cleanGenerated('<ol start="1; x"><li>a</li></ol>'))->toBe('<ol><li>a</li></ol>')
        ->and(cleanGenerated('<td align="CENTER">a</td>'))->not->toContain('CENTER');
});

test('mutation-style tricks do not produce markup', function (string $html) {
    expect(cleanGenerated($html))->not->toMatch('/<(script|img|svg|iframe|style)\b/i')->not->toMatch('/\son\w+=/i');
})->with([
    '<noscript><p title="</noscript><img src=x onerror=alert(1)>"></noscript>',
    '<svg><p><style><img src=x onerror=alert(1)></style></p></svg>',
    '<math><mtext><table><mglyph><style><img src=x onerror=alert(1)></style></mglyph></table></mtext></math>',
    '<table><tr><td><a href="https://ok"><svg onload=alert(1)>x</svg></a></td></tr></table>',
    '<<script>script>alert(1)<</script>/script>',
]);

test('rendered Markdown keeps its tables and H4 through the generated policy, but the editor policy is unchanged', function () {
    $html = (new ContentRenderer)->toHtml("#### Prices\n\n| Item | Cost |\n| :-- | --: |\n| Tea | 2 |\n\n- [x] done\n\n![x](https://evil.example/t.png)");
    $generated = cleanGenerated($html);

    expect($generated)->toContain('<h4>Prices</h4>')->toContain('<th align="left">Item</th>')->toContain('<td align="right">2</td>')
        ->not->toContain('<input')->not->toContain('<img')->not->toContain('evil.example')
        ->and((new ContentSanitizer)->clean($generated))->not->toContain('<table')->not->toContain('<h4');
});
