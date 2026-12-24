"""Run with Python 3 and the mysql CLI against a local disposable test server."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from threading import Barrier
import os
import subprocess
import uuid

SQL = Path(__file__).resolve().parents[1] / 'sql'
DB = 'paw_test_' + uuid.uuid4().hex
CLIENT = [os.getenv('MYSQL_BIN', 'mysql'), '--host=127.0.0.1',
          '--port=' + os.getenv('PAWHOME_DB_PORT', '3306'), '--user=root',
          '--batch', '--skip-column-names', '--default-character-set=utf8mb4']


def run(statement, *, connect=True):
    return subprocess.run(CLIENT + ([DB] if connect else []), input=statement,
                          text=True, encoding='utf8', capture_output=True, timeout=30)


def sql(statement, *, connect=True):
    result = run(statement, connect=connect)
    if result.returncode:
        raise RuntimeError(result.stderr)
    return result.stdout.strip()


def install():
    for number in ('01', '02', '03'):
        script = next(SQL.glob(number + '_*.sql')).read_text(encoding='utf8')
        if number == '01':
            script = script[script.index('USE pet_adoption;'):]
        sql(script.replace('USE pet_adoption;', 'USE ' + DB + ';'))


def race(left, right, error):
    start = Barrier(2)

    def worker(statement):
        start.wait(timeout=10)
        return run(statement)

    with ThreadPoolExecutor(max_workers=2) as pool:
        results = list(pool.map(worker, (left, right)))
    failures = [r.stderr for r in results if r.returncode]
    assert len(failures) == 1 and error in failures[0], failures


def test_withdrawal():
    sql("CALL sp_submit_application(2,8,'First','Test',@id)")
    sql("CALL sp_submit_application(3,8,'Second','Test',@id)")
    first, second = sql("SELECT application_id FROM adoption_applications WHERE pet_id=8 ORDER BY application_id").split()
    sql("UPDATE pets SET status='pending' WHERE pet_id=8")
    assert 'own pending' in run(f"CALL sp_withdraw_application({first},3)").stderr
    race(f"CALL sp_withdraw_application({first},2)",
         f"CALL sp_withdraw_application({first},2)", 'own pending')
    assert sql("SELECT status FROM pets WHERE pet_id=8") == 'pending'
    assert sql(f"SELECT status FROM adoption_applications WHERE application_id={second}") == 'pending'
    assert sql(f"SELECT COUNT(*) FROM application_status_history WHERE application_id={first} AND new_status='withdrawn' AND changed_by=2") == '1'
    assert 'no longer pending' in run(f"CALL sp_approve_application({first},1,'late')").stderr
    sql(f"CALL sp_withdraw_application({second},3)")
    assert sql("SELECT status FROM pets WHERE pet_id=8") == 'available'
    assert 'own pending' in run("CALL sp_withdraw_application(1,2)").stderr
    assert 'own pending' in run("CALL sp_withdraw_application(4,2)").stderr
    print('PASS ownership, double withdrawal, history, reserved pet and closed decisions')

    # Read the OUT parameter on the same connection that submitted the retry.
    app = sql("CALL sp_submit_application(2,8,'Retry','Test',@id); SELECT @id;")
    assert app.isdecimal() and int(app) > 0, ('Missing retry application ID', app)
    pending = sql("SELECT application_id FROM adoption_applications WHERE pet_id=8 AND status='pending'")
    assert pending == app, ('Expected only the new pending application', app, pending)
    race(f"CALL sp_withdraw_application({app},2)",
         f"CALL sp_approve_application({app},1,'OK')", 'pending')
    state = sql(f"SELECT status FROM adoption_applications WHERE application_id={app}")
    pet = sql("SELECT status FROM pets WHERE pet_id=8")
    records = sql("SELECT COUNT(*) FROM adoption_records WHERE pet_id=8")
    assert (state, pet, records) in [('approved','adopted','1'), ('withdrawn','available','0')]
    assert sql(f"SELECT COUNT(*) FROM application_status_history WHERE application_id={app}") == '1'
    print('PASS reapplication and withdrawal racing with approval')


def test():
    submit = "CALL sp_submit_application(2,4,'Test','Test',@id)"
    race(submit, submit, 'already have a pending application')
    assert sql("SELECT COUNT(*) FROM adoption_applications WHERE pet_id=4") == '1'
    first = sql("SELECT application_id FROM adoption_applications WHERE pet_id=4")
    sql(f"CALL sp_review_application({first},1,'reject','Try again')")
    sql(submit)
    sql("CALL sp_submit_application(3,4,'Second','Test',@id)")
    sql("CALL sp_submit_application(6,4,'Third','Test',@id)")
    ids = sql("SELECT application_id FROM adoption_applications WHERE pet_id=4 AND status='pending' ORDER BY application_id").split()
    assert len(ids) == 3
    print('PASS duplicate submission, retry and multiple applicants')

    sql("INSERT INTO users(username,password_hash,email,full_name,role) VALUES ('reviewer','unused','review@example.com','Reviewer','admin')")
    admin = sql("SELECT user_id FROM users WHERE username='reviewer'")
    race(f"CALL sp_approve_application({ids[0]},1,'A')",
         f"CALL sp_review_application({ids[1]},{admin},'approve','B')", 'no longer pending')
    assert sql("SELECT status FROM pets WHERE pet_id=4") == 'adopted'
    assert sql("SELECT COUNT(*) FROM adoption_records WHERE pet_id=4") == '1'
    assert sql("SELECT COUNT(*) FROM adoption_applications WHERE pet_id=4 AND status='approved'") == '1'
    assert sql("SELECT COUNT(*) FROM adoption_applications WHERE pet_id=4 AND status='pending'") == '0'
    assert sql("SELECT COUNT(*) FROM adoption_applications WHERE pet_id=4 AND status='rejected' AND review_comment LIKE '%another applicant%'") == '2'
    assert sql(f"SELECT review_comment FROM adoption_applications WHERE application_id={first}") == 'Try again'
    assert sql("SELECT COUNT(*) FROM application_status_history JOIN adoption_applications USING(application_id) WHERE pet_id=4") == '4'
    assert 'no longer pending' in run(f"CALL sp_review_application({ids[0]},1,'reject','late')").stderr
    assert 'not available' in run(submit).stderr
    print('PASS concurrent approvals, automatic closure, history and stale decisions')

    sql("CALL sp_submit_application(2,6,'Rollback','Test',@id)")
    app = sql("SELECT application_id FROM adoption_applications WHERE pet_id=6")
    sql("CREATE TRIGGER test_failure BEFORE INSERT ON adoption_records FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Simulated failure'")
    assert 'Simulated failure' in run(f"CALL sp_approve_application({app},1,'test')").stderr
    sql("DROP TRIGGER test_failure")
    assert sql(f"SELECT status FROM adoption_applications WHERE application_id={app}") == 'pending'
    assert sql("SELECT status FROM pets WHERE pet_id=6") == 'available'
    assert sql(f"SELECT COUNT(*) FROM application_status_history WHERE application_id={app}") == '0'
    assert sql("SELECT COUNT(*) FROM adoption_records WHERE pet_id=6") == '0'
    print('PASS rollback after failed record insertion')

    sql("CALL sp_submit_application(3,6,'Other','Test',@id)")
    sql("UPDATE pets SET status='pending' WHERE pet_id=6")
    sql(f"CALL sp_review_application({app},1,'reject','Declined')")
    assert sql("SELECT status FROM pets WHERE pet_id=6") == 'pending'
    sql("UPDATE users SET status='frozen' WHERE user_id=3")
    other = sql("SELECT application_id FROM adoption_applications WHERE pet_id=6 AND status='pending'")
    assert 'not active' in run(f"CALL sp_approve_application({other},1,'test')").stderr
    sql(f"CALL sp_review_application({other},1,'reject','Declined')")
    assert sql("SELECT status FROM pets WHERE pet_id=6") == 'available'
    print('PASS frozen applicant and last rejection on reserved pet')

    sql("CALL sp_submit_application(2,7,'First','Test',@id)")
    first = sql("SELECT application_id FROM adoption_applications WHERE pet_id=7")
    with ThreadPoolExecutor(max_workers=2) as pool:
        late = pool.submit(run, "CALL sp_submit_application(6,7,'Late','Test',@id)")
        sql(f"CALL sp_approve_application({first},1,'Done')")
        result = late.result()
    assert not result.returncode or 'not available' in result.stderr, result.stderr
    assert sql("SELECT COUNT(*) FROM adoption_applications WHERE pet_id=7 AND status='pending'") == '0'
    assert sql("SELECT COUNT(*) FROM adoption_records WHERE pet_id=7") == '1'
    print('PASS submission racing with approval')


if __name__ == '__main__':
    sql('CREATE DATABASE ' + DB + ' CHARACTER SET utf8mb4', connect=False)
    try:
        install()
        test_withdrawal()
        test()
    finally:
        sql('DROP DATABASE ' + DB, connect=False)
