<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Tenant;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    public function index(): Response
    {
        $xml = Cache::remember('mboacar_sitemap_xml_v1', 600, function (): string {
            $base = rtrim(config('app.url') ?: url('/'), '/');
            $urls = [
                ['loc' => $base.'/', 'changefreq' => 'daily', 'priority' => '1.0', 'lastmod' => now()->toAtomString()],
                ['loc' => $base.'/marketplace', 'changefreq' => 'hourly', 'priority' => '0.9', 'lastmod' => now()->toAtomString()],
                ['loc' => $base.'/marketplace/bons-plans', 'changefreq' => 'daily', 'priority' => '0.8', 'lastmod' => now()->toAtomString()],
                ['loc' => $base.'/sos-depannage', 'changefreq' => 'daily', 'priority' => '0.9', 'lastmod' => now()->toAtomString()],
                ['loc' => $base.'/contact', 'changefreq' => 'monthly', 'priority' => '0.5', 'lastmod' => now()->toAtomString()],
                ['loc' => $base.'/conditions-utilisation', 'changefreq' => 'yearly', 'priority' => '0.3', 'lastmod' => now()->toAtomString()],
                ['loc' => $base.'/politique-confidentialite', 'changefreq' => 'yearly', 'priority' => '0.3', 'lastmod' => now()->toAtomString()],
            ];

            $garages = Tenant::publiclyVisible()
                ->where('b2b_directory_visible', true)
                ->latest('updated_at')
                ->take(500)
                ->get(['slug', 'updated_at']);

            foreach ($garages as $garage) {
                $urls[] = [
                    'loc' => $base.'/garage/'.rawurlencode($garage->slug),
                    'changefreq' => 'weekly',
                    'priority' => '0.8',
                    'lastmod' => ($garage->updated_at ?? now())->toAtomString(),
                ];
            }

            $products = Product::withoutTenantScope()
                ->fromPublicTenant()
                ->where('is_published', true)
                ->whereNotNull('slug')
                ->latest('updated_at')
                ->take(1000)
                ->get(['slug', 'updated_at']);

            foreach ($products as $product) {
                $urls[] = [
                    'loc' => $base.'/marketplace/produit/'.rawurlencode($product->slug),
                    'changefreq' => 'weekly',
                    'priority' => '0.7',
                    'lastmod' => ($product->updated_at ?? now())->toAtomString(),
                ];
            }

            $lines = [
                '<?xml version="1.0" encoding="UTF-8"?>',
                '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
            ];

            foreach ($urls as $u) {
                $lines[] = '  <url>';
                $lines[] = '    <loc>'.htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc>';
                $lines[] = '    <lastmod>'.$u['lastmod'].'</lastmod>';
                $lines[] = '    <changefreq>'.$u['changefreq'].'</changefreq>';
                $lines[] = '    <priority>'.$u['priority'].'</priority>';
                $lines[] = '  </url>';
            }

            $lines[] = '</urlset>';

            return implode("\n", $lines);
        });

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }
}
