<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scan_logs', function (Blueprint $table): void {
            $table->string('region')->nullable()->after('country');
            $table->string('district')->nullable()->after('region');
            $table->text('formatted_address')->nullable()->after('district');
        });
    }

    public function down(): void
    {
        Schema::table('scan_logs', function (Blueprint $table): void {
            $table->dropColumn(['region', 'district', 'formatted_address']);
        });
    }
};
