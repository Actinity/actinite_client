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
        Schema::create('ac_published_nodes', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('name');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->boolean('is_routable')->default(0);
            $table->string('ref')->nullable();
            $table->unsignedBigInteger('ordering')->default(0);

            $table->unique('ref');

            $table->foreign('parent_id')
                ->references('id')
                ->on('ac_published_nodes')
                ->onUpdate('cascade')
                ->onDelete('cascade');
        });

        Schema::create('ac_published_content', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('node_id');
            $table->string('field');
            $table->string('locale');
            $table->smallInteger('specificity');
            $table->text('content');

            $table->unique([
                'node_id',
                'field',
                'locale'
            ]);

            $table->foreign('node_id')
                ->references('id')
                ->on('ac_published_nodes')
                ->onUpdate('cascade')
                ->onDelete('cascade');
        });

        Schema::create('ac_published_locales', function(Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('node_id');
            $table->string('locale');

            $table->unique(['node_id','locale']);

            $table->foreign('node_id')
                ->references('id')
                ->on('ac_published_nodes')
                ->onUpdate('cascade')
                ->onDelete('cascade');

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ac_published_content');
        Schema::dropIfExists('ac_published_locales');
        Schema::dropIfExists('ac_published_nodes');
    }
};
