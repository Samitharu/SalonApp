<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Appointment;
use App\Models\BusinessHour;
use App\Models\Offer;
use App\Models\Product;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Staff;
use App\Models\StockMovement;
use App\Services\BookingService;
use App\Services\InventoryService;
use App\Services\OfferPricing;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Packages priced on consultation (bridal dressing): customers book a free
 * consultation and are sent to WhatsApp; staff then turn it into the real
 * booking at the price agreed with the customer.
 */
class ConsultationTest extends TestCase
{
    use RefreshDatabase;

    private Service $bridal;
    private Service $haircut;
    private Staff $amaya;
    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('next monday 10:00', config('app.timezone')));
        for ($d = 0; $d <= 6; $d++) {
            BusinessHour::create(['day_of_week' => $d, 'open_time' => '08:00:00', 'close_time' => '20:00:00', 'is_closed' => false]);
        }
        $this->amaya = Staff::create(['name' => 'Amaya', 'is_active' => true]);
        $this->bridal = Service::create([
            'name' => 'Kandyan Bridal Dressing', 'slug' => 'kandyan', 'price' => 0, 'price_type' => 'consultation', 'consultation_minutes' => 30,
            'duration_minutes' => 300, 'buffer_minutes' => 30, 'advance_type' => 'percent', 'advance_value' => 30, 'is_active' => true,
        ]);
        $this->haircut = Service::create(['name' => 'Haircut', 'slug' => 'cut', 'price' => 2000, 'duration_minutes' => 30, 'is_active' => true]);
        $this->date = now()->addDays(3)->toDateString();

        foreach (['salon_name' => 'Falothes', 'whatsapp' => '0775867347', 'auto_confirm' => '1'] as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
        setting('__flush');
    }

    private function admin(): static
    {
        return $this->actingAs(Admin::firstOrCreate(['email' => 'o@s.lk'], ['name' => 'Owner', 'is_owner' => true, 'password' => Hash::make('secret123')]), 'admin');
    }

    private function bookOnline(array $over = [])
    {
        return $this->postJson(route('booking.store'), array_merge([
            'name' => 'Dilini Perera', 'phone' => '0771234567', 'email' => 'dilini@example.com',
            'service_id' => $this->bridal->id, 'date' => $this->date, 'start_time' => '10:00',
        ], $over));
    }

    private function consultation(): Appointment
    {
        $this->bookOnline()->assertOk();

        return Appointment::where('is_consultation', true)->latest('id')->firstOrFail();
    }

    private function convert(Appointment $consultation, array $over = [])
    {
        return $this->admin()->post(route('admin.appointments.store'), array_merge([
            'consultation_id' => $consultation->id, 'kind' => 'full', 'agreed_price' => 85000,
            'name' => 'Dilini Perera', 'phone' => '0771234567', 'email' => 'dilini@example.com',
            'service_id' => $this->bridal->id, 'date' => now()->addDays(20)->toDateString(), 'start_time' => '08:00',
            'staff_id' => $this->amaya->id, 'type' => 'phone',
        ], $over));
    }

    // â”€â”€ WhatsApp â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_whatsapp_numbers_are_put_in_international_form(): void
    {
        $this->assertSame('94775867347', whatsapp_number('0775867347'));
        $this->assertSame('94775867347', whatsapp_number('94775867347'));
        $this->assertSame('94775867347', whatsapp_number('+94 77 586 7347'));
        $this->assertSame('94775867347', whatsapp_number('0094775867347'));
        $this->assertNull(whatsapp_number('123'));
        $this->assertSame('https://wa.me/94775867347', whatsapp_url());

        // The site footer used the raw local number, which wa.me can't open.
        $this->get('/')->assertSee('https://wa.me/94775867347', false)->assertDontSee('https://wa.me/0775867347', false);
    }

    // â”€â”€ Customers book a free consultation â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_online_booking_of_a_consultation_priced_package_books_a_free_consultation(): void
    {
        // An offer on everything must not touch a consultation.
        $offer = Offer::create(['name' => 'Festive', 'discount_type' => 'percent', 'discount_value' => 20,
            'starts_on' => now()->toDateString(), 'ends_on' => now()->addDays(10)->toDateString(), 'applies_to' => 'all']);
        app(OfferPricing::class)->flush();

        $res = $this->bookOnline()->assertOk()->assertJson([
            'success' => true, 'consultation' => true, 'price' => 'Free consultation', 'advance' => null,
            'start' => '10:00', 'end' => '10:30', 'service' => 'Kandyan Bridal Dressing consultation', 'offer' => null,
        ]);

        $a = Appointment::firstOrFail();
        $this->assertTrue($a->is_consultation);
        $this->assertSame('confirmed', $a->status, 'Auto-confirm applies: a consultation needs no advance.');
        $this->assertNull($a->offer_id);
        $this->assertSame(0.0, $a->total());
        $this->assertSame(0.0, $a->advanceRequired());
        $this->assertSame('30 min consultation', $a->durationLabel());

        // The WhatsApp link opens a chat with the salon, reference already typed.
        $wa = $res->json('whatsapp');
        $this->assertStringStartsWith('https://wa.me/94775867347?text=', $wa);
        $this->assertStringContainsString($a->appointment_no, urldecode($wa));
        $this->assertStringContainsString('Kandyan Bridal Dressing', urldecode($wa));

        $this->assertNotNull($offer->id);
    }

    public function test_consultation_slots_use_the_consultation_length_without_cleanup(): void
    {
        $slots = fn (int $serviceId) => collect($this->getJson(route('booking.slots', ['service_id' => $serviceId, 'date' => $this->date]))->json())->pluck('start');

        // The 5-hour package can't start after 15:00; its 30-minute consultation can start at 19:30.
        $this->assertTrue($slots($this->bridal->id)->contains('19:30'));

        // The consultation leaves no 30-minute cleanup gap behind it.
        $this->bookOnline(['start_time' => '10:00'])->assertOk();
        $this->bookOnline(['phone' => '0772222222', 'start_time' => '10:30'])->assertOk()->assertJson(['start' => '10:30']);
    }

    public function test_booking_pages_show_the_consultation_instead_of_a_price_or_length(): void
    {
        // A usual price is for staff only; customers never see it, nor the package's 5 hours.
        $this->bridal->update(['price' => 50000]);

        foreach (['/', '/services', '/booking'] as $page) {
            $this->get($page)->assertOk()->assertDontSee(money(50000))->assertDontSee('5 hr');
        }

        $this->get('/services')->assertSee('Price on consultation')->assertSee('30 min consultation')->assertSee('Book consultation');
        $this->get('/booking')->assertSee('Free 30-min consultation first')->assertSee('Free consultation');

        $this->assertSame('Price on consultation (usually ' . money(50000) . ')', $this->bridal->fresh()->priceLabel(), 'Staff still see it.');
        $this->assertSame('price on consultation', Service::fromLabel([$this->bridal]));
        $this->assertSame('from ' . money(2000), Service::fromLabel([$this->bridal, $this->haircut]));
    }

    public function test_manage_page_sends_the_customer_to_whatsapp(): void
    {
        $a = $this->consultation();

        $this->post(route('booking.lookup'), ['reference' => $a->appointment_no, 'phone' => '0771234567']);
        $this->get(route('booking.manage'))->assertOk()
            ->assertSee('Free consultation')
            ->assertSee('Chat with us on WhatsApp')
            ->assertSee('https://wa.me/94775867347?text=', false);
    }

    // â”€â”€ Staff turn it into the real booking â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public function test_staff_turn_a_consultation_into_the_booking_at_the_agreed_price(): void
    {
        $consult = $this->consultation();

        $this->admin()->get(route('admin.appointments.show', $consult))->assertOk()->assertSee('Turn into booking');
        $this->get(route('admin.appointments.create', ['consultation' => $consult->id]))->assertOk()
            ->assertSee('Book the package')->assertSee($consult->appointment_no)->assertSee('Dilini Perera');

        $this->convert($consult)->assertSessionHasNoErrors()->assertSessionHas('success');

        $booking = Appointment::where('consultation_id', $consult->id)->firstOrFail();
        $this->assertFalse($booking->is_consultation);
        $this->assertSame(85000.0, $booking->total());
        $this->assertSame(25500.0, $booking->advanceRequired(), '30% advance of the agreed price.');
        $this->assertSame('08:00:00', $booking->slot_start);
        $this->assertSame('13:00:00', $booking->slot_end, 'The full 5-hour package.');
        $this->assertSame((int) $consult->customer_id, (int) $booking->customer_id);

        $consult->refresh();
        $this->assertSame('completed', $consult->status);
        $this->assertTrue($consult->convertedBooking->is($booking));
        $this->assertFalse($consult->canConvert());

        // Pages link the two.
        $this->get(route('admin.appointments.show', $consult))->assertSee($booking->appointment_no)->assertDontSee('Turn into booking');
        $this->get(route('admin.appointments.show', $booking))->assertSee($consult->appointment_no)->assertSee('agreed price');

        // Reports' SQL total agrees with the model.
        $sql = (float) Appointment::query()->withBillTotals()->sum(DB::raw(Appointment::BILL_TOTAL_SQL));
        $this->assertSame(85000.0, $sql);
    }

    public function test_a_consultation_can_only_be_turned_into_one_booking(): void
    {
        $consult = $this->consultation();

        $this->convert($consult)->assertSessionHasNoErrors();
        $this->convert($consult, ['date' => now()->addDays(21)->toDateString()])->assertSessionHas('error');
        $this->assertSame(1, Appointment::where('consultation_id', $consult->id)->count());

        $this->get(route('admin.appointments.create', ['consultation' => $consult->id]))->assertRedirect(route('admin.appointments.index'));
    }

    public function test_turning_into_a_booking_needs_the_agreed_price(): void
    {
        $consult = $this->consultation();

        $this->convert($consult, ['agreed_price' => ''])->assertSessionHasErrors('agreed_price');
        $this->assertSame(0, Appointment::where('consultation_id', $consult->id)->count());
        $this->assertSame('confirmed', $consult->fresh()->status);
    }

    public function test_cancelled_consultations_cannot_be_turned_into_bookings(): void
    {
        $consult = $this->consultation();
        $consult->update(['status' => 'cancelled']);

        $this->convert($consult)->assertSessionHas('error');
        $this->assertSame(0, Appointment::where('consultation_id', $consult->id)->count());
    }

    public function test_staff_can_book_a_consultation_or_the_package_directly_by_phone(): void
    {
        $base = ['name' => 'Phone Caller', 'phone' => '0712345678', 'email' => 'c@example.com', 'service_id' => $this->bridal->id,
            'date' => $this->date, 'start_time' => '11:00', 'type' => 'phone'];

        $this->admin()->post(route('admin.appointments.store'), $base + ['kind' => 'consultation'])->assertSessionHasNoErrors();
        $c = Appointment::latest('id')->first();
        $this->assertTrue($c->is_consultation);
        $this->assertSame('11:30:00', $c->slot_end);

        $this->post(route('admin.appointments.store'), array_merge($base, ['phone' => '0719999999', 'kind' => 'full', 'start_time' => '14:00']))
            ->assertSessionHasErrors('agreed_price');

        // Slots follow the service length by default, so the 5-hour package starts at 08:00, 13:00…
        $this->post(route('admin.appointments.store'), array_merge($base, ['phone' => '0719999999', 'kind' => 'full', 'agreed_price' => 70000, 'start_time' => '13:00']))
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $full = Appointment::latest('id')->first();
        $this->assertFalse($full->is_consultation);
        $this->assertSame(70000.0, $full->total());
        $this->assertSame('18:00:00', $full->slot_end);

        // Admin slots follow the kind and the length staff set; staff pick any half hour.
        $slots = fn (string $kind, ?int $minutes = null) => collect($this->getJson(route('admin.appointments.slots', array_filter([
            'service_id' => $this->bridal->id, 'date' => now()->addDays(4)->toDateString(), 'kind' => $kind, 'minutes' => $minutes,
        ])))->json())->pluck('start');
        $this->assertTrue($slots('full')->contains('08:30'));
        $this->assertFalse($slots('full')->contains('16:00'), 'Five hours from 16:00 runs past closing.');
        $this->assertTrue($slots('full', 120)->contains('16:00'), 'A two-hour package fits.');
        $this->assertTrue($slots('consultation')->contains('19:30'));
    }

    public function test_staff_decide_how_long_the_package_takes(): void
    {
        $consult = $this->consultation();

        $this->convert($consult, ['duration_minutes' => 180, 'start_time' => '09:30'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $booking = Appointment::where('consultation_id', $consult->id)->firstOrFail();
        $this->assertSame('09:30:00', $booking->slot_start);
        $this->assertSame('12:30:00', $booking->slot_end);
        $this->assertSame('3 hr', $booking->durationLabel());

        // Moving it keeps that length, on the admin screen and the customer's.
        $date = now()->addDays(25)->toDateString();
        $admin = collect($this->getJson(route('admin.appointments.slots', ['service_id' => $this->bridal->id, 'date' => $date, 'ignore' => $booking->id]))->json());
        $this->assertSame('11:00', $admin->firstWhere('start', '08:00')['end']);

        $this->post(route('admin.appointments.reschedule.save', $booking), ['service_id' => $this->bridal->id, 'date' => $date, 'start_time' => '10:30'])
            ->assertSessionMissing('error');
        $booking->refresh();
        $this->assertSame('10:30:00', $booking->slot_start);
        $this->assertSame('13:30:00', $booking->slot_end);
        $this->assertSame(85000.0, $booking->total());

        // Out-of-range lengths are refused.
        $this->bookOnline(['phone' => '0772222222', 'start_time' => '15:00'])->assertOk();
        $other = Appointment::where('is_consultation', true)->latest('id')->firstOrFail();
        $this->convert($other, ['duration_minutes' => 2000])->assertSessionHasErrors('duration_minutes');
    }

    public function test_rescheduling_keeps_the_consultation_or_the_agreed_price(): void
    {
        $consult = $this->consultation();

        // Moving the consultation keeps it a 30-minute consultation.
        $moved = BookingService::reschedule($consult, $this->bridal, $this->date, '15:00', null, 'admin');
        $this->assertTrue($moved->is_consultation);
        $this->assertSame('15:30:00', $moved->slot_end);

        $this->convert($moved)->assertSessionHasNoErrors();
        $booking = Appointment::where('consultation_id', $consult->id)->firstOrFail();

        // Moving the booking to another date keeps the agreed price and length.
        $moved = BookingService::reschedule($booking, $this->bridal, now()->addDays(22)->toDateString(), '13:00', null, 'admin');
        $this->assertSame(85000.0, $moved->total());
        $this->assertSame('18:00:00', $moved->slot_end);

        // Another service drops the agreed price.
        $moved = BookingService::reschedule($moved, $this->haircut, now()->addDays(22)->toDateString(), '09:00', null, 'admin');
        $this->assertNull($moved->agreed_price);
        $this->assertSame(2000.0, $moved->total());
    }

    public function test_completing_a_consultation_uses_no_stock(): void
    {
        $pack = Product::create(['name' => 'Bridal kit', 'unit' => 'packet', 'uses_per_unit' => 1]);
        InventoryService::open($pack, 10);
        $this->bridal->products()->sync([$pack->id => ['quantity' => 1]]);

        $consult = $this->consultation();
        $consult->update(['status' => 'completed', 'completed_at' => now()]);

        $this->assertSame(0, StockMovement::where('appointment_id', $consult->id)->count());
    }

    public function test_admin_can_set_a_service_to_price_on_consultation(): void
    {
        $this->admin()->post(route('admin.services.store'), [
            'name' => 'Indian Bridal Dressing', 'price_type' => 'consultation', 'price' => '', 'consultation_minutes' => 45,
            'duration_minutes' => 300, 'advance_type' => 'fixed', 'advance_value' => 20000, 'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $s = Service::where('name', 'Indian Bridal Dressing')->firstOrFail();
        $this->assertTrue($s->needsConsultation());
        $this->assertSame(45, $s->consultationMinutes());
        $this->assertSame('Price on consultation', $s->priceLabel());

        // A fixed price still needs a price.
        $this->post(route('admin.services.store'), ['name' => 'Trim', 'price_type' => 'fixed', 'price' => '', 'duration_minutes' => 30, 'is_active' => 1])
            ->assertSessionHasErrors('price');
    }
}
