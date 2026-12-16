<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which app a push token belongs to: `customer` or `provider`. One person can have both accounts (and both apps), and a message for their CUSTOMER account must not light up the
 * PROVIDER app. NULL (every row that exists today) means "unknown": it keeps receiving whatever is sent to the user, as before, until that app registers its token again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->string('account', 16)->nullable()->after('platform');
            $table->index(['user_id', 'account']);
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'account']);
            $table->dropColumn('account');
        });
    }
};
