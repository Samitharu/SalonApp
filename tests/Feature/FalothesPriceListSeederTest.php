<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Slider;
use Database\Seeders\FalothesMenuSeeder;
use Database\Seeders\FalothesPriceListSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FalothesPriceListSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedMenu(): void
    {
        $this->seed(FalothesPriceListSeeder::class);
    }

    public function test_it_loads_the_brochure_prices_and_categories(): void
    {
        Storage::fake('public');
        $this->seedMenu();

        $this->assertSame(array_keys(FalothesPriceListSeeder::CATEGORIES),
            ServiceCategory::orderBy('sort_order')->pluck('slug')->all());
        $this->assertSame(count(FalothesPriceListSeeder::services()), Service::count(), 'Every slug is unique.');

        $price = fn (string $name) => (float) Service::where('name', $name)->firstOrFail()->price;
        $this->assertSame(4200.0, $price('Biotique Clean Up'));
        $this->assertSame(12900.0, $price('Falo 11-in-1 Ultra Pro Hydra Gold Facial'));
        $this->assertSame(10000.0, $price('Full Body Waxing – Hot Wax'));
        $this->assertSame(11000.0, $price('Full Body Waxing – Hard Wax'));
        $this->assertSame(1200.0, $price('Under Arms Waxing – Hot Wax'));
        $this->assertSame(990.0, $price('Eyebrow + Upper Lip Waxing – Hot Wax'));
        $this->assertSame(43000.0, $price('Blonde Highlights – Long (below chest)'));
        $this->assertSame(24000.0, $price('Keratin Treatment – Medium (shoulder to chest)'));
        $this->assertSame(7500.0, $price('Polygel Full Set Extension + Gel Colour'));
        $this->assertSame(1500.0, $price('Skin Fade'));

        // Nail art and the jelly soak are add-ons, not booked on their own.
        $this->assertTrue(Service::where('name', 'Jelly Soak')->first()->is_addon);
        $this->assertTrue(Service::where('name', 'Gel Nail Art (per nail)')->first()->is_addon);

        // Photos are copied to the public disk.
        $facial = ServiceCategory::where('slug', 'facial-treatments')->first();
        Storage::disk('public')->assertExists($facial->image);
    }

    public function test_only_the_brochure_is_on_the_menu_so_bridal_is_removed(): void
    {
        Storage::fake('public');
        // The earlier menu, with bridal and its slides.
        $this->seed(FalothesMenuSeeder::class);
        Slider::create(['title' => 'Beauty beyond the everyday', 'subtitle' => 'Hair, skin, nails and bridal, by a team that takes its time with you.', 'button_link' => '/booking', 'is_active' => true]);
        Slider::create(['title' => 'Your day, your look', 'button_text' => 'Bridal packages', 'button_link' => '/services/bridal', 'is_active' => true]);
        Slider::create(['title' => 'Time just for you', 'button_text' => 'Skin care', 'button_link' => '/services/skin', 'is_active' => true]);
        $kandyan = Service::where('slug', 'kandyan-bridal-dressing')->firstOrFail();
        $customer = Customer::create(['name' => 'Dilini', 'phone' => '0771234567']);
        Appointment::create(['appointment_no' => 'APT-BRIDE', 'customer_id' => $customer->id, 'service_id' => $kandyan->id,
            'appointment_date' => now()->addDays(20)->toDateString(), 'slot_start' => '08:00:00', 'slot_end' => '13:00:00',
            'status' => 'confirmed', 'type' => 'online', 'payment_status' => 'unpaid']);

        $this->seedMenu();

        $this->assertArrayNotHasKey('bridal', FalothesPriceListSeeder::CATEGORIES);
        $this->assertSame(0, Service::where('is_active', true)->where('name', 'like', '%Bridal%')->count());
        $this->assertSame(0, Service::where('is_active', true)->where('price_type', 'consultation')->count());
        $this->assertFalse($kandyan->fresh()->is_active, 'A booked bridal package is hidden, so the booking survives.');
        $this->assertNull(Service::where('slug', 'groom-dressing')->first(), 'Unbooked bridal packages are deleted.');
        $this->assertFalse(ServiceCategory::where('slug', 'bridal')->value('is_active'));

        $this->get('/services/bridal')->assertNotFound();
        $this->get('/services')->assertOk()->assertDontSee('Kandyan Bridal Dressing')->assertDontSee('Price on consultation');

        // Slides: bridal hidden, skin points at facials, text no longer mentions bridal.
        $this->assertFalse(Slider::where('title', 'Your day, your look')->value('is_active'));
        $this->assertSame('/services/facial-treatments', Slider::where('title', 'Time just for you')->value('button_link'));
        $this->assertStringNotContainsString('bridal', Slider::where('title', 'Beauty beyond the everyday')->value('subtitle'));
        $this->get('/')->assertOk()->assertDontSee('Your day, your look')->assertDontSee('/services/bridal');
        $this->get('/services/facial-treatments')->assertOk();
    }

    public function test_the_old_menu_is_removed_but_booked_services_are_only_hidden(): void
    {
        Storage::fake('public');
        $oldCat = ServiceCategory::create(['name' => 'Make-up', 'slug' => 'makeup', 'is_active' => true]);
        $unused = Service::create(['service_category_id' => $oldCat->id, 'name' => 'Party Make-up', 'slug' => 'party-make-up', 'price' => 7500, 'duration_minutes' => 60, 'is_active' => true]);
        $booked = Service::create(['service_category_id' => $oldCat->id, 'name' => 'Saree Draping', 'slug' => 'saree-draping', 'price' => 2500, 'duration_minutes' => 30, 'is_active' => true]);
        $same = Service::create(['name' => 'Eyebrow Threading', 'slug' => 'eyebrow-threading', 'price' => 500, 'duration_minutes' => 10, 'is_active' => true]);
        $customer = Customer::create(['name' => 'Dilini', 'phone' => '0771234567']);
        foreach ([$booked, $same] as $i => $s) {
            Appointment::create(['appointment_no' => 'APT-OLD' . $i, 'customer_id' => $customer->id, 'service_id' => $s->id,
                'appointment_date' => now()->subDays(5)->toDateString(), 'slot_start' => '10:00:00', 'slot_end' => '10:30:00',
                'status' => 'completed', 'type' => 'online', 'payment_status' => 'paid']);
        }

        $this->seedMenu();

        $this->assertNull(Service::find($unused->id), 'Unused old services are deleted.');
        $this->assertFalse(Service::find($booked->id)->is_active, 'Booked old services are hidden, so their bookings survive.');
        $this->assertSame(2, Appointment::count());
        $this->assertFalse(ServiceCategory::find($oldCat->id)->is_active);

        // A service on both menus is updated in place and keeps its history.
        $same->refresh();
        $this->assertSame(600.0, (float) $same->price);
        $this->assertTrue($same->is_active);

        $this->get('/services')->assertOk()->assertDontSee('Saree Draping')->assertDontSee('Party Make-up')->assertSee('Falo The Nature Full Body Scrub');

        // Running it again changes nothing.
        $count = Service::count();
        $this->seedMenu();
        $this->assertSame($count, Service::count());
    }
}
