<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How far each person has read each request: the last thing in its history when they opened it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issue_seen', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('event_id')->default(0);
            $table->primary(['user_id', 'issue_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issue_seen');
    }
};
