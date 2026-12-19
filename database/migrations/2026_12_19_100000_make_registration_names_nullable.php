<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Signing up with only a phone number: the name (customer), owner name and business name (provider) are optional at registration.
 * They are filled in later from the profile / provider application (the application still requires the business name before review).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable()->change();
        });

        Schema::table('providers', function (Blueprint $table) {
            $table->string('business_name')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Rows saved without a name get an empty string so the NOT NULL columns can be restored.
        \DB::table('users')->whereNull('name')->update(['name' => '']);
        \DB::table('providers')->whereNull('business_name')->update(['business_name' => '']);

        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable(false)->change();
        });

        Schema::table('providers', function (Blueprint $table) {
            $table->string('business_name')->nullable(false)->change();
        });
    }
};
