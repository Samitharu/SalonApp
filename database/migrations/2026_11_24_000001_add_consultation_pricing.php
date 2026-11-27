<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Packages priced on consultation (e.g. bridal dressing): the customer books a
 * short consultation first, and staff later turn it into the real booking at
 * the price agreed with the customer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->string('price_type', 20)->default('fixed')->after('price');   // fixed | consultation
            $table->unsignedSmallInteger('consultation_minutes')->default(30)->after('price_type');
        });

        Schema::table('appointments', function (Blueprint $table) {
            // A consultation for its service: short, free, no offer, no stock used.
            $table->boolean('is_consultation')->default(false)->after('service_id');
            // Price agreed with the customer; replaces the service's price (and any offer).
            $table->decimal('agreed_price', 10, 2)->nullable()->after('discount_amount');
            // The consultation this booking came from.
            $table->foreignId('consultation_id')->nullable()->after('agreed_price')->constrained('appointments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('consultation_id');
            $table->dropColumn(['is_consultation', 'agreed_price']);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['price_type', 'consultation_minutes']);
        });
    }
};
