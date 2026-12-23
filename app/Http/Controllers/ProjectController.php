<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProjectController extends Controller
{
    private const RULES = ['name' => 'required|string|max:120', 'description' => 'required|string|max:3000'];

    public function index(Request $r)
    {
        $user = $r->user();
        $projects = Project::visible($user)->withCount([
            'tasks' => fn ($q) => $q->visible($user),
            'tasks as done_count' => fn ($q) => $q->visible($user)->whereIn('status', ['DONE', 'CLOSED']),
            'tasks as overdue_count' => fn ($q) => $q->visible($user)->where('status', 'OVERDUE'),
        ])->orderBy('name')->get();

        return $this->ok($projects);
    }

    public function show(Request $r, int $id)
    {
        $user = $r->user();
        $project = Project::visible($user)->with([
            'tasks' => fn ($q) => $q->visible($user)->with('assignee:id,name')->orderBy('due_date')->orderBy('id'),
        ])->findOrFail($id);

        return $this->ok($project);
    }

    public function store(Request $r)
    {
        return $this->ok(Project::create($r->validate(self::RULES)), 201);
    }

    public function update(Request $r, int $id)
    {
        $project = Project::findOrFail($id);
        $project->update($r->validate(self::RULES));

        return $this->ok($project);
    }

    public function destroy(int $id)
    {
        DB::transaction(function () use ($id) {
            $project = Project::lockForUpdate()->findOrFail($id);
            abort_if($project->tasks()->exists(), 409, 'Only empty projects can be removed.');
            $project->delete();
        }, 3);

        return $this->ok(null);
    }
}
