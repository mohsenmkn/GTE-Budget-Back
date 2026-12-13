<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_proposal_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_proposal_id')->constrained('budget_proposals')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->string('unit', 50)->nullable();
            $table->decimal('quantity', 18, 3);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('amount', 18, 2);
            $table->timestamps();
            $table->index(['budget_proposal_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_proposal_items');
    }
};
