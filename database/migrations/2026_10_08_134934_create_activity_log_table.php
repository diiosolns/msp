<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->string('log_name', 191)->nullable()->index();
            $table->text('description');
            // Subject polymorphic relationship
            $table->string('subject_type', 191)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
        
            $table->index(
                ['subject_type', 'subject_id'],
                'activity_subject_idx'
            );
        
            $table->string('event')->nullable();
            // Causer polymorphic relationship
            $table->string('causer_type', 191)->nullable();
            $table->unsignedBigInteger('causer_id')->nullable();
            $table->index(
                ['causer_type', 'causer_id'],
                'activity_causer_idx'
            );
            $table->json('attribute_changes')->nullable();
            $table->json('properties')->nullable();
            $table->timestamps();
        });
    }
};
