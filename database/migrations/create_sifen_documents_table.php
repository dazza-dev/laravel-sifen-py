<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sifen_batches', function (Blueprint $table) {
            $table->id();
            $table->string('document_type');
            $table->string('batch_number')->nullable()->index();
            $table->string('status');
            $table->string('code')->nullable();
            $table->string('message')->nullable();
            $table->unsignedSmallInteger('checks')->default(0);
            $table->timestamp('checked_at')->nullable();
            $table->nullableMorphs('batchable');
            $table->timestamps();
        });

        Schema::create('sifen_documents', function (Blueprint $table) {
            $table->id();
            $table->string('document_type');
            $table->char('cdc', 44)->unique();
            $table->string('number');
            $table->string('status');
            $table->string('authorization_number')->nullable();
            $table->json('messages')->nullable();
            $table->string('qr_url', 600);
            $table->string('xml_path')->nullable();
            $table->foreignId('sifen_batch_id')->nullable()->constrained('sifen_batches')->nullOnDelete();
            $table->nullableMorphs('documentable');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sifen_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_type');
            $table->string('event_id');
            $table->char('cdc', 44)->nullable()->index();
            $table->string('status');
            $table->json('messages')->nullable();
            $table->string('xml_path')->nullable();
            $table->nullableMorphs('eventable');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sifen_events');
        Schema::dropIfExists('sifen_documents');
        Schema::dropIfExists('sifen_batches');
    }
};
