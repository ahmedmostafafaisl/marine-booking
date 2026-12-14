<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A provider account that was closed is soft deleted and stays (its activities, bookings and wallet entries refer to it). The person may apply again later, and that makes a new
 * provider row for the same user, so `user_id` can no longer be unique. Only ONE row per user is ever live: the closed ones are soft deleted and not seen by any query.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table) {
            // MySQL and MariaDB keep the foreign key on user_id alive with the unique index, so a plain index is made FIRST and the unique one dropped after it.
            $table->index('user_id');
        });

        Schema::table('providers', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
        });
    }

    public function down(): void
    {
        Schema::table('providers', function (Blueprint $table) {
            $table->unique('user_id');
        });

        Schema::table('providers', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
        });
    }
};
