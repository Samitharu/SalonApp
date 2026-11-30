<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Slider;
use App\Models\SystemLog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Falothes' official price list ("Body Care Rituals" brochure, November 2026),
 * plus one Bridal Package. The brochure has no bridal section, so bridal is
 * priced on consultation: customers book a free consultation, and staff agree
 * the price and the time with them. Its photo is the brochure's cover.
 *
 *   php artisan db:seed --class=FalothesPriceListSeeder --force
 *
 * It REPLACES the menu: these categories and services are created or updated
 * (matched by slug), and every other service and category is removed. Anything
 * that still has bookings is hidden instead of deleted, because deleting a
 * service would delete its appointments and bills with it. Homepage slides
 * that link to a removed category are pointed at its replacement, or hidden,
 * and the bridal slide (the brochure cover) is added as the first slide.
 *
 * Prices are exactly as in the brochure. Durations aren't in the brochure, so
 * they are estimates: adjust them in Admin → Services.
 *
 * Photos come from database/seeders/menu-images (brochure/ = the brochure's own
 * photos; services/ = the earlier menu photos) and are copied to the public disk.
 */
class FalothesPriceListSeeder extends Seeder
{
    /** slug => category. Order is the order on the website. */
    public const CATEGORIES = [
        'bridal' => [
            'name' => 'Bridal', 'icon' => 'ring', 'image' => 'brochure/bridal-category.webp',
            'tagline' => 'Your look, planned with you',
            'description' => 'Your wedding-day look, planned with you. Every bridal booking starts with a free consultation, where we plan your look and agree the price and time with you.',
        ],
        'hair-cutting-treatments' => [
            'name' => 'Hair Cutting & Treatments', 'icon' => 'scissors', 'image' => 'brochure/hair-styling.webp',
            'tagline' => 'Cuts, blow-dries & care',
            'description' => 'Haircuts, blow-dry styling, curling, ironing and nourishing hair treatments.',
        ],
        'hair-colours-treatments' => [
            'name' => 'Hair Colours & Treatments', 'icon' => 'brush', 'image' => 'brochure/hair-colour.webp',
            'tagline' => 'Colour, keratin & smoothing',
            'description' => 'Colours, highlights, keratin, relaxing and soft bonding. Prices depend on hair length: short (above shoulder), medium (shoulder to chest) or long (below chest).',
        ],
        'facial-treatments' => [
            'name' => 'Facial Treatments', 'icon' => 'face', 'image' => 'brochure/facial.webp',
            'tagline' => 'Step out with Falo',
            'description' => 'Biotique (India) and Casmara (Spain) clean-ups and facials, Falothes Glow Boost facials and our 11-in-1 Hydra facials.',
        ],
        'beauty-services' => [
            'name' => 'Beauty Services', 'icon' => 'eye', 'image' => 'brochure/beauty.webp',
            'tagline' => 'Threading, brows & dermaplaning',
            'description' => 'Threading, eyebrow lamination and dermaplaning for a clean, polished look.',
        ],
        'nail-services' => [
            'name' => 'Nail Services', 'icon' => 'nails', 'image' => 'brochure/nails-french.webp',
            'tagline' => 'Manicures, pedicures & extensions',
            'description' => 'Manicures, pedicures, Russian gel and polygel extensions, gel colours, nail art and safe removal.',
        ],
        'body-waxing' => [
            'name' => 'Body Waxing', 'icon' => 'spa', 'image' => 'brochure/body-waxing.webp',
            'tagline' => 'Falo Wax Rituals',
            'description' => 'We use premium Italian wax for a gentle, hygienic and effective hair removal experience. Choose hot wax or hard wax.',
        ],
        'body-scrubs' => [
            'name' => 'Body Scrubs', 'icon' => 'leaf', 'image' => 'brochure/body-scrub.webp',
            'tagline' => 'Falo The Nature',
            'description' => 'Natural body scrubs with coffee, sandalwood and red sandalwood to gently exfoliate, brighten and refresh your skin.',
        ],
        'mens-grooming' => [
            'name' => "Men's Grooming", 'icon' => 'groom', 'image' => 'services/haircut-beard-combo.webp',
            'tagline' => 'Cuts, fades & beard care',
            'description' => 'Haircuts, fades, shaves, beard care and colour for men.',
        ],
    ];

    /**
     * Bridal: one package, priced on consultation. Price 0 = no "usual price";
     * staff set the price and the package length when they book it after the
     * consultation. [name, minutes, image, description, advance]
     */
    private const BRIDAL = [
        ['Bridal Package', 300, 'brochure/bridal.webp', 'Your complete wedding-day look: hair, make-up, draping and jewellery setting, for a Kandyan, Western or Indian bride. Start with a free consultation, where we plan your look and agree the price and time with you.', ['percent', 30]],
    ];

    /** The homepage slide for bridal, matched by title. It goes first. */
    private const BRIDAL_SLIDE = [
        'title' => 'Your day, your look', 'subtitle' => 'Bridal looks planned with you at a free consultation.',
        'button_text' => 'Bridal package', 'button_link' => '/services/bridal', 'image' => 'slides/bridal-look.webp',
    ];

    /**
     * Categories from earlier menus => the category that replaces them, for
     * homepage slide links. A removed category with no replacement (make-up)
     * has its slides hidden.
     */
    public const REPLACED_CATEGORIES = [
        'hair-services' => 'hair-cutting-treatments',
        'hair'          => 'hair-cutting-treatments',
        'skin'          => 'facial-treatments',
        'nails'         => 'nail-services',
    ];

    /** category slug => [[name, price, minutes, image, description], …] — prices as in the brochure. */
    private const MENU = [
        'hair-cutting-treatments' => [
            ['Hair Wash & Blow Dry Styling', 3200, 45, 'services/blow-dry-styling.webp', 'Professional blow-dry service to create smooth, voluminous and perfectly styled hair.'],
            ['Hair Cut Only', 3000, 45, 'services/ladies-haircut-blow-dry.webp', 'Clean, stylish haircut for a fresh and confident look.'],
            ['Luxury Conditioner Treatment', 5500, 60, 'services/deep-conditioning-treatment.webp', 'Hydrates and conditions hair for improved softness and shine.'],
            ['Oil Treatment', 4900, 60, 'services/hair-spa.webp', 'Deep oil treatment to nourish, strengthen and restore healthy shine.'],
            ['Hair Curling', 3000, 45, 'brochure/hair-styling.webp', 'Soft or defined curls styled to add volume, movement and elegance.'],
            ['Hair Straightening (Ironing)', 3000, 45, 'services/hair-rebonding.webp', 'Sleek straightening for smooth, glossy and perfectly polished hair.'],
        ],
        'facial-treatments' => [
            ['Biotique Clean Up', 4200, 45, 'services/classic-clean-up.webp', 'A refreshing clean-up with Biotique (India) products to cleanse, purify and revive your skin. Perfect for regular care and a quick glow.'],
            ['Biotique Facial', 5000, 60, 'services/anti-acne-facial.webp', 'A refreshing Biotique (India) facial to cleanse, purify and revive your skin.'],
            ['Casmara Clean Up', 5500, 45, 'brochure/facial.webp', 'Professional Casmara (Spain) treatment to deeply hydrate, brighten and rejuvenate the skin for a radiant, long-lasting glow.'],
            ['Falo Moist Shot Facial', 7000, 60, 'services/hydrating-facial.webp', 'Falothes Glow Boost: a glow-enhancing Casmara facial to hydrate, smooth and brighten your skin.'],
            ['Falo Bright Shot Facial', 8000, 60, 'services/brightening-vitamin-c-facial.webp', 'Falothes Glow Boost: improves skin tone and boosts brightness for a healthy glow.'],
            ['Falo 11-in-1 Signature Hydra Facial', 9000, 75, 'brochure/hydra-facial.webp', 'Deep cleansing, exfoliation, vacuum extraction, ultrasonic therapy and a hydrating mask. Deeply cleanses and restores a fresh, healthy glow.'],
            ['Falo 11-in-1 Signature Hydra Facial Pro', 10900, 90, 'brochure/hydra-facial.webp', 'Deep cleansing, exfoliation, vacuum extraction, ultrasonic therapy, serum infusion, premium mask and LED light therapy for a radiant, healthy-looking glow.'],
            ['Falo 11-in-1 Ultra Pro Hydra Gold Facial', 12900, 90, 'services/gold-radiance-facial.webp', 'Deep cleansing, exfoliation, manual extraction, serum infusion, lifting massage, gold facial and LED light therapy. Firms, smooths and boosts collagen for a lifted, youthful glow.'],
        ],
        'beauty-services' => [
            ['Eyebrow Threading', 600, 15, 'services/eyebrow-threading.webp', 'Clean, defined brows shaped to suit your face.'],
            ['Threading Upper Lip', 350, 10, 'services/upper-lip-threading.webp', 'Quick and precise upper-lip threading.'],
            ['Eyebrows + Upper Lip Threading', 900, 20, 'services/eyebrow-threading.webp', 'Brows and upper lip together.'],
            ['Threading Full Face', 800, 30, 'services/full-face-threading.webp', 'Full-face threading for smooth, clean skin.'],
            ['Eyebrow Lamination', 4500, 45, 'services/classic-eyelash-extensions.webp', 'Sets your brow hairs in place for a fuller, lifted look. Results last about 3–5 weeks.'],
            ['Dermaplaning Full Face', 2500, 30, 'brochure/beauty.webp', 'Gently removes fine hair and dead skin for a smooth, bright finish.'],
        ],
        'body-scrubs' => [
            ['Falo The Nature Full Body Scrub', 8500, 60, 'brochure/body-scrub.webp', 'Exfoliating body treatment to remove dead skin, improve texture and reveal a smooth, radiant glow.'],
            ['Full Legs Scrub', 4000, 40, 'brochure/body-scrub.webp', 'Complete leg care for silky-smooth skin with a flawless finish.'],
            ['Half Legs Scrub', 3500, 30, 'brochure/body-scrub.webp', 'Smooth, clean and well-groomed legs.'],
            ['Full Arms Scrub', 2800, 30, 'brochure/body-scrub.webp', 'Leaves arms soft, smooth and perfectly groomed.'],
            ['Half Arms Scrub', 2200, 20, 'brochure/body-scrub.webp', 'Quick and gentle treatment for clean, smooth arms.'],
        ],
        'nail-services' => [
            ['Basic Manicure – Normal Nail Polish', 3000, 45, 'services/classic-manicure.webp', 'Essential nail care to shape, clean and polish, leaving your hands neat and well-groomed.'],
            ['Manicure – Gel Colour', 3800, 60, 'services/gel-polish-hands.webp', 'Relaxing manicure with gentle exfoliation and a soothing massage, finished in gel colour.'],
            ['Luxury Spa Manicure with Gel Colour', 4200, 75, 'brochure/nails-hands.webp', 'Indulgent hand treatment with deep nourishment, scrub, extended massage and a flawless, long-lasting gel finish.'],
            ['Basic Pedicure – Normal Polish', 3000, 50, 'services/classic-pedicure.webp', 'Classic foot care to cleanse, shape and restore a clean, polished look.'],
            ['Pedicure – Gel Polish', 3800, 60, 'services/gel-polish-feet.webp', 'Rejuvenating treatment with exfoliation and massage to relax tired feet, finished in gel polish.'],
            ['Luxury Spa Pedicure + Gel Colour', 4500, 75, 'services/spa-pedicure.webp', 'Premium foot therapy with intensive care, deep hydration and extended relaxation. Gel soak included.'],
            ['Falo Russian Gel Manicure', 5500, 75, 'brochure/nails-french.webp', 'Precise Russian-technique manicure with a long-lasting gel finish.'],
            ['Falo Full Set Russian Gel Extensions', 6500, 120, 'services/acrylic-extensions-full-set.webp', 'A full set of Russian gel extensions shaped to your style.'],
            ['Gel Full Set French Nails', 7300, 120, 'brochure/nails-french.webp', 'A full set of gel nails with a classic French finish.'],
            ['Polygel Full Set Extension + Gel Colour', 7500, 120, 'services/acrylic-extensions-full-set.webp', 'Light, strong polygel extensions finished in gel colour.'],
            ['Russian Gel Extension Full Set Refill', 4800, 90, 'brochure/nails-french.webp', 'Refill for your Russian gel extensions.'],
            ['Polygel Extension Full Set Refill', 5000, 90, 'services/acrylic-extensions-full-set.webp', 'Refill for your polygel extensions.'],
            ['Normal Colour Application', 1200, 20, 'services/classic-manicure.webp', 'Normal nail polish applied and finished.'],
            ['Gel Colour Application', 1600, 30, 'services/gel-polish-hands.webp', 'Chip-resistant gel colour.'],
            ['Gel Colour French', 2500, 40, 'brochure/nails-french.webp', 'Gel colour with a French finish.'],
            ['Gel Colour Ombre', 2800, 45, 'services/gel-polish-hands.webp', 'Gel colour blended in an ombre fade.'],
            ['Chrome Nails', 2200, 40, 'brochure/nails-french.webp', 'Mirror-shine chrome finish.'],
            ['Gel Colour File and Remove', 800, 20, 'services/gel-acrylic-removal.webp', 'Gel colour filed off safely.'],
            ['Gel Colour Soak-off', 1000, 30, 'services/gel-acrylic-removal.webp', 'Gentle soak-off removal of gel colour.'],
            ['Gel Colour Soak-off + Manicure', 1500, 45, 'services/gel-acrylic-removal.webp', 'Gel colour soak-off followed by a manicure.'],
            ['Extensions Soak-off', 1700, 45, 'services/gel-acrylic-removal.webp', 'Safe removal of nail extensions without damaging natural nails.'],
            ['Extensions Soak-off + Manicure', 2400, 60, 'services/gel-acrylic-removal.webp', 'Extension removal followed by a manicure.'],
        ],
        'mens-grooming' => [
            ['Buzzcut', 1800, 20, 'services/hair-cut.webp', 'Clean, even clipper cut.'],
            ['Hair Wash & Dry', 1800, 20, 'services/hair-cut-with-facial.webp', 'Wash and dry.'],
            ['Haircut + Style', 1800, 30, 'services/haircut-beard-combo.webp', 'Haircut finished with styling.'],
            ['Skin Fade', 1500, 30, 'services/hair-cut.webp', 'Sharp skin fade.'],
            ['Beard & Neck Trim', 1800, 20, 'services/beard-trim-shape.webp', 'Beard trimmed and shaped, neckline cleaned up.'],
            ['Shave', 1800, 30, 'services/classic-hot-towel-shave.webp', 'Smooth, close shave.'],
            ['Grooming Hair Cut & Style', 7000, 60, 'services/groom-dressing.webp', 'Full grooming haircut and styling.'],
            ["Men's Blonde Hair Colour", 14000, 120, 'services/mens-hair-colour.webp', 'Blonde hair colour for men.'],
            ['Beard Gray Cover', 1500, 30, 'services/mens-hair-colour.webp', 'Natural-looking colour to cover grey in the beard.'],
            ['Hair Perming', 10000, 120, 'services/hair-cut-with-facial.webp', 'Lasting curl or wave for men.'],
            ["Men's Hair Straightening", 8000, 120, 'services/hair-rebonding.webp', 'Straightening treatment for men.'],
        ],
    ];

    /** By hair length: [name, [short, medium, long] prices, [minutes per length], image, description]. */
    private const BY_LENGTH = [
        ['Hair Relaxing', [15000, 20000, 25000], [150, 180, 210], 'services/keratin-smoothing-treatment.webp', 'Relaxes curls and frizz for smoother, more manageable hair.'],
        ['Keratin Treatment', [20000, 24000, 29000], [150, 180, 210], 'services/keratin-smoothing-treatment.webp', 'Frizz-free, glossy hair with a smoothing keratin treatment.'],
        ['Soft Bonding', [18000, 27000, 30000], [180, 210, 240], 'services/hair-rebonding.webp', 'Softly straightens and smooths hair with natural movement.'],
        ['Brown Full Hair Colour', [18000, 27000, 30000], [120, 150, 180], 'services/full-hair-colour.webp', 'All-over brown colour.'],
        ['Brown Highlights', [20000, 30000, 40000], [150, 180, 210], 'services/highlights-balayage.webp', 'Brown highlights for natural dimension.'],
        ['Blonde Hair Colour', [27000, 37000, 40000], [180, 210, 240], 'brochure/hair-colour.webp', 'All-over blonde colour.'],
        ['Blonde Highlights', [27000, 35000, 43000], [180, 210, 240], 'services/highlights-balayage.webp', 'Blonde highlights for brightness and dimension.'],
    ];

    /** Single-price colour services. */
    private const COLOUR_FLAT = [
        ['Root Touch Up', 7000, 90, 'services/root-touch-up.webp', 'Colour for the regrowth at the roots.'],
        ['Gray Hair Coverage', 2800, 60, 'services/full-hair-colour.webp', 'Colour to cover grey hair.'],
    ];

    private const LENGTHS = [
        'short'  => 'Short (above shoulder)',
        'medium' => 'Medium (shoulder to chest)',
        'long'   => 'Long (below chest)',
    ];

    /** area => [hot wax price, hard wax price, minutes] */
    private const WAXING = [
        'Full Body'         => [10000, 11000, 120],
        'Full Legs'         => [4000, 4500, 45],
        'Full Arms'         => [3000, 3500, 30],
        'Half Arms'         => [3000, 3500, 20],
        'Back Area'         => [3500, 4000, 30],
        'Stomach'           => [4000, 4500, 30],
        'Bikini Area'       => [2500, 3000, 30],
        'Under Arms'        => [1200, 1400, 15],
        'Full Face'         => [2300, 2500, 30],
        'Eyebrow'           => [500, 700, 15],
        'Eyebrow + Upper Lip' => [990, 1100, 20],
        'Sideburns'         => [600, 800, 15],
    ];

    private const WAX_IMAGES = [
        'Full Legs' => 'services/full-leg-waxing.webp',
        'Full Arms' => 'services/full-arm-waxing.webp',
        'Half Arms' => 'services/full-arm-waxing.webp',
        'Under Arms' => 'services/underarm-waxing.webp',
        'Full Face' => 'services/full-face-threading.webp',
        'Eyebrow' => 'services/eyebrow-threading.webp',
        'Eyebrow + Upper Lip' => 'services/eyebrow-threading.webp',
        'Sideburns' => 'services/full-face-threading.webp',
    ];

    /** Add-ons: put on a bill, not booked on their own. [name, price, category, description] */
    private const ADDONS = [
        ['Jelly Soak', 800, 'nail-services', 'Add to a manicure or pedicure.'],
        ['Gel Nail Art (per nail)', 200, 'nail-services', 'Hand-painted gel art, per nail.'],
        ['Nail Stickers (per nail)', 100, 'nail-services', 'Per nail.'],
        ['Stones (per nail)', 100, 'nail-services', 'Per nail.'],
        ['Glitter Work (per nail)', 200, 'nail-services', 'Per nail.'],
        ['Chrome (per nail)', 200, 'nail-services', 'Per nail.'],
        ['French (per nail)', 150, 'nail-services', 'Per nail.'],
        ['Nail Extension (per nail)', 300, 'nail-services', 'A single extension, per nail.'],
    ];

    private int $images = 0;

    /** @var array<string, string> source file => stored path, so each photo is copied once */
    private array $published = [];

    /** Every service this price list defines, as attribute arrays keyed by slug. */
    public static function services(): array
    {
        $rows = [];
        $add = function (string $category, string $name, float $price, int $minutes, ?string $image, string $description, array $extra = []) use (&$rows) {
            $slug = Str::slug(str_replace('+', ' and ', $name));
            $rows[$slug] = array_merge([
                'category' => $category, 'name' => $name, 'slug' => $slug, 'price' => $price, 'minutes' => $minutes,
                'image' => $image, 'description' => $description, 'price_type' => 'fixed', 'advance' => ['none', 0],
                'is_addon' => false, 'sort_order' => count(array_filter($rows, fn ($r) => $r['category'] === $category)) * 10,
            ], $extra);
        };

        foreach (self::BRIDAL as [$name, $minutes, $image, $description, $advance]) {
            $add('bridal', $name, 0, $minutes, $image, $description, ['price_type' => 'consultation', 'advance' => $advance, 'buffer' => 30]);
        }

        foreach (self::MENU as $category => $items) {
            foreach ($items as [$name, $price, $minutes, $image, $description]) {
                $add($category, $name, $price, $minutes, $image, $description);
            }
        }

        foreach (self::BY_LENGTH as [$name, $prices, $minutes, $image, $description]) {
            foreach (array_keys(self::LENGTHS) as $i => $length) {
                $add('hair-colours-treatments', $name . ' – ' . self::LENGTHS[$length], $prices[$i], $minutes[$i], $image, $description);
            }
        }
        foreach (self::COLOUR_FLAT as [$name, $price, $minutes, $image, $description]) {
            $add('hair-colours-treatments', $name, $price, $minutes, $image, $description);
        }

        foreach (self::WAXING as $area => [$hot, $hard, $minutes]) {
            $image = self::WAX_IMAGES[$area] ?? 'brochure/body-waxing.webp';
            $add('body-waxing', "{$area} Waxing – Hot Wax", $hot, $minutes, $image, "{$area}, premium Italian hot wax.");
            $add('body-waxing', "{$area} Waxing – Hard Wax", $hard, $minutes, $image, "{$area}, premium Italian hard wax: gentler on sensitive skin.");
        }

        foreach (self::ADDONS as [$name, $price, $category, $description]) {
            $add($category, $name, $price, 5, null, $description, ['is_addon' => true]);
        }

        return $rows;
    }

    public function run(): void
    {
        $stats = ['categories' => 0, 'services' => 0, 'deleted' => 0, 'hidden' => 0, 'categories_removed' => 0, 'slides_relinked' => 0, 'slides_hidden' => 0];

        DB::transaction(function () use (&$stats) {
            // ── Categories ──────────────────────────────────────────────
            $categoryIds = [];
            $order = 0;
            foreach (self::CATEGORIES as $slug => $c) {
                $category = ServiceCategory::where('slug', $slug)->first() ?? new ServiceCategory();
                $category->fill([
                    'name' => $c['name'], 'slug' => $slug, 'icon' => $c['icon'], 'tagline' => $c['tagline'],
                    'description' => $c['description'], 'sort_order' => $order++, 'is_active' => true,
                ]);
                if ($path = $this->publishImage($c['image'], 'categories/menu')) {
                    $category->image = $path;
                }
                $category->save();
                $categoryIds[$slug] = $category->id;
                $stats['categories']++;
            }

            // ── Services ────────────────────────────────────────────────
            $keep = [];
            foreach (static::services() as $slug => $s) {
                $service = Service::where('slug', $slug)->first() ?? new Service();
                $consultation = $s['price_type'] === 'consultation';
                $service->fill([
                    'service_category_id'  => $categoryIds[$s['category']],
                    'name'                 => $s['name'],
                    'slug'                 => $slug,
                    'price'                => $s['price'],
                    'price_type'           => $s['price_type'],
                    'consultation_minutes' => $consultation ? 30 : ($service->consultation_minutes ?: 30),
                    'duration_minutes'     => $s['minutes'],
                    'buffer_minutes'       => $s['buffer'] ?? null,
                    'advance_type'         => $s['advance'][0],
                    'advance_value'        => $s['advance'][1],
                    'description'          => $s['description'],
                    'sort_order'           => $s['sort_order'],
                    'is_active'            => true,
                    'is_addon'             => $s['is_addon'],
                ]);
                if ($path = $this->publishImage($s['image'], 'services/menu')) {
                    $service->image = $path;
                } elseif ($s['image'] === null) {
                    $service->image = null;
                }
                $service->save();
                $keep[] = $service->id;
                $stats['services']++;
            }

            // ── Remove the old menu ─────────────────────────────────────
            // Deleting a service deletes its appointments (and their bills), so
            // services with any booking history are hidden instead.
            $booked = Appointment::query()->whereNotNull('service_id')->distinct()->pluck('service_id')->all();
            foreach (Service::whereNotIn('id', $keep)->get() as $old) {
                if (in_array($old->id, $booked)) {
                    if ($old->is_active) {
                        $old->update(['is_active' => false]);
                    }
                    $stats['hidden']++;
                } else {
                    $old->delete();
                    $stats['deleted']++;
                }
            }

            foreach (ServiceCategory::whereNotIn('id', array_values($categoryIds))->get() as $old) {
                if ($old->services()->exists()) {
                    $old->update(['is_active' => false]); // only hidden services left in it
                } else {
                    $old->delete();
                }
                $stats['categories_removed']++;
            }

            $this->fixSlides($stats);
        });

        setting('__flush');

        SystemLog::record('service.menu_seeded',
            "Price list loaded: {$stats['categories']} categories, {$stats['services']} services. Old menu: {$stats['deleted']} services deleted, {$stats['hidden']} hidden (they have bookings), {$stats['categories_removed']} categories removed.",
            null, $stats + ['images' => $this->images], 'info', ['system', null, 'System']);

        $this->command?->info(sprintf(
            'Price list loaded: %d categories, %d services (%d photos). Old menu: %d services deleted, %d hidden because they have bookings, %d categories removed. Homepage slides: %d relinked, %d hidden.',
            $stats['categories'], $stats['services'], $this->images, $stats['deleted'], $stats['hidden'], $stats['categories_removed'],
            $stats['slides_relinked'], $stats['slides_hidden']
        ));
    }

    /**
     * Homepage slides whose button opens a category that is no longer on the
     * menu: point them at the replacement category, or hide them. Then the
     * bridal slide (the brochure cover) is put first.
     */
    private function fixSlides(array &$stats): void
    {
        foreach (Slider::all() as $slide) {
            // "/services/skin", "https://…/services/skin", "/booking?category=skin"
            if ($slide->is_active && $slide->button_link
                && preg_match('~(/services/|[?&]category=)([a-z0-9-]+)~', $slide->button_link, $m, PREG_OFFSET_CAPTURE)
                && !isset(self::CATEGORIES[$m[2][0]])) {
                if ($new = self::REPLACED_CATEGORIES[$m[2][0]] ?? null) {
                    $slide->button_link = substr_replace($slide->button_link, $new, $m[2][1], strlen($m[2][0]));
                    $stats['slides_relinked']++;
                } else {
                    $slide->is_active = false;
                    $stats['slides_hidden']++;
                }
            }

            if ($slide->isDirty()) {
                $slide->save();
            }
        }

        // Bridal first: it takes position 0, and the others move up if one is there.
        $s = self::BRIDAL_SLIDE;
        $others = Slider::where('title', '!=', $s['title']);
        if ((clone $others)->where('sort_order', 0)->exists()) {
            $others->increment('sort_order');
        }
        $slide = Slider::firstOrNew(['title' => $s['title']]);
        $slide->fill([
            'subtitle'    => $s['subtitle'],
            'button_text' => $s['button_text'],
            'button_link' => $s['button_link'],
            'sort_order'  => 0,
            'is_active'   => true,
        ]);
        if ($path = $this->publishImage($s['image'], 'sliders/home')) {
            $slide->image = $path;
        }
        $slide->save();
    }

    /** Copies a bundled photo to the public disk (once per file) and returns its stored path. */
    private function publishImage(?string $file, string $folder): ?string
    {
        if (!$file) {
            return null;
        }
        if (isset($this->published[$file . '|' . $folder])) {
            return $this->published[$file . '|' . $folder];
        }

        $source = database_path('seeders/menu-images/' . $file);
        if (!is_file($source)) {
            return null;
        }

        $path = $folder . '/' . str_replace('/', '-', $file);
        Storage::disk('public')->put($path, file_get_contents($source));
        $this->images++;

        return $this->published[$file . '|' . $folder] = $path;
    }
}
