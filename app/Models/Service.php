<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Service extends Model
{
    protected $fillable = [
        'service_category_id',
        'name',
        'slug',
        'price',
        'price_type',
        'consultation_minutes',
        'duration_minutes',
        'buffer_minutes',
        'description',
        'image',
        'is_active',
        'is_addon',
        'sort_order',
        'advance_type',
        'advance_value',
    ];

    protected $casts = [
        'is_active'        => 'boolean',
        'is_addon'         => 'boolean',
        'price'            => 'decimal:2',
        'duration_minutes' => 'integer',
        'consultation_minutes' => 'integer',
        'advance_value'    => 'decimal:2',
    ];

    public const PRICE_TYPES = ['fixed' => 'Fixed price', 'consultation' => 'Price on consultation'];

    /**
     * Priced per customer (e.g. bridal dressing): customers book a free
     * consultation, and staff turn it into the booking at the agreed price.
     */
    public function needsConsultation(): bool
    {
        return $this->price_type === 'consultation';
    }

    public function consultationMinutes(): int
    {
        return max(5, (int) ($this->consultation_minutes ?: 30));
    }

    /** Length of the slot a booking of this service takes. */
    public function slotMinutes(bool $consultation = false): int
    {
        return $consultation ? $this->consultationMinutes() : (int) $this->duration_minutes;
    }

    /**
     * What customers see instead of a price: the price (and the time the package
     * takes) is agreed at the consultation, so no figure is shown.
     */
    public function consultationPriceLabel(): string
    {
        return 'Price on consultation';
    }

    /**
     * How long it takes, as customers see it: a consultation-priced package
     * shows its consultation, since staff decide the package's own length.
     */
    public function publicDurationLabel(): string
    {
        return $this->needsConsultation() ? $this->consultationMinutes() . ' min consultation' : $this->durationLabel();
    }

    /**
     * "from LKR 2,000.00" for a group of packages: the lowest price today.
     * Consultation-priced packages have no public price, so they don't count.
     */
    public static function fromLabel(iterable $services): string
    {
        $prices = collect($services)
            ->reject(fn (Service $s) => $s->needsConsultation())
            ->map(fn (Service $s) => $s->priceOn());

        return $prices->isEmpty() ? 'price on consultation' : 'from ' . money($prices->min());
    }

    /** Price for staff lists that don't show offers. A consultation package shows its usual price, if one is set. */
    public function priceLabel(): string
    {
        if ($this->needsConsultation()) {
            return (float) $this->price > 0 ? 'Price on consultation (usually ' . money($this->price) . ')' : 'Price on consultation';
        }

        return money($this->price);
    }

    /** The offer this service gets on a date (today by default), if any. */
    public function offerOn(\Carbon\Carbon|string|null $date = null): ?Offer
    {
        return app(\App\Services\OfferPricing::class)->best($this, $date);
    }

    public function discountOn(\Carbon\Carbon|string|null $date = null): float
    {
        return $this->offerOn($date)?->discountOn((float) $this->price) ?? 0.0;
    }

    public function priceOn(\Carbon\Carbon|string|null $date = null): float
    {
        return round((float) $this->price - $this->discountOn($date), 2);
    }

    /**
     * Advance the customer pays before the visit (0 = none). Worked out on the
     * price they're paying, and never more than it.
     */
    public function advanceAmount(?float $price = null): float
    {
        $price ??= (float) $this->price;
        $value = (float) $this->advance_value;

        return match ($this->advance_type) {
            'fixed'   => round(min($price, max(0, $value)), 2),
            'percent' => round($price * min(100, max(0, $value)) / 100, 2),
            default   => 0.0,
        };
    }

    public function requiresAdvance(): bool
    {
        return $this->advanceAmount() > 0;
    }

    public function advanceLabel(): ?string
    {
        // Consultations are free; the advance is asked once the price is agreed.
        if ($this->needsConsultation()) {
            return null;
        }

        $amount = $this->advanceAmount($this->priceOn());

        if ($amount <= 0) {
            return null;
        }

        return $this->advance_type === 'percent'
            ? rtrim(rtrim(number_format((float) $this->advance_value, 2), '0'), '.') . '% advance (' . money($amount) . ')'
            : money($amount) . ' advance';
    }

    public function category()
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }

    /** Products one client's service uses (pivot `quantity`, in the product's unit). */
    public function products()
    {
        return $this->belongsToMany(Product::class)->withPivot('quantity')->withTimestamps();
    }

    /** Services customers can book on their own (excludes add-on only items). */
    public function scopeBookable($query)
    {
        return $query->where('is_active', 1)->where('is_addon', 0);
    }

    public function imageUrl(): ?string
    {
        // asset() follows the address the site is opened on (host, port, sub-folder),
        // unlike the disk URL, which is fixed to APP_URL.
        return $this->image ? asset('storage/' . ltrim($this->image, '/')) : null;
    }

    public function durationLabel(): string
    {
        $m = (int) $this->duration_minutes;
        if ($m < 60) {
            return $m . ' min';
        }

        return intdiv($m, 60) . ' hr' . ($m % 60 ? ' ' . ($m % 60) . ' min' : '');
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'service';
        $slug = $base;
        $i = 2;

        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $i++;
        }

        return $slug;
    }
}
