<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabby and Tamara cost the provider money, so a NEW activity accepts neither until the provider turns them on (2026_11_13_100000's own comment says so, but it
 * created the columns with default TRUE). Only the default changes: activities that already exist keep what they have, because a row cannot tell "the provider
 * chose this" from "nobody chose". Resetting existing activities is a business decision, not made here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->boolean('allows_tabby')->default(false)->change();
            $table->boolean('allows_tamara')->default(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->boolean('allows_tabby')->default(true)->change();
            $table->boolean('allows_tamara')->default(true)->change();
        });
    }
};
