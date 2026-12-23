"""Use only a fresh local assignment database. Running the worker checks ALL eligible rows."""
import datetime as dt
import json
import os
import secrets
import subprocess
import sys
import urllib.error
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
os.chdir(ROOT)
URL = 'http://127.0.0.1:8019/api/'
today = dt.datetime.now(dt.timezone.utc).date().isoformat()
name = 'Check-' + secrets.token_hex(8)


def api(path, token=None, method='GET', payload=None, expected=200):
    headers = {'Accept':'application/json','Content-Type':'application/json'}
    if token:
        headers['Authorization'] = 'Bearer ' + token
    r = urllib.request.Request(URL + path, data=json.dumps(payload).encode() if payload is not None else None,
                               method=method,headers=headers)
    try:
        response = urllib.request.urlopen(r, timeout=12)
    except urllib.error.HTTPError as e:
        response = e
    assert response.status == expected, (method,path,response.status,expected)
    result = json.load(response)
    assert set(result) == {'data','message','errors'}
    return result['data']


def token(key):
    return api('login',method='POST',payload={'email': key+'@tasklane.test','password':'DemoOnly!2026'})['token']


def fixture(action):
    subprocess.run(['php','checks/fixture.php',action,name],check=True)


def worker():
    return subprocess.Popen([sys.executable,'manage.py','mark_overdue'],cwd='django-overdue',
                            stdout=subprocess.PIPE,text=True)


def main():
    api('tasks', expected=401)
    admin, sam, jo = token('admin'),token('sam'),token('jo')
    print('PASS authentication and bearer tokens')
    people = api('users',admin)
    user = next(row for row in people if row['email']=='sam@tasklane.test')
    project=api('projects',admin,'POST',{'name':name,'description':'Disposable test fixture'},201)
    pid=project['id']
    try:
        api(f'projects/{pid}',sam,expected=404)
        def create(title):
            data={'title':title,'description':'Integration check','due_date':today,
                  'assigned_user_id':user['id'],'priority':'HIGH'}
            t=api(f'projects/{pid}/tasks',admin,'POST',data,201)
            return 'tasks/'+str(t['id'])
        pending,done,active,current=map(create,['Late open','Late completed','Late active','Due today'])
        assert len(api(f'projects/{pid}',sam)['tasks'])==4
        api(pending,jo,expected=404)
        api(pending+'/status',jo,'PATCH',{'status':'DONE'},404)
        api('projects',sam,'POST',{},403)
        api(done+'/status',sam,'PATCH',{'status':'DONE'})
        api(active+'/status',sam,'PATCH',{'status':'IN_PROGRESS'})
        print('PASS project/task creation, scoped reads, assignee status and admin restriction')
        fixture('advance')
        api(pending+'/status',sam,'PATCH',{'status':'DONE'},409)
        api(active+'/status',sam,'PATCH',{'status':'IN_PROGRESS'},409)
        assert api(pending,admin)['status']=='TODO'
        print('PASS expired task locked before sweep, Laravel has not changed status')
        jobs=[worker(),worker()]
        counts=[]
        for job in jobs:
            output=job.communicate(timeout=40)[0]
            assert job.returncode==0
            counts.append(int(output.split('updated=')[1]))
        assert sorted(counts)==[0,2], counts
        statuses = [api(path,admin)['status'] for path in (pending,active,done,current)]
        assert statuses==['OVERDUE','OVERDUE','DONE','TODO'], statuses
        print('PASS two concurrent Django commands, row counts',sorted(counts),'via API',statuses)
        api(active+'/status',sam,'PATCH',{'status':'IN_PROGRESS'},409)
        api(active+'/close',sam,'POST',{},403)
        assert api(active+'/close',admin,'POST',{})['status']=='CLOSED'
        api(active+'/close',admin,'POST',{},409)
        api(active+'/status',sam,'PATCH',{'status':'TODO'},409)
        api(current+'/close',admin,'POST',{},409)
        again=worker()
        assert 'updated=0' in again.communicate(timeout=30)[0] and again.returncode==0
        assert api(active,sam)['status']=='CLOSED'
        print('PASS admin-only close, CLOSED terminal, repeat sweep')
    finally:
        fixture('cleanup')
        for t in (admin,sam,jo):
            api('logout',t,'POST',{})
            api('me',t,expected=401)
        print('PASS cleanup and token revocation')


if __name__ == '__main__':
    main()
