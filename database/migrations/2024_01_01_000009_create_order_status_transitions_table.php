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
        Schema::create('order_status_transitions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->string('reason', 255)->nullable();
            $table->unsignedBigInteger('by_user_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
            
            $table->foreign('order_id')->references('id')->on('orders')->onDelete('cascade');
            $table->foreign('by_user_id')->references('id')->on('users')->onDelete('restrict');
            $table->index('order_id');
            $table->index(['order_id', 'created_at']);
            $table->index('by_user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_status_transitions');
    }
};
