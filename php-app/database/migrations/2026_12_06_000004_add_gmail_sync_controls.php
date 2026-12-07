<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gmail_connections', function (Blueprint $table) {
            $table->unsignedSmallInteger('first_sync_window_days')->default(30)->after('label_name');
            $table->unsignedInteger('per_run_message_cap')->default(100)->after('first_sync_window_days');
            $table->timestamp('historical_import_confirmed_at')->nullable()->after('sync_cursor');
        });
    }

    public function down(): void
    {
        Schema::table('gmail_connections', fn (Blueprint $table) => $table->dropColumn(['first_sync_window_days', 'per_run_message_cap', 'historical_import_confirmed_at']));
    }
};
