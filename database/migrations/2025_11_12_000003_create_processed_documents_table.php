<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('processed_documents', function (Blueprint $table) {
            $table->id();
            $table->string('target');
            $table->string('source_name')->nullable();
            $table->string('file_name');
            $table->string('format', 10)->default('docx');
            $table->json('data')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('processed_documents');
    }
};


