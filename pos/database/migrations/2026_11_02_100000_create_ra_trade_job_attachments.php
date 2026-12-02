<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        if (Schema::hasTable('ra_trade_job_attachments')) return;
        Schema::create('ra_trade_job_attachments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_id')->index();
            $table->unsignedBigInteger('uploaded_by');
            $table->string('original_name', 180);
            $table->string('stored_name', 80)->unique();
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->string('caption', 300)->nullable();
            $table->timestamps();
        });
    }
    public function down(): void {
        // Deliberately preserve evidence on rollback; manual documented data-retention action required.
    }
};
