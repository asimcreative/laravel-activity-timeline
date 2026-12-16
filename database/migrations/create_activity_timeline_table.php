<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('activity-timeline.connection');
    }

    public function up(): void
    {
        Schema::create(config('activity-timeline.table', 'activity_timeline'), function (Blueprint $table): void {
            $table->id();
            $table->string('log_name')->nullable()->index();
            $table->string('event')->index();
            $table->text('description')->nullable();
            $table->nullableMorphs('subject');
            $table->nullableMorphs('causer');
            $table->json('properties')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('activity-timeline.table', 'activity_timeline'));
    }
};
