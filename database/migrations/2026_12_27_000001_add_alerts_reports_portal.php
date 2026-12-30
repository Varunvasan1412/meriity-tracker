<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Alerts, recurring work, approvals, client updates, saved reports. Only adds; nothing that exists is changed. */
return new class extends Migration
{
    public function up(): void
    {
        // New columns carry no foreign keys: on SQLite (the local trial) adding one rebuilds the whole table.
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('email_alerts')->default(true);
            $table->string('phone', 20)->nullable();            // for WhatsApp alerts, with country code
            $table->boolean('whatsapp_alerts')->default(false);
            $table->decimal('weekly_hours', 5, 2)->default(40); // capacity, for the workload page
            $table->string('calendar_key', 64)->nullable();     // secret part of the calendar address
            $table->date('briefed_on')->nullable();             // last morning email
            $table->index('calendar_key');
        });
        Schema::table('organizations', fn (Blueprint $table) => $table->boolean('is_key')->default(false));
        Schema::table('tasks', function (Blueprint $table) {
            $table->unsignedBigInteger('recurring_rule_id')->nullable();
            $table->date('recurring_on')->nullable();
            $table->unsignedInteger('focus_rank')->nullable(); // the assignee's own order for one day
            $table->date('focus_on')->nullable();
            $table->unique(['recurring_rule_id', 'recurring_on']); // a repeat can never create the same task twice
        });

        // One message to one person: shown under the bell, and emailed if they haven't read it.
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('title', 300);
            $table->string('body', 600)->nullable();
            $table->string('path', 300);
            $table->boolean('is_urgent')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('emailed_at')->nullable();
            $table->timestamp('whatsapp_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'read_at']);
            $table->index(['emailed_at', 'created_at']);
        });

        Schema::create('recurring_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('category', 30)->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('priority')->default(2);
            $table->decimal('estimate_hours', 6, 2)->nullable();
            $table->boolean('client_visible')->default(false);
            $table->string('frequency', 20);
            $table->date('next_on');
            $table->unsignedTinyInteger('month_day')->nullable(); // keeps "the 31st" after a short month
            $table->unsignedSmallInteger('due_days')->default(0); // due this many days after it is created
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'next_on']);
        });

        // One request to a client to approve the work in a task.
        Schema::create('approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('message')->nullable();
            $table->string('link', 500)->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('then_status', 20)->default('completed'); // where the task goes when they approve
            $table->text('answer')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'status']);
        });

        // Short news from the team to a client, shown at the top of their portal.
        Schema::create('client_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        // A client report as it was on the day it was shared. Later changes to the work don't alter it.
        Schema::create('saved_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->date('from');
            $table->date('to');
            $table->longText('data');
            $table->timestamps();
        });

        // Small facts the app remembers, such as when the scheduled job last ran.
        Schema::create('app_state', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->string('value', 300)->nullable();
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['app_state', 'saved_reports', 'client_updates', 'approvals', 'recurring_rules', 'alerts'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropUnique(['recurring_rule_id', 'recurring_on']);
            $table->dropColumn(['recurring_rule_id', 'recurring_on', 'focus_rank', 'focus_on']);
        });
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('is_key'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['calendar_key']);
            $table->dropColumn(['email_alerts', 'phone', 'whatsapp_alerts', 'weekly_hours', 'calendar_key', 'briefed_on']);
        });
    }
};
