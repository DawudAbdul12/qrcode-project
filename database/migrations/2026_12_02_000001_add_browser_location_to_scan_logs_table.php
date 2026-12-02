<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scan_logs', function (Blueprint $table): void {
            $table->decimal('latitude', 10, 7)->nullable()->after('city');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->decimal('location_accuracy', 10, 2)->nullable()->after('longitude');
            $table->string('location_status', 20)->nullable()->after('location_accuracy');
            $table->timestamp('location_captured_at')->nullable()->after('location_status');
        });
    }

    public function down(): void
    {
        Schema::table('scan_logs', function (Blueprint $table): void {
            $table->dropColumn([
                'latitude',
                'longitude',
                'location_accuracy',
                'location_status',
                'location_captured_at',
            ]);
        });
    }
};
