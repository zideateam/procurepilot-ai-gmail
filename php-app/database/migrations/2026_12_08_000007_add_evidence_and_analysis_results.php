<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gmail_message_parts', fn (Blueprint $table) => $table->json('source_metadata')->nullable()->after('content_sha256'));
        Schema::table('ingestion_jobs', fn (Blueprint $table) => $table->json('analysis_result')->nullable()->after('workflow_stage'));
    }

    public function down(): void
    {
        Schema::table('ingestion_jobs', fn (Blueprint $table) => $table->dropColumn('analysis_result'));
        Schema::table('gmail_message_parts', fn (Blueprint $table) => $table->dropColumn('source_metadata'));
    }
};
