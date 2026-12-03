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
        Schema::create('sifen_certificates', function (Blueprint $table) {
            $table->id();
            $table->string('path');
            $table->text('password');
            $table->date('expiration_date')->nullable();
            $table->nullableMorphs('certificable');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sifen_cscs', function (Blueprint $table) {
            $table->id();
            $table->char('csc_id', 4);
            $table->text('code');
            $table->boolean('test')->default(true);
            $table->nullableMorphs('cscable');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sifen_stamps', function (Blueprint $table) {
            $table->id();
            $table->string('number', 8);
            $table->date('start_date');
            $table->char('establishment', 3);
            $table->char('emission_point', 3);
            $table->string('document_type');
            $table->unsignedInteger('next_number')->default(1);
            $table->nullableMorphs('stampable');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sifen_listings', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code');
            $table->json('data')->nullable();
            $table->string('type');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['code', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sifen_certificates');
        Schema::dropIfExists('sifen_cscs');
        Schema::dropIfExists('sifen_stamps');
        Schema::dropIfExists('sifen_listings');
    }
};
