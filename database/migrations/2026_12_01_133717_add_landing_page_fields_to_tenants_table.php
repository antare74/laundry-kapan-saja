<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('tagline', 160)->nullable()->after('phone_wa');
            $table->text('about_text')->nullable()->after('tagline');
            $table->string('operating_hours', 100)->nullable()->after('about_text');
            $table->string('instagram_handle', 80)->nullable()->after('operating_hours');
            $table->string('accent_color', 20)->default('blue')->after('instagram_handle');
            $table->boolean('landing_enabled')->default(true)->after('accent_color');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'tagline',
                'about_text',
                'operating_hours',
                'instagram_handle',
                'accent_color',
                'landing_enabled',
            ]);
        });
    }
};
