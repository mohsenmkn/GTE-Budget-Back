<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_scenarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_version_id')->constrained('budget_versions')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('status', 20)->default('draft')->index();
            $table->text('assumptions')->nullable();
            $table->timestamps();
            $table->unique(['budget_version_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_scenarios');
    }
};
