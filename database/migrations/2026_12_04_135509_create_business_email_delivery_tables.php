<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_submissions', function (Blueprint $table): void {
            $table->uuid('submission_token')->nullable()->unique();
            $table->string('submission_fingerprint', 64)->nullable();
        });

        Schema::create('business_emails', function (Blueprint $table): void {
            $table->id();
            $table->string('event_key', 120)->unique();
            $table->string('mailer', 20);
            $table->string('template', 20);
            $table->string('reference', 80)->nullable()->index();
            $table->string('recipient', 254);
            $table->string('sender', 254);
            $table->string('subject', 180);
            $table->text('content')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->string('failure', 200)->nullable();
            $table->timestamps();
            $table->index(['status', 'available_at', 'id']);
        });

        Schema::create('business_email_attempts', function (Blueprint $table): void {
            $table->id();
            $table->string('mailer', 20);
            $table->timestamp('attempted_at');
            $table->index(['mailer', 'attempted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_email_attempts');
        Schema::dropIfExists('business_emails');
        Schema::table('contact_submissions', function (Blueprint $table): void {
            $table->dropUnique(['submission_token']);
            $table->dropColumn(['submission_token', 'submission_fingerprint']);
        });
    }
};
