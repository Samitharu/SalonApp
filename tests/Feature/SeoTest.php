<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BusinessHour;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Setting;
use App\Services\Seo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Search-engine essentials: titles, descriptions, canonical links, share tags,
 * structured data, robots.txt and the sitemap.
 */
class SeoTest extends TestCase
{
    use RefreshDatabase;

    private ServiceCategory $bridal;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['salon_name' => 'Falothes', 'salon_address' => 'Negombo, Sri Lanka', 'salon_phone' => '+94 77 000 0000',
            'salon_tagline' => 'Hair, skin and nail care.', 'instagram_url' => 'https://instagram.com/falothes', 'currency' => 'LKR'] as $k => $v) {
            Setting::updateOrCreate(['key' => $k], ['value' => $v]);
        }
        setting('__flush');

        BusinessHour::create(['day_of_week' => 1, 'open_time' => '09:00:00', 'close_time' => '19:00:00', 'break_start' => '13:00:00', 'break_end' => '14:00:00', 'is_closed' => false]);
        BusinessHour::create(['day_of_week' => 0, 'open_time' => '09:00:00', 'close_time' => '17:00:00', 'is_closed' => true]);

        $this->bridal = ServiceCategory::create(['name' => 'Bridal & Events', 'slug' => 'bridal', 'is_active' => true]);
        Service::create(['service_category_id' => $this->bridal->id, 'name' => 'Kandyan Bridal Dressing', 'slug' => 'kandyan', 'price' => 65000,
            'price_type' => 'consultation', 'duration_minutes' => 300, 'is_active' => true]);
        Service::create(['service_category_id' => $this->bridal->id, 'name' => 'Haircut', 'slug' => 'cut', 'price' => 1500, 'duration_minutes' => 30, 'is_active' => true]);
        Service::create(['service_category_id' => $this->bridal->id, 'name' => 'Hair colour', 'slug' => 'colour', 'price' => 12000, 'duration_minutes' => 90, 'is_active' => true]);
    }

    /** JSON-LD blocks on a page, decoded. */
    private function schemas(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

        return array_map(fn ($j) => json_decode($j, true), $m[1]);
    }

    public function test_home_page_has_title_description_canonical_and_share_tags(): void
    {
        $html = $this->get('/?category=bridal')->assertOk()->getContent();

        $this->assertStringContainsString('<title>Falothes · Beauty salon in Negombo</title>', $html);
        $this->assertStringContainsString('<meta name="description" content="Hair, skin and nail care.">', $html);
        $this->assertStringContainsString('<meta name="robots" content="index, follow, max-image-preview:large">', $html);
        $this->assertStringContainsString('<link rel="canonical" href="' . url('/') . '">', $html, 'The ?category view points back to the home page.');
        $this->assertStringContainsString('<meta property="og:site_name" content="Falothes">', $html);
        $this->assertStringContainsString('<meta name="twitter:card"', $html);

        // A title set in Settings wins.
        Setting::updateOrCreate(['key' => 'home_title'], ['value' => 'Falothes – Bridal & Beauty Salon in Negombo']);
        setting('__flush');
        $this->get('/')->assertSee('<title>Falothes – Bridal &amp; Beauty Salon in Negombo</title>', false);
    }

    public function test_titles_are_escaped_only_once(): void
    {
        // "Services & prices" used to come out as "Services &amp;amp; prices".
        $this->get('/services')->assertOk()
            ->assertSee('<title>Services &amp; prices · Falothes</title>', false)
            ->assertDontSee('&amp;amp;', false);

        $this->get('/services/bridal')->assertOk()
            ->assertSee('<title>Bridal &amp; Events · Falothes</title>', false)
            ->assertDontSee('&amp;amp;', false);
    }

    public function test_home_page_describes_the_salon_for_google(): void
    {
        $schemas = $this->schemas($this->get('/')->getContent());
        $salon = collect($schemas)->firstWhere('@type', 'BeautySalon');

        $this->assertNotNull($salon);
        $this->assertSame('Falothes', $salon['name']);
        $this->assertSame('+94770000000', $salon['telephone']);
        $this->assertSame('Negombo', $salon['address']['addressLocality']);
        $this->assertSame('LK', $salon['address']['addressCountry']);
        $this->assertSame(['https://instagram.com/falothes'], $salon['sameAs']);
        // Consultation-priced packages keep their price private.
        $this->assertSame('LKR 1,500 – LKR 12,000', $salon['priceRange']);
        // Monday with a lunch break: two ranges. Sunday is closed.
        $this->assertSame([['09:00', '13:00'], ['14:00', '19:00']],
            collect($salon['openingHoursSpecification'])->map(fn ($s) => [$s['opens'], $s['closes']])->all());
        $this->assertSame('https://schema.org/Monday', $salon['openingHoursSpecification'][0]['dayOfWeek']);
        $this->assertArrayNotHasKey('email', $salon, 'Blank settings are left out.');

        $this->assertNotNull(collect($schemas)->firstWhere('@type', 'WebSite'));
    }

    public function test_category_pages_have_breadcrumbs(): void
    {
        $crumbs = collect($this->schemas($this->get('/services/bridal')->getContent()))->firstWhere('@type', 'BreadcrumbList');

        $this->assertSame(['Home', 'Services', 'Bridal & Events'], array_column($crumbs['itemListElement'], 'name'));
        $this->assertSame(route('services.category', $this->bridal), $crumbs['itemListElement'][2]['item']);
    }

    public function test_personal_pages_are_kept_out_of_search(): void
    {
        $this->get(route('booking.manage'))->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
        $this->get(route('review.create'))->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
        $this->get(route('admin.login'))->assertOk()->assertSee('noindex', false);

        // The booking page itself is indexed, and ?service=… points back to it.
        $this->get(route('booking', ['service' => 1]))->assertOk()
            ->assertSee('<meta name="robots" content="index, follow, max-image-preview:large">', false)
            ->assertSee('<link rel="canonical" href="' . route('booking') . '">', false);
    }

    public function test_robots_txt_blocks_staff_areas_and_points_to_the_sitemap(): void
    {
        $res = $this->get('/robots.txt')->assertOk();

        $this->assertStringStartsWith('text/plain', $res->headers->get('Content-Type'));
        $body = $res->getContent();
        foreach (['/admin', '/stylist', '/cashier'] as $path) {
            $this->assertStringContainsString("Disallow: {$path}\n", $body);
        }
        $this->assertStringContainsString('Sitemap: ' . url('/sitemap.xml'), $body);
        $this->assertStringNotContainsString("Disallow: /\n", $body, 'The public site stays open.');
    }

    public function test_sitemap_lists_the_public_pages(): void
    {
        ServiceCategory::create(['name' => 'Hidden', 'slug' => 'hidden', 'is_active' => false]);

        $res = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringStartsWith('application/xml', $res->headers->get('Content-Type'));

        $xml = simplexml_load_string($res->getContent());
        $this->assertNotFalse($xml, 'Valid XML.');
        $locs = [];
        foreach ($xml->url as $u) {
            $locs[] = (string) $u->loc;
        }

        $this->assertContains(url('/'), $locs);
        $this->assertContains(route('services'), $locs);
        $this->assertContains(route('services.category', $this->bridal), $locs);
        $this->assertContains(route('booking'), $locs);
        $this->assertNotContains(url('/services/hidden'), $locs);
        $this->assertNotContains(route('offers'), $locs, 'No offers running.');
        foreach ($locs as $loc) {
            $this->assertStringNotContainsString('/admin', $loc);
        }
    }

    public function test_search_console_verification_code(): void
    {
        $this->assertSame('abcDEF123_-xyz789', Seo::verificationToken('<meta name="google-site-verification" content="abcDEF123_-xyz789" />'));
        $this->assertSame('abcDEF123_-xyz789', Seo::verificationToken('abcDEF123_-xyz789'));
        $this->assertNull(Seo::verificationToken('"><script>'));
        $this->assertNull(Seo::verificationToken(''));

        $this->assertStringNotContainsString('google-site-verification', $this->get('/')->getContent());

        $admin = Admin::create(['name' => 'Owner', 'email' => 'o@s.lk', 'is_owner' => true, 'password' => Hash::make('secret123')]);
        $settings = Setting::pluck('value', 'key')->all();
        $this->actingAs($admin, 'admin')->put(route('admin.settings.update'), ['settings' => array_merge([
            'salon_name' => 'Falothes', 'currency' => 'LKR', 'max_advance_days' => 60, 'min_notice_minutes' => 60, 'cancellation_hours' => 24,
            'slot_step' => 0, 'max_parallel_bookings' => 3, 'auto_confirm' => 0,
        ], array_intersect_key($settings, array_flip(['salon_address', 'salon_phone', 'salon_tagline', 'instagram_url'])), [
            'google_site_verification' => '<meta name="google-site-verification" content="abcDEF123_-xyz789" />',
        ])])->assertSessionHasNoErrors();

        $this->get('/')->assertSee('<meta name="google-site-verification" content="abcDEF123_-xyz789">', false);
    }
}
