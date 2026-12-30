<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The master list (type, group, sub-group, task), the checklists, and a type and phase for every project.
 * No existing row is removed. A group's key is what tasks and projects already keep in `service`. Every step can run
 * twice, so an update that stopped halfway, or a restored backup, only needs the installer to be run again.
 */
return new class extends Migration
{
    private const PHASES = ['onboarding', 'active', 'offboarding', 'closed'];

    public function up(): void
    {
        foreach (['project_checks', 'phase_items', 'work_templates', 'work_subgroups', 'work_groups'] as $t) {
            Schema::dropIfExists($t); // left over from an update that didn't finish
        }
        Schema::create('work_groups', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 30)->unique();
            $table->string('name', 80)->unique();
            $table->string('category', 30)->nullable(); // the usual category of its tasks
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true); // false: not offered for new projects
            $table->timestamps();
        });
        Schema::create('work_subgroups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained('work_groups')->restrictOnDelete();
            $table->string('name', 80);
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['group_id', 'name']);
        });
        Schema::create('work_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subgroup_id')->constrained('work_subgroups')->restrictOnDelete();
            $table->string('type', 20); // recurring or non_recurring
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('category', 30)->nullable();
            $table->string('frequency', 20);
            $table->unsignedSmallInteger('due_days')->default(0);
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['type', 'is_active']);
        });
        // The master checklists. A project gets its own copy in project_checks, so later edits here don't touch it.
        Schema::create('phase_items', function (Blueprint $table) {
            $table->id();
            $table->string('phase', 20);
            $table->foreignId('group_id')->nullable()->constrained('work_groups')->restrictOnDelete(); // null: every client project
            $table->string('type', 20)->nullable();                                                   // null: both types
            $table->string('title', 200);
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('project_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('phase', 20);
            $table->string('service', 30)->nullable(); // the group it came from
            $table->string('title', 200);
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['project_id', 'phase']);
        });

        $this->add('projects', 'type', fn ($t) => $t->string('type', 20)->default('non_recurring'));
        $this->add('projects', 'phase', fn ($t) => $t->string('phase', 20)->default('active'));
        $this->add('projects', 'subgroups', fn ($t) => $t->json('subgroups')->nullable());
        // No foreign keys on these: see 2026_12_27_000001.
        $this->add('tasks', 'work_template_id', fn ($t) => $t->unsignedBigInteger('work_template_id')->nullable());
        $this->add('recurring_rules', 'work_template_id', fn ($t) => $t->unsignedBigInteger('work_template_id')->nullable());
        $this->add('recurring_rules', 'waiting', fn ($t) => $t->boolean('waiting')->default(false)); // starts when the project becomes active

        DB::transaction(function () {
            $this->fillList();
            $this->carryOver();
        });
    }

    private function add(string $table, string $column, callable $define): void
    {
        if (! Schema::hasColumn($table, $column)) {
            Schema::table($table, fn (Blueprint $t) => $define($t));
        }
    }

    private function fillList(): void
    {
        $list = require database_path('data/work-list.php');
        $stamp = ['created_at' => now(), 'updated_at' => now()];
        $n = 0;
        $groups = $subs = [];
        foreach ($list['groups'] as $slug => [$name, $category, $on]) {
            $groups[$slug] = DB::table('work_groups')->insertGetId(['slug' => $slug, 'name' => $name, 'category' => $category, 'is_active' => $on, 'position' => ++$n] + $stamp);
        }
        foreach ($list['tasks'] as [$type, $group, $sub, $title, $what, $often, $days, $category]) {
            $subs["$group/$sub"] ??= DB::table('work_subgroups')->insertGetId(['group_id' => $groups[$group], 'name' => $sub, 'position' => ++$n] + $stamp);
            DB::table('work_templates')->insert(['subgroup_id' => $subs["$group/$sub"], 'type' => $type, 'title' => $title, 'description' => $what,
                'frequency' => $often, 'due_days' => $days, 'category' => $category ?? $list['groups'][$group][1], 'position' => ++$n] + $stamp);
        }
        foreach ($list['checks'] as [$phase, $group, $type, $title]) {
            DB::table('phase_items')->insert(['phase' => $phase, 'group_id' => $group ? $groups[$group] : null, 'type' => $type, 'title' => $title, 'position' => ++$n] + $stamp);
        }
    }

    /** What is there now: a phase from the old status, a type from whether anything repeats, and the checklists still ahead. */
    private function carryOver(): void
    {
        DB::table('projects')->where('status', 'planning')->update(['status' => 'onboarding', 'phase' => 'onboarding']);
        DB::table('projects')->where('status', 'completed')->update(['status' => 'closed', 'phase' => 'closed']);
        DB::table('projects')->where('status', 'archived')->update(['phase' => 'closed']);
        DB::table('projects')->whereIn('id', DB::table('recurring_rules')->select('project_id'))->update(['type' => 'recurring']);

        $slugs = DB::table('work_groups')->pluck('slug', 'id');
        $items = DB::table('phase_items')->orderBy('position')->get();
        foreach (DB::table('projects')->where('phase', '<>', 'closed')->orderBy('id')->get() as $p) {
            $services = json_decode($p->services ?? '[]', true) ?: [$p->service];
            $ahead = array_slice(self::PHASES, array_search($p->phase, self::PHASES, true));
            $rows = $items->filter(fn ($i) => in_array($i->phase, $ahead, true) && ($i->type === null || $i->type === $p->type)
                && ($i->group_id ? in_array($slugs[$i->group_id], $services, true) : $p->organization_id !== null));
            DB::table('project_checks')->insert($rows->map(fn ($i) => ['project_id' => $p->id, 'phase' => $i->phase, 'service' => $i->group_id ? $slugs[$i->group_id] : null,
                'title' => $i->title, 'position' => $i->position, 'created_at' => now(), 'updated_at' => now()])->values()->all());
        }
    }

    public function down(): void
    {
        DB::table('projects')->whereIn('status', ['active', 'offboarding'])->update(['status' => 'active']);
        DB::table('projects')->where('status', 'onboarding')->update(['status' => 'planning']);
        DB::table('projects')->where('status', 'closed')->update(['status' => 'completed']);
        Schema::table('recurring_rules', fn (Blueprint $table) => $table->dropColumn(['work_template_id', 'waiting']));
        Schema::table('tasks', fn (Blueprint $table) => $table->dropColumn('work_template_id'));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['type', 'phase', 'subgroups']));
        foreach (['project_checks', 'phase_items', 'work_templates', 'work_subgroups', 'work_groups'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
