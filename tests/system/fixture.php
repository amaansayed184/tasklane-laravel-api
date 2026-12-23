<?php
// Local-only clock fixture for the HTTP integration test. No service endpoint can backdate a task.
use App\Models\Project;
use Illuminate\Contracts\Console\Kernel;

chdir(__DIR__.'/../laravel-api');
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (!$app->environment('local') || config('database.default') !== 'mysql' ||
    !preg_match('/^Check-[a-f0-9]{16}$/D', $argv[2] ?? '')) exit(2);
$project=Project::whereName($argv[2])->sole();
if ($argv[1]==='cleanup') {
    $project->tasks()->delete();
    $project->delete();
} elseif ($argv[1]==='advance') {
    $project->tasks()->whereIn('title',['Late open','Late completed','Late active'])
            ->update(['due_date'=>today('UTC')->subDay()->toDateString()]);
} else exit(3);
