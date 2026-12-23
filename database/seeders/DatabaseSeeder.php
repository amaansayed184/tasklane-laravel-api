<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo fixtures are for local development and tests only.');
        }
        $demo = [];
        foreach (['admin' => 'Alex Morgan', 'sam' => 'Sam Rivera', 'jo' => 'Jo Patel'] as $key => $name) {
            $u = User::firstOrNew(['email' => $key.'@tasklane.test']);
            if (! $u->exists) {
                $u->name = $name;
                $u->role = $key === 'admin' ? 'ADMIN' : 'USER';
                $u->password = 'DemoOnly!2026';
                $u->save();
            }
            $demo[$key] = $u;
        }

        foreach ([
            ['Website launch', 'Prepare the public site for launch and check the customer journey.', [
                ['Review mobile navigation', 'Check focus order and tap targets on small screens.', 'sam', 'HIGH', 'IN_PROGRESS', 1],
                ['Write release notes', 'List the changes and the migration steps for the team.', 'jo', 'MEDIUM', 'TODO', 5],
                ['Confirm launch checklist', 'Record QA sign-off for each critical path.', 'sam', 'HIGH', 'OVERDUE', -2],
            ]],
            ['Customer research', 'Turn interview notes into practical product improvements.', [
                ['Interview returning customers', 'Collect feedback from the pilot sessions.', 'jo', 'MEDIUM', 'IN_PROGRESS', 3],
                ['Map support themes', 'Group recurring requests by topic.', 'sam', 'LOW', 'DONE', -4],
            ]],
            ['Design system', 'Keep shared components consistent and accessible.', [
                ['Audit button states', 'Check disabled, hover, active and focus states.', 'sam', 'MEDIUM', 'TODO', 0],
                ['Organize icon library', 'Name the exported SVGs consistently.', 'jo', 'LOW', 'CLOSED', -6],
            ]],
        ] as [$name,$description,$rows]) {
            $project = Project::firstOrCreate(compact('name'), compact('description'));
            foreach ($rows as [$title,$body,$key,$priority,$status,$days]) {
                if ($project->tasks()->where('title', $title)->exists()) {
                    continue;
                }
                $task = $project->tasks()->make([
                    'title' => $title, 'description' => $body, 'priority' => $priority,
                    'due_date' => today('UTC')->addDays($days), 'assigned_user_id' => $demo[$key]->id,
                ]);
                $task->status = $status;
                $task->save();
            }
        }
    }
}
