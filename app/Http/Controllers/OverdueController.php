<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Process;

class OverdueController extends Controller
{
    public function __invoke(Request $request)
    {
        $token = (string) config('overdue.token');
        abort_unless(strlen($token) >= 32 && hash_equals($token, (string) $request->bearerToken()), 401);

        // Only this fixed command is exposed. Request data never becomes a command argument.
        $lock = Cache::lock('tasklane-overdue', 75);
        abort_unless($lock->get(), 409, 'A deadline check is already running.');
        try {
            // Apache may not pass its startup environment to subprocesses.
            $database = config('database.connections.mysql');
            $job = new Process(['/opt/venv/bin/python', 'manage.py', 'mark_overdue'], '/opt/worker', [
                'DB_HOST' => $database['host'],
                'DB_PORT' => (string) $database['port'],
                'DB_DATABASE' => $database['database'],
                'DB_USERNAME' => 'task_worker',
                'DB_PASSWORD' => config('overdue.worker_password'),
                'APP_KEY' => false,
                'OVERDUE_TRIGGER_TOKEN' => false,
                'HTTP_AUTHORIZATION' => false,
                'WORKER_DB_PASSWORD' => false,
            ]);
            $job->setTimeout(55);
            $job->mustRun();
            $result = trim($job->getOutput());
            abort_unless(preg_match('/updated=(\d+)$/', $result, $match), 500);
            logger()->info('Django overdue check', ['updated' => (int) $match[1]]);

            return $this->ok(['updated' => (int) $match[1]]);
        } finally {
            $lock->release();
        }
    }
}
