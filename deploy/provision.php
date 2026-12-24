<?php

// One-time setup on the dedicated Railway database, before Apache starts.
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (PHP_SAPI !== 'cli' || !getenv('PROVISION_PASSWORD') || getenv('DB_DATABASE') !== 'railway') {
    throw new RuntimeException('Expected a dedicated Railway database.');
}

config(['database.connections.mysql.username' => 'root',
        'database.connections.mysql.password' => getenv('PROVISION_PASSWORD')]);
$pdo = DB::connection()->getPdo();
foreach (['task_api' => 'DB_PASSWORD', 'task_worker' => 'WORKER_DB_PASSWORD'] as $account => $key) {
    $password = getenv($key);
    if (!preg_match('/^[a-f0-9]{64}$/D', $password)) {
        throw new RuntimeException('Invalid runtime password format.');
    }
    $pdo->exec("CREATE USER IF NOT EXISTS '$account'@'%' IDENTIFIED BY ".$pdo->quote($password));
}
$pdo->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON railway.* TO 'task_api'@'%'");
$pdo->exec("GRANT SELECT (id, status, due_date), UPDATE (status, updated_at) ON railway.tasks TO 'task_worker'@'%'");

DB::transaction(function () {
    if (User::exists()) {
        return;
    }
    foreach (['ADMIN' => 'admin', 'USER' => 'member'] as $role => $name) {
        $password = getenv('REVIEW_'.strtoupper($name).'_PASSWORD');
        if (!$password || strlen($password) < 20) {
            throw new RuntimeException('Missing reviewer credentials.');
        }
        $user = new User(['name' => 'Demo '.ucfirst($name), 'email' => $name.'@tasklane.demo', 'password' => $password]);
        $user->role = $role;
        $user->save();
        $reviewers[$role] = $user;
    }
    foreach ([
        ['Student portal', 'Prepare the portal for the next intake.', [
            ['Check mobile sign-in', 'Test the sign-in form on a phone and record any issues.', 'HIGH', 'IN_PROGRESS', 5],
            ['Review application checklist', 'Check that the required documents match the admissions guide.', 'MEDIUM', 'TODO', 10],
            ['Check registration links', 'Verify that the links point to the current registration form.', 'HIGH', 'TODO', -2],
        ]],
        ['Orientation week', 'Coordinate the welcome session for new students.', [
            ['Confirm room booking', 'Record the venue and capacity for the welcome session.', 'HIGH', 'IN_PROGRESS', -1],
            ['Prepare welcome slides', 'Include campus directions and the support desk contact details.', 'MEDIUM', 'DONE', -1],
            ['Publish the timetable', 'Send the final timetable to the student services team.', 'LOW', 'TODO', 14],
        ]],
    ] as [$name, $description, $tasks]) {
        $project = Project::create(compact('name', 'description'));
        foreach ($tasks as [$title, $body, $priority, $status, $days]) {
            $task = $project->tasks()->make([
                'title' => $title, 'description' => $body, 'priority' => $priority,
                'due_date' => today('UTC')->addDays($days), 'assigned_user_id' => $reviewers['USER']->id,
            ]);
            $task->status = $status;
            $task->save();
        }
    }
});
echo "Reviewer setup complete.\n";
