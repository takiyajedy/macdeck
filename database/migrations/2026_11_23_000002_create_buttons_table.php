<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buttons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();

            // 0..14, row-major in the 5x3 grid.
            $table->unsignedTinyInteger('position');

            $table->string('label');
            $table->string('action_type');
            $table->json('payload');

            $table->string('icon')->nullable();
            $table->string('icon_source')->default('auto');
            $table->string('icon_path')->nullable();

            $table->string('toggle_key')->nullable();
            $table->string('on_label')->nullable();
            $table->string('on_icon')->nullable();

            $table->timestamps();

            // SQLite enforces unique indexes per statement, not at commit time, so
            // reordering must move keys out of the way first (see Button::reorder()).
            $table->unique(['page_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buttons');
    }
};
