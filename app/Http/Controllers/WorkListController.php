<?php

namespace App\Http\Controllers;

use App\Models\PhaseItem;
use App\Models\WorkGroup;
use App\Models\WorkSubgroup;
use App\Models\WorkTemplate;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The master list and the master checklists. Owners only. New projects copy from here; projects that exist keep what they have. */
class WorkListController extends Controller
{
    public function index(Request $request)
    {
        $type = $request->query('type') === 'non_recurring' ? 'non_recurring' : 'recurring';
        $all = WorkGroup::orderBy('position')->get();
        $groups = $all->when($request->query('group'), fn ($c, $slug) => $c->where('slug', $slug))
            ->load(['subgroups', 'subgroups.templates' => fn ($q) => $q->where('type', $type)]);

        return view('work-list.index', compact('type', 'groups', 'all'));
    }

    public function editTask(Request $request, ?int $id = null)
    {
        $task = $id ? WorkTemplate::with('subgroup')->findOrFail($id) : new WorkTemplate([
            'type' => $request->query('type') === 'non_recurring' ? 'non_recurring' : 'recurring', 'is_active' => true, 'due_days' => 5,
            'subgroup_id' => $request->integer('sub') ?: null, 'category' => WorkSubgroup::with('group')->find($request->integer('sub'))?->group->category,
        ]);

        return view('work-list.task', ['task' => $task, 'groups' => WorkGroup::with('subgroups')->orderBy('position')->get()]);
    }

    public function saveTask(Request $request, ?int $id = null): RedirectResponse
    {
        $task = $id ? WorkTemplate::findOrFail($id) : new WorkTemplate;
        $often = array_keys($request->input('type') === 'recurring' ? config('teams.frequencies') : config('teams.one_off'));
        $d = $request->validate([
            'type' => ['required', Rule::in(array_keys(config('teams.project_types')))],
            'subgroup_id' => ['required', 'integer', Rule::exists('work_subgroups', 'id')],
            'title' => ['required', 'string', 'max:200', Rule::unique('work_templates')->where('subgroup_id', $request->input('subgroup_id'))->where('type', $request->input('type'))->ignore($id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', Rule::in(array_keys(config('teams.categories')))],
            'frequency' => ['required', Rule::in($often)],
            'due_days' => ['nullable', 'integer', 'min:0', 'max:90'],
        ], ['title.unique' => 'This sub-group already has a task with that name.', 'frequency.in' => 'Choose how often this happens.'], ['subgroup_id' => 'sub-group', 'title' => 'task', 'due_days' => 'days to finish']);
        $d['due_days'] = (int) ($d['due_days'] ?? 0);
        $task->fill($d + ['is_active' => $request->boolean('is_active')]);
        $task->position ??= 1 + (int) WorkTemplate::max('position');
        $task->save();
        $this->saved($id, 'task', $task->title);

        return $this->toList($task->type, $task->subgroup->group->slug, 'Saved. New projects will use it.');
    }

    /** One small form for a group or a sub-group: both are a name that can be hidden. */
    public function editName(Request $request, string $kind, ?int $id = null)
    {
        $item = $kind === 'group' ? ($id ? WorkGroup::findOrFail($id) : new WorkGroup(['is_active' => true]))
            : ($id ? WorkSubgroup::findOrFail($id) : new WorkSubgroup(['is_active' => true, 'group_id' => $request->integer('group') ?: null]));

        return view('work-list.name', ['kind' => $kind, 'item' => $item, 'groups' => WorkGroup::orderBy('position')->pluck('name', 'id')]);
    }

    public function saveName(Request $request, string $kind, ?int $id = null): RedirectResponse
    {
        $on = ['is_active' => $request->boolean('is_active')];
        if ($kind === 'group') {
            $item = $id ? WorkGroup::findOrFail($id) : new WorkGroup;
            $item->fill($request->validate([
                'name' => ['required', 'string', 'max:80', Rule::unique('work_groups')->ignore($id)],
                'category' => ['nullable', Rule::in(array_keys(config('teams.categories')))],
            ], ['name.unique' => 'There is already a group with that name.']) + $on);
            $item->slug ??= $this->slug($item->name);
        } else {
            $item = $id ? WorkSubgroup::findOrFail($id) : new WorkSubgroup;
            $groupId = $id ? $item->group_id : $request->input('group_id'); // tasks and projects rely on its group, so it stays there
            $request->merge(['group_id' => $groupId]);
            $item->fill($request->validate([
                'name' => ['required', 'string', 'max:80', Rule::unique('work_subgroups')->where('group_id', $groupId)->ignore($id)],
                'group_id' => ['required', 'integer', Rule::exists('work_groups', 'id')],
            ], ['name.unique' => 'This group already has a sub-group with that name.'], ['group_id' => 'group']) + $on);
        }
        $item->position ??= 1 + (int) $item->newQuery()->max('position');
        $item->save();
        $this->saved($id, $kind === 'group' ? 'group' : 'sub-group', $item->name);

        return $this->toList($request->query('type'), $kind === 'group' ? $item->slug : $item->group->slug, 'Saved.');
    }

    public function checklists(Request $request)
    {
        $slug = $request->query('group');
        $items = PhaseItem::with('group')->orderBy('position')->get()
            ->when($slug, fn ($c) => $c->filter(fn ($i) => $slug === 'all' ? ! $i->group : $i->group?->slug === $slug))->groupBy('phase');

        return view('work-list.checklists', ['items' => $items, 'groups' => WorkGroup::orderBy('position')->get()]);
    }

    public function editItem(Request $request, ?int $id = null)
    {
        $item = $id ? PhaseItem::findOrFail($id) : new PhaseItem(['phase' => array_key_exists((string) $request->query('phase'), config('teams.project_phases')) ? $request->query('phase') : 'onboarding',
            'group_id' => WorkGroup::where('slug', $request->query('group'))->value('id'), 'is_active' => true]);

        return view('work-list.item', ['item' => $item, 'groups' => WorkGroup::orderBy('position')->pluck('name', 'id')]);
    }

    public function saveItem(Request $request, ?int $id = null): RedirectResponse
    {
        $item = $id ? PhaseItem::findOrFail($id) : new PhaseItem;
        $item->fill($request->validate([
            'phase' => ['required', Rule::in(array_keys(config('teams.project_phases')))],
            'group_id' => ['nullable', 'integer', Rule::exists('work_groups', 'id')],
            'type' => ['nullable', Rule::in(array_keys(config('teams.project_types')))],
            'title' => ['required', 'string', 'max:200'],
        ], [], ['group_id' => 'group', 'title' => 'item']) + ['is_active' => $request->boolean('is_active')]);
        $item->position ??= 1 + (int) PhaseItem::max('position');
        $item->save();
        $this->saved($id, 'checklist item', $item->title);

        return redirect()->to(route('work-list.checklists', array_filter(['group' => $item->group?->slug])).'#'.$item->phase)->with('ok', 'Saved. New projects will use it.');
    }

    private function saved(?int $id, string $what, string $name): void
    {
        Audit::log('master list '.($id ? 'changed' : 'added to'), "$what: $name");
    }

    private function toList(?string $type, string $group, string $message): RedirectResponse
    {
        return redirect()->to(route('work-list', array_filter(['type' => $type === 'non_recurring' ? $type : null])).'#'.$group)->with('ok', $message);
    }

    private function slug(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'group', 26, '');
        for ($slug = $base, $n = 2; WorkGroup::where('slug', $slug)->exists(); $n++) {
            $slug = "$base-$n";
        }

        return $slug;
    }
}
