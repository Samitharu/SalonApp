<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ServiceCategory;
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

    public function test_every_bridal_package_is_priced_on_consultation(): void
    {
        Storage::fake('public');
        $this->seedMenu();

        $bridal = Service::whereHas('category', fn ($q) => $q->where('slug', 'bridal'))->get();
        $this->assertCount(9, $bridal);
        $this->assertTrue($bridal->every(fn (Service $s) => $s->needsConsultation()));
        // Nothing outside bridal is.
        $this->assertSame(9, Service::where('price_type', 'consultation')->count());

        $this->get('/services/bridal')->assertOk()->assertSee('Price on consultation')->assertDontSee('65,000');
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
