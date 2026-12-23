"""Verify the separately running 60-second worker on an isolated, seeded localhost."""
import time

from workflow import api, fixture, name, today, token


def main():
    admin = token('admin')
    try:
        user = next(u for u in api('users', admin) if u['email'] == 'sam@tasklane.test')
        project = api('projects', admin, 'POST', {
            'name': name, 'description': 'Automatic worker test'
        }, 201)
        try:
            task = api('projects/' + str(project['id']) + '/tasks', admin, 'POST', {
                'title': 'Late open',
                'description': 'Automatic worker test',
                'priority': 'LOW',
                'assigned_user_id': user['id'],
                'due_date': today
            }, 201)
            assert task['status'] == 'TODO'
            fixture('advance')
            started = time.monotonic()
            while time.monotonic() - started < 85:
                state = api('tasks/' + str(task['id']), admin)['status']
                if state == 'OVERDUE':
                    print('PASS scheduled worker changed TODO to OVERDUE through Laravel in',
                          round(time.monotonic() - started, 1), 'seconds.')
                    return
                assert state == 'TODO', state
                time.sleep(2)
            raise RuntimeError('No sweep observed. Check the worker and database configuration.')
        finally:
            fixture('cleanup')
    finally:
        api('logout', admin, 'POST', {})


if __name__ == '__main__':
    main()
