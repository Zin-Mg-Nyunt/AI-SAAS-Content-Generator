<?php

use App\Domain\Content\HtmlToText;

test('blocks go on their own lines and list markers are kept', function () {
    $html = '<h2>Title</h2><p>One <strong>bold</strong> &amp; <a href="https://example.com">link</a><br>next</p>'
        .'<ul><li><p>a</p><ul><li><p>nested</p></li></ul></li><li><p>b</p></li></ul><ol start="3"><li>c</li><li>d</li></ol>'
        .'<blockquote><p>quoted</p></blockquote><pre><code>x = 1
y = 2</code></pre><hr><p>မင်္ဂလာပါ</p>';

    expect((new HtmlToText)->convert($html))->toBe(
        "Title\n\nOne bold & link\nnext\n\n- a\n  - nested\n- b\n\n3. c\n4. d\n\n> quoted\n\nx = 1\ny = 2\n\n---\n\nမင်္ဂလာပါ"
    );
});

test('heading markers are added for the export only', function () {
    expect((new HtmlToText)->convert('<h1>A</h1><h3>B</h3>', headingMarkers: true))->toBe("# A\n\n### B");
});

test('table rows stay readable and empty content is empty', function () {
    $toText = new HtmlToText;

    expect($toText->convert("<table>\n<thead>\n<tr>\n<th>a</th>\n<th>b</th>\n</tr>\n</thead>\n</table>"))->toBe('a | b')
        ->and($toText->convert('<p></p>'))->toBe('')
        ->and($toText->convert(''))->toBe('');
});
