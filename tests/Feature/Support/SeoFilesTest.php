<?php

it('serves a sitemap with the two public pages only', function () {
    $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml');

    expect($response->getContent())->toContain('<loc>'.url('/').'</loc>')
        ->toContain('<loc>'.url('/auth').'</loc>')
        ->not->toContain('/admin')
        ->not->toContain('/dashboard');
});

it('serves robots.txt that hides the app areas and points at the sitemap', function () {
    $content = $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->getContent();

    expect($content)
        ->toContain('Disallow: /admin')
        ->toContain('Disallow: /dashboard')
        ->toContain('Sitemap: '.url('/sitemap.xml'));
});
