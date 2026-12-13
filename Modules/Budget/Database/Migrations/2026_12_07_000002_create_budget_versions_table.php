<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_cycle_id')->constrained('budget_cycles')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('code', 50);
            $table->string('status', 20)->default('draft')->index();
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['budget_cycle_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_versions');
    }
};
