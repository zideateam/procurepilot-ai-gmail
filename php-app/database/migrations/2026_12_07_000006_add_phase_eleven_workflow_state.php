<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ingestion_jobs', fn (Blueprint $table) => $table
            ->string('workflow_stage')
            ->default('GMAIL_FETCHED')
            ->after('status'));
    }

    public function down(): void
    {
        Schema::table('ingestion_jobs', fn (Blueprint $table) => $table->dropColumn('workflow_stage'));
    }
};
