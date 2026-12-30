<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Client companies.
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160)->unique();
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_email', 190)->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->string('website', 300)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Employees now; client users later (role client_*, tied to one organization).
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('email', 190)->unique();
            $table->string('role', 20)->default('employee');
            $table->string('job_title', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('password');
            $table->boolean('must_change_password')->default(false);
            $table->unsignedInteger('session_version')->default(1);
            $table->text('two_factor_secret')->nullable();         // encrypted
            $table->text('two_factor_recovery_codes')->nullable(); // encrypted, hashed codes
            $table->timestamp('two_factor_enabled_at')->nullable();
            $table->unsignedBigInteger('two_factor_last_step')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete(); // null = internal
            $table->string('name', 160);
            $table->string('service', 30)->default('internal');
            $table->string('status', 20)->default('active');
            $table->text('description')->nullable();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'due_date']);
        });

        Schema::create('project_members', function (Blueprint $table) {
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['project_id', 'user_id']);
        });

        // Client requests. They become work only after triage (convert to task).
        Schema::create('issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->text('expected')->nullable();
            $table->string('page_url', 500)->nullable();
            $table->unsignedTinyInteger('severity')->default(2); // same scale as task priority
            $table->string('status', 20)->default('new');
            $table->string('raised_by', 120)->nullable(); // the person at the client
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'severity']);
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('issue_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('category', 30)->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete(); // the one accountable owner
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('priority')->default(2);
            $table->string('status', 20)->default('ready');
            $table->string('blocked_reason', 20)->nullable();
            $table->string('blocked_note', 500)->nullable();
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->decimal('estimate_hours', 6, 2)->nullable();
            $table->decimal('actual_hours', 6, 2)->nullable();
            $table->text('evidence')->nullable();
            $table->boolean('client_visible')->default(false);
            $table->unsignedInteger('position')->default(0); // order inside its board column
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['project_id', 'status', 'position']);
            $table->index(['assignee_id', 'status', 'due_date']);
            $table->index('due_date');
        });

        Schema::create('task_collaborators', function (Blueprint $table) {
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['task_id', 'user_id']);
        });

        Schema::create('task_dependencies', function (Blueprint $table) {
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('depends_on_id')->constrained('tasks')->cascadeOnDelete();
            $table->primary(['task_id', 'depends_on_id']);
        });

        // What happened to tasks and issues. Rows are only ever added, so later reports can rely on them.
        Schema::create('work_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('issue_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->string('old_value', 300)->nullable();
            $table->string('new_value', 300)->nullable();
            $table->string('note', 500)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['project_id', 'created_at']);
            $table->index(['task_id', 'created_at']);
            $table->index(['type', 'created_at']);
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject'); // task or issue
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->boolean('is_internal')->default(true); // false = the client may see it once the portal opens
            $table->timestamps();
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('path', 200); // random name on the private disk
            $table->string('name', 200);
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->boolean('is_internal')->default(true);
            $table->timestamps();
        });

        // Security-sensitive actions: sign-ins, account and access changes.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60);
            $table->string('subject', 200)->nullable();
            $table->json('details')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 200)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'attachments', 'comments', 'work_events', 'task_dependencies', 'task_collaborators', 'tasks', 'issues', 'project_members', 'projects', 'users', 'organizations'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
