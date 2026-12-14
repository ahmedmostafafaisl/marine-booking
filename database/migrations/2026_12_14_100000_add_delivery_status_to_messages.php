<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A message is SENT when it is saved, DELIVERED when the other side's app has received it and READ when they opened it. `read_at` already existed;
 * `delivered_at` is new. A message that was read before this column existed counts as delivered when it was read.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('messages', 'delivered_at')) {
            Schema::table('messages', function (Blueprint $table) {
                $table->timestamp('delivered_at')->nullable()->after('read_at');
            });
            DB::table('messages')->whereNotNull('read_at')->update(['delivered_at' => DB::raw('read_at')]);
        }

        Schema::table('conversations', function (Blueprint $table) {
            $table->index(['provider_id', 'last_message_at'], 'conversations_provider_last_message_index');
        });
    }

    public function down(): void
    {
        Schema::table('conversations', fn (Blueprint $t) => $t->dropIndex('conversations_provider_last_message_index'));

        if (Schema::hasColumn('messages', 'delivered_at')) {
            Schema::table('messages', fn (Blueprint $t) => $t->dropColumn('delivered_at'));
        }
    }
};
