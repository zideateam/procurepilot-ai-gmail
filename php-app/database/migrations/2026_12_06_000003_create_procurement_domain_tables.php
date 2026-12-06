<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->index('organization_id');
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('role_user', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['role_id', 'user_id']);
        });
        Schema::create('gmail_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('gmail_account_email');
            $table->string('label_id')->nullable();
            $table->string('label_name')->default('ProcurePilot/Incoming');
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->string('sync_cursor')->nullable();
            $table->uuid('sync_lease_token')->nullable();
            $table->timestamp('sync_lease_expires_at')->nullable();
            $table->string('status')->default('DISCONNECTED');
            $table->timestamps();
            $table->unique(['organization_id', 'gmail_account_email']);
        });
        Schema::create('gmail_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gmail_connection_id')->constrained()->cascadeOnDelete();
            $table->uuid('lease_token');
            $table->string('cursor_before')->nullable();
            $table->string('cursor_after')->nullable();
            $table->string('status')->default('NEW');
            $table->unsignedInteger('messages_seen')->default(0);
            $table->unsignedInteger('messages_imported')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['gmail_connection_id', 'status']);
        });
        Schema::create('gmail_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gmail_connection_id')->constrained()->cascadeOnDelete();
            $table->string('gmail_message_id');
            $table->string('gmail_thread_id')->nullable();
            $table->string('message_id_header')->nullable();
            $table->timestamp('gmail_internal_at')->nullable();
            $table->string('sender_hash')->nullable();
            $table->string('subject')->nullable();
            $table->string('content_sha256', 64)->nullable();
            $table->string('status')->default('NEW');
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamps();
            $table->unique(['gmail_connection_id', 'gmail_message_id']);
            $table->index(['status', 'next_retry_at']);
        });
        Schema::create('gmail_message_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gmail_message_id')->constrained('gmail_messages')->cascadeOnDelete();
            $table->string('mime_part_id');
            $table->string('mime_type');
            $table->string('charset')->nullable();
            $table->boolean('is_attachment')->default(false);
            $table->text('sanitized_text')->nullable();
            $table->string('content_sha256', 64)->nullable();
            $table->timestamps();
            $table->unique(['gmail_message_id', 'mime_part_id']);
        });
        Schema::create('attachment_metadata', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gmail_message_id')->constrained('gmail_messages')->cascadeOnDelete();
            $table->foreignId('gmail_message_part_id')->nullable()->constrained('gmail_message_parts')->nullOnDelete();
            $table->string('filename');
            $table->string('mime_type');
            $table->unsignedBigInteger('byte_size');
            $table->string('sha256', 64);
            $table->string('storage_key')->nullable();
            $table->string('parse_status')->default('PENDING');
            $table->timestamps();
            $table->unique(['gmail_message_id', 'sha256']);
        });
        Schema::create('ingestion_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gmail_message_id')->constrained('gmail_messages')->cascadeOnDelete();
            $table->uuid('idempotency_key')->unique();
            $table->string('status')->default('NEW');
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->timestamp('leased_until')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique('gmail_message_id');
        });
        Schema::create('processing_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gmail_message_id')->nullable()->constrained('gmail_messages')->nullOnDelete();
            $table->foreignId('ingestion_job_id')->nullable()->constrained()->nullOnDelete();
            $table->string('stage');
            $table->string('error_code');
            $table->text('sanitized_detail')->nullable();
            $table->boolean('retryable')->default(false);
            $table->timestamp('occurred_at');
            $table->timestamps();
        });
        Schema::create('extraction_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gmail_message_id')->constrained('gmail_messages')->cascadeOnDelete();
            $table->string('status')->default('PENDING');
            $table->json('extracted_fields')->nullable();
            $table->json('field_provenance')->nullable();
            $table->json('conflicts')->nullable();
            $table->boolean('human_review_required')->default(true);
            $table->timestamps();
            $table->unique('gmail_message_id');
        });
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('tax_identifier')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['organization_id', 'name']);
        });
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code');
            $table->timestamps();
            $table->unique(['organization_id', 'code']);
        });
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('department');
            $table->string('fiscal_period');
            $table->decimal('allocated_amount', 14, 2);
            $table->decimal('committed_amount', 14, 2)->default(0);
            $table->timestamps();
            $table->unique(['organization_id', 'category_id', 'department', 'fiscal_period'], 'budgets_scope_unique');
        });
        Schema::create('requisitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requester_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('gmail_message_id')->nullable()->constrained('gmail_messages')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference')->unique();
            $table->string('department');
            $table->string('status')->default('DRAFT');
            $table->decimal('estimated_total', 14, 2)->default(0);
            $table->string('currency', 3)->default('BDT');
            $table->boolean('human_review_required')->default(true);
            $table->timestamps();
            $table->unique('gmail_message_id');
            $table->index(['organization_id', 'status']);
        });
        Schema::create('line_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requisition_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_amount', 14, 2)->nullable();
            $table->decimal('line_total', 14, 2)->nullable();
            $table->string('currency', 3)->default('BDT');
            $table->json('source_provenance')->nullable();
            $table->timestamps();
        });
        Schema::create('approval_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requisition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('approver_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('required_role')->default('finance_approver');
            $table->unsignedSmallInteger('step_order');
            $table->string('status')->default('PENDING');
            $table->text('decision_note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['requisition_id', 'step_order']);
        });
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type');
            $table->string('auditable_type');
            $table->unsignedBigInteger('auditable_id');
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->index(['auditable_type', 'auditable_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_events', 'approval_steps', 'line_items', 'requisitions', 'budgets', 'categories', 'suppliers', 'extraction_results', 'processing_errors', 'ingestion_jobs', 'attachment_metadata', 'gmail_message_parts', 'gmail_messages', 'gmail_sync_runs', 'gmail_connections', 'role_user', 'roles'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('organization_id'));
        Schema::dropIfExists('organizations');
    }
};
