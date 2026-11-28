<?php

namespace App\Http\Controllers;

use App\Models\GalleryImage;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Slider;
use App\Services\OfferPricing;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * robots.txt and sitemap.xml, built from the live site so the addresses and
 * pages always match the domain it's served on.
 */
class SeoController extends Controller
{
    /** Staff areas and JSON endpoints aren't for search engines. */
    public const PRIVATE_PATHS = ['/admin', '/stylist', '/cashier', '/booking/slots', '/booking/store'];

    public function robots(): Response
    {
        $lines = array_merge(
            ['User-agent: *'],
            array_map(fn ($p) => 'Disallow: ' . $p, self::PRIVATE_PATHS),
            ['', 'Sitemap: ' . route('sitemap')],
        );

        return response(implode("\n", $lines) . "\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(): Response
    {
        $services = Service::bookable()->max('updated_at');
        $photos   = GalleryImage::visible()->ordered()->get(['id', 'image', 'updated_at']);
        $latest   = fn (...$dates) => collect($dates)->filter()->map(fn ($d) => Carbon::parse($d))->max();

        $urls = [];
        $add = function (string $loc, $lastmod = null, array $images = []) use (&$urls) {
            $urls[] = ['loc' => $loc, 'lastmod' => $lastmod?->toAtomString(), 'images' => array_values(array_unique(array_filter($images)))];
        };

        $slides = Slider::where('is_active', 1)->orderBy('sort_order')->get();
        $add(route('home'), $latest($services, $slides->max('updated_at'), $photos->max('updated_at')), $slides->map->imageUrl()->all());
        $add(route('services'), $latest($services));

        foreach (ServiceCategory::showcase()->get() as $category) {
            $updated = $category->services()->bookable()->max('updated_at');
            $add(route('services.category', $category), $latest($category->updated_at, $updated), [$category->imageUrl()]);
        }

        if ($photos->isNotEmpty()) {
            // Google reads up to 1,000 images per page entry.
            $add(route('gallery'), $latest($photos->max('updated_at')), $photos->take(1000)->map->url()->all());
        }

        if (app(OfferPricing::class)->showing()->isNotEmpty()) {
            $add(route('offers'));
        }

        $add(route('booking'), $latest($services));

        return response()->view('seo.sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
