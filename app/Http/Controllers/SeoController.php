<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/** Search engine files (HLD A3 routes): public pages only. */
class SeoController extends Controller
{
    /**
     * Only the landing page for now; `/auth` is listed once that page is served for real.
     */
    public function sitemap(): Response
    {
        $url = e(url('/'));

        $xml = <<<XML
        <?xml version="1.0" encoding="UTF-8"?>
        <urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
            <url><loc>{$url}</loc></url>
        </urlset>
        XML;

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Allow: /$',
            'Disallow: /admin',
            'Disallow: /dashboard',
            'Disallow: /generate',
            'Disallow: /history',
            'Disallow: /billing',
            'Disallow: /settings',
            'Disallow: /tones',
            'Disallow: /dev',
            '',
            'Sitemap: '.url('/sitemap.xml'),
            '',
        ];

        return response(implode("\n", $lines), 200, ['Content-Type' => 'text/plain']);
    }
}
