<?php

namespace App\Services;

use App\Models\BusinessHour;
use App\Models\GalleryImage;
use App\Models\Service;
use App\Models\Slider;
use Illuminate\Support\Str;

/**
 * Search-engine basics for the public site: titles, share images and the
 * structured data (JSON-LD) Google reads for the salon's business listing.
 */
class Seo
{
    /** Turns Blade section text (already escaped once) back into plain text. */
    public static function plain(?string $text): string
    {
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /** The town, from an address like "12 Main St, Negombo, Sri Lanka". */
    public static function town(): ?string
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', (string) setting('salon_address')))));
        if (!$parts) {
            return null;
        }

        // "Negombo, Sri Lanka" → Negombo; "12 Main St, Negombo, Sri Lanka" → Negombo.
        return count($parts) >= 3 ? $parts[count($parts) - 2] : $parts[0];
    }

    /** Home page title: the one set in Settings, else "Falothes · Beauty salon in Negombo". */
    public static function homeTitle(): string
    {
        $salon = setting('salon_name', 'Salon');

        if ($custom = trim((string) setting('home_title'))) {
            return $custom;
        }

        $town = static::town();

        return $salon . ' · Beauty salon' . ($town && !preg_match('/\d/', $town) ? ' in ' . $town : '');
    }

    public static function logoUrl(): ?string
    {
        $logo = setting('salon_logo');

        return $logo ? asset('storage/' . ltrim($logo, '/')) : null;
    }

    /** Picture shown when a page is shared: the first slide, else a gallery photo, else the logo. */
    public static function defaultImage(): ?string
    {
        $slide = Slider::where('is_active', 1)->whereNotNull('image')->orderBy('sort_order')->orderBy('id')->first();
        if ($slide && $url = $slide->imageUrl()) {
            return $url;
        }

        $photo = GalleryImage::visible()->ordered()->first();

        return $photo ? $photo->url() : static::logoUrl();
    }

    /**
     * Google Search Console's code. Accepts the code itself or the whole
     * <meta name="google-site-verification" content="…"> tag pasted in.
     */
    public static function verificationToken(?string $raw): ?string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }

        if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $raw, $m)) {
            $raw = $m[1];
        }

        return preg_match('/^[A-Za-z0-9_\-]{10,100}$/', $raw) ? $raw : null;
    }

    /** The salon as a local business (BeautySalon), for Google's business results. */
    public static function salonSchema(): array
    {
        $home = route('home');
        $phone = setting('salon_phone');
        $address = setting('salon_address');
        $image = static::defaultImage();

        $schema = [
            '@context'    => 'https://schema.org',
            '@type'       => 'BeautySalon',
            '@id'         => $home . '#salon',
            'name'        => setting('salon_name', 'Salon'),
            'url'         => $home,
            'description' => setting('meta_description') ?: setting('salon_tagline'),
            'image'       => $image,
            'logo'        => static::logoUrl(),
            'telephone'   => $phone ? preg_replace('/[^0-9+]/', '', $phone) : null,
            'email'       => setting('salon_email') ?: null,
            'address'     => $address ? array_filter([
                '@type'           => 'PostalAddress',
                'streetAddress'   => $address,
                'addressLocality' => static::town(),
                'addressCountry'  => 'LK',
            ]) : null,
            'hasMap'      => setting('maps_url') ?: null,
            'priceRange'  => static::priceRange(),
            'currenciesAccepted' => setting('currency', 'LKR'),
            'openingHoursSpecification' => static::openingHours(),
            'sameAs'      => array_values(array_filter([setting('facebook_url'), setting('instagram_url')])),
            'potentialAction' => [
                '@type'  => 'ReserveAction',
                'target' => route('booking'),
                'name'   => 'Book an appointment',
            ],
        ];

        return static::clean($schema);
    }

    /** Lets Google show the salon's name for the site in results. */
    public static function websiteSchema(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type'    => 'WebSite',
            'name'     => setting('salon_name', 'Salon'),
            'url'      => route('home'),
        ];
    }

    /** @param array<string, string> $trail name => url, from Home down to this page */
    public static function breadcrumbs(array $trail): array
    {
        $items = [];
        $i = 0;
        foreach ($trail as $name => $url) {
            $items[] = ['@type' => 'ListItem', 'position' => ++$i, 'name' => $name, 'item' => $url];
        }

        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    /** <script type="application/ld+json"> safe to print with {!! !!}. */
    public static function jsonLd(array $data): string
    {
        $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);

        return '<script type="application/ld+json">' . $json . '</script>';
    }

    /** "LKR 500 – LKR 25,000" across fixed-price services (consultation prices stay private). */
    private static function priceRange(): ?string
    {
        $prices = Service::bookable()->where(fn ($q) => $q->whereNull('price_type')->orWhere('price_type', 'fixed'))
            ->where('price', '>', 0)->selectRaw('MIN(price) as low, MAX(price) as high')->first();

        if (!$prices || $prices->low === null) {
            return null;
        }

        $cur = setting('currency', 'LKR');
        $fmt = fn ($v) => $cur . ' ' . number_format((float) $v);

        return (float) $prices->low === (float) $prices->high ? $fmt($prices->low) : $fmt($prices->low) . ' – ' . $fmt($prices->high);
    }

    /** Opening hours per day; a lunch break splits the day in two. */
    private static function openingHours(): array
    {
        $specs = [];
        foreach (BusinessHour::orderBy('day_of_week')->get() as $h) {
            if ($h->is_closed || !$h->open_time || !$h->close_time) {
                continue;
            }

            $day = 'https://schema.org/' . BusinessHour::DAYS[$h->day_of_week];
            $hm = fn ($t) => substr((string) $t, 0, 5);
            $ranges = $h->break_start && $h->break_end
                ? [[$h->open_time, $h->break_start], [$h->break_end, $h->close_time]]
                : [[$h->open_time, $h->close_time]];

            foreach ($ranges as [$open, $close]) {
                $specs[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $day, 'opens' => $hm($open), 'closes' => $hm($close)];
            }
        }

        return $specs;
    }

    /** Drops empty values so Google doesn't see blank fields. */
    private static function clean(array $data): array
    {
        return array_filter($data, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }
}
