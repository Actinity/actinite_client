<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ac_published_relations', function (Blueprint $table) {
            $table->id();
            $table->string('r_name');
            $table->unsignedBigInteger('r_from');
            $table->unsignedBigInteger('r_to');
            $table->unsignedBigInteger('r_order')->default(0);

            $table->unique(['r_from', 'r_name', 'r_to']);

            $table->index(['r_to', 'r_name']);

            $table->foreign('r_from')
                ->references('id')
                ->on('ac_published_nodes')
                ->onUpdate('cascade')
                ->onDelete('cascade');

            $table->foreign('r_to')
                ->references('id')
                ->on('ac_published_nodes')
                ->onUpdate('cascade')
                ->onDelete('cascade');

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ac_published_relations');
    }
};
