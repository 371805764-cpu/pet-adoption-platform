"""Browser regression checks. Uses a temporary copy of htdocs and a disposable database."""
import os
import re
import shutil
import socket
import subprocess
import tempfile
import time
from contextlib import contextmanager
from pathlib import Path

from playwright.sync_api import sync_playwright
import workflow as db


@contextmanager
def preview():
    with tempfile.TemporaryDirectory() as tmp:
        site = Path(tmp) / 'htdocs'
        shutil.copytree(db.SQL.parent / 'htdocs', site)
        config = site / 'includes/db.php'
        text = config.read_text(encoding='utf8')
        port = int(os.getenv('PAWHOME_DB_PORT', '3306'))
        text = re.sub(r"^const DB_NAME = .*?;$", f"const DB_NAME = '{db.DB}';", text, flags=re.M)
        text = text.replace('const DB_PORT = 3306;', f'const DB_PORT = {port};')
        assert db.DB in text
        config.write_text(text, encoding='utf8')
        with socket.socket() as sock:
            sock.bind(('127.0.0.1', 0))
            addr = f'127.0.0.1:{sock.getsockname()[1]}'
        server = subprocess.Popen([os.getenv('PHP_BIN', 'php'), '-S', addr, '-t', str(site)],
                                  stderr=subprocess.DEVNULL)
        try:
            for _ in range(50):
                if server.poll() is not None:
                    raise RuntimeError('Test server stopped')
                try:
                    with socket.create_connection(('127.0.0.1', int(addr.split(':')[1])), timeout=.2):
                        break
                except OSError:
                    time.sleep(.1)
            yield 'http://' + addr + '/'
        finally:
            server.terminate()
            server.wait(timeout=10)


def test(browser, base):
    p = browser.new_page()
    p.set_default_timeout(5000)
    p.goto(base + 'login.php')
    p.fill('#username', 'admin')
    p.fill('#password', 'admin123')
    p.click('button.btn-brand')
    p.on('dialog', lambda d: d.accept())
    pets = base + 'admin/pets.php'
    edit = pets + '?action=edit&id='

    def row(name):
        return p.locator('tbody tr').filter(has_text=name).first

    def save():
        p.click('text=Save changes')
        assert 'Pet updated.' in p.locator('body').inner_text()

    p.goto(edit + '3')
    assert not p.locator('[name=status]').count()
    save()
    assert not row('Coco').locator('[name=listing_action]').count()
    assert db.sql('SELECT status FROM pets WHERE pet_id=3') == 'adopted'
    p.goto(edit + '1')
    assert not p.locator('[name=status]').count()
    db.sql("CALL sp_approve_application(3,1,'Approved while editing')")
    save()
    assert db.sql('SELECT status FROM pets WHERE pet_id=1') == 'adopted'
    assert db.sql('SELECT COUNT(*) FROM adoption_records WHERE pet_id=1') == '1'
    print('PASS editing Coco and stale edit after Lucky approval')

    assert '1451' in db.run('DELETE FROM pets WHERE pet_id=10').stderr
    row('Kiwi').locator('[value=archive]').click()
    assert db.sql('SELECT status FROM pets WHERE pet_id=10') == 'removed'
    assert db.sql('SELECT status FROM adoption_applications WHERE pet_id=10') == 'rejected'
    assert db.sql("SELECT COUNT(*) FROM application_status_history WHERE application_id=5 AND new_status='rejected'") == '1'
    guest = browser.new_page()
    guest.goto(base + 'index.php?status=all')
    assert 'Kiwi' not in guest.locator('body').inner_text()
    assert guest.goto(base + 'pet_detail.php?id=10').status == 404
    row('Kiwi').locator('[value=restore]').click()
    assert db.sql('SELECT status FROM pets WHERE pet_id=10') == 'available'
    assert db.sql('SELECT status FROM adoption_applications WHERE pet_id=10') == 'rejected'
    print('PASS archive, history, public listings and restore')

    p.goto(edit + '2')
    p.fill('[name=weight_kg]', '0')
    assert not p.locator('[name=weight_kg]').evaluate('field=>field.checkValidity()')
    p.locator('form:has([name=weight_kg])').evaluate('form=>form.noValidate=true')
    p.click('text=Save changes')
    assert '0.01 to 999.99' in p.locator('body').inner_text()
    assert db.sql('SELECT weight_kg FROM pets WHERE pet_id=2') == '9.20'
    p.fill('[name=weight_kg]', '0.01')
    save()
    assert db.sql('SELECT weight_kg FROM pets WHERE pet_id=2') == '0.01'
    print('PASS weight bounds and form recovery')

    age = db.sql('SELECT TIMESTAMPDIFF(MONTH,birth_date,CURDATE()) FROM pets WHERE pet_id=1') + ' mo'
    assert age in row('Lucky').inner_text()
    guest.goto(base + 'index.php?status=all&q=Lucky')
    assert age in guest.locator('.listing').inner_text()
    guest.goto(base + 'pet_detail.php?id=1')
    assert age in guest.locator('.pet-facts').inner_text()
    p.goto(pets + '?action=edit')
    p.fill('[name=nickname]', 'Newborn')
    p.fill('[name=age_months]', '0')
    p.click('text=Create pet')
    assert '0 mo' in row('Newborn').inner_text()
    row('Newborn').locator('[value=delete]').click()
    assert not row('Newborn').count()
    print('PASS date-based age, zero estimate, create and delete unlinked pet')

    p.goto(base + 'admin/followups.php?record=1')
    p.fill('[name=visit_date]', '2024-05-01')
    assert not p.locator('[name=visit_date]').evaluate('field=>field.checkValidity()')
    p.locator('form:has([name=visit_date])').evaluate('form=>form.noValidate=true')
    p.click('text=Save visit')
    assert 'between the adoption date and today' in p.locator('body').inner_text()
    for date in ["'2024-05-01'", 'CURDATE()+INTERVAL 1 DAY']:
        assert '45000' in db.run(f"CALL sp_add_follow_up(1,{date},'phone','good','test',1)").stderr
    p.fill('[name=visit_date]', '2024-06-25')
    p.click('text=Save visit')
    assert 'Follow-up visit recorded' in p.locator('body').inner_text()
    assert db.sql("SELECT COUNT(*) FROM follow_up_visits WHERE visit_date='2024-06-25'") == '1'
    print('PASS early, future and same-day visits')


if __name__ == '__main__':
    db.sql('CREATE DATABASE ' + db.DB + ' CHARACTER SET utf8mb4', connect=False)
    try:
        db.install()
        with preview() as base, sync_playwright() as pw:
            browser = pw.chromium.launch(channel=os.getenv('BROWSER_CHANNEL'), headless=True)
            test(browser, base)
            browser.close()
    finally:
        db.sql('DROP DATABASE ' + db.DB, connect=False)
