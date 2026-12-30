<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A project can cover several services, and each task belongs to one of them. What exists keeps the service it had. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->json('services')->nullable());
        Schema::table('tasks', fn (Blueprint $table) => $table->string('service', 30)->nullable()->index());
        Schema::table('recurring_rules', fn (Blueprint $table) => $table->string('service', 30)->nullable());

        foreach (DB::table('projects')->distinct()->pluck('service') as $service) {
            DB::table('projects')->where('service', $service)->update(['services' => json_encode([$service])]);
        }
        foreach (['tasks', 'recurring_rules'] as $t) {
            DB::table($t)->update(['service' => DB::raw("(select projects.service from projects where projects.id = $t.project_id)")]);
        }
    }

    public function down(): void
    {
        Schema::table('recurring_rules', fn (Blueprint $table) => $table->dropColumn('service'));
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['service']);
            $table->dropColumn('service');
        });
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('services'));
    }
};
