<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What an activity includes or excludes, in Arabic too: a new nullable `description_ar` next to `description` (which is not touched). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_inclusions', function (Blueprint $table) {
            $table->string('description_ar')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('activity_inclusions', function (Blueprint $table) {
            $table->dropColumn('description_ar');
        });
    }
};
