"""Browser regression checks. Uses a temporary copy of htdocs and a disposable database."""
import base64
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
        shutil.copytree(db.SQL.parent / 'htdocs', site, ignore=shutil.ignore_patterns('uploads'))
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
    p = browser.new_context().new_page()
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

    p.goto(pets)
    p.fill('#pm-search', 'shiba')
    assert row('Mochi').is_visible() and not row('Coco').is_visible()
    p.click('[data-status=adopted]')
    assert p.is_visible('#pm-empty')
    p.click('#pm-empty button')
    assert row('Mochi').is_visible()

    def upload(kind, width):
        data = p.evaluate("""([kind, width]) => {
            const canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = width / 2;
            canvas.getContext('2d').fillRect(0, 0, width, width / 2);
            return canvas.toDataURL('image/' + kind).split(',')[1];
        }""", [kind, width])
        p.set_input_files('#pet-photo', {'name': 'pet.' + kind, 'mimeType': 'image/' + kind,
                                         'buffer': base64.b64decode(data)})
        p.wait_for_selector('#photo-note:has-text("Ready to save")')
        p.wait_for_function("() => document.querySelector('.pm-photo img').naturalWidth === " + str(min(1600, width)))

    visitor = browser.new_page()
    for kind, width in [('jpeg', 2000), ('png', 360), ('webp', 480)]:
        p.goto(edit + '2')
        upload(kind, width)
        save()
        path = db.sql('SELECT photo_url FROM pets WHERE pet_id=2')
        assert path.startswith('uploads/pets/') and visitor.request.get(base + path).ok
        visitor.goto(base + 'pet_detail.php?id=2')
        assert visitor.locator('img.portrait').first.evaluate('img => img.naturalWidth') == min(width, 1600)
        p.goto(edit + '2')
        save()
        retained = db.sql('SELECT photo_url FROM pets WHERE pet_id=2')
        status = visitor.request.get(base + path).status
        assert retained == path and status == 200, (kind, width, path, retained, status)
        p.goto(edit + '2')
        p.check('[name=remove_photo]')
        save()
        assert visitor.request.get(base + path).status == 404
        assert row('Mochi').locator('img').get_attribute('src').endswith('/2.svg')
    p.goto(edit + '2')
    upload('png', 200)
    save()
    previous = db.sql('SELECT photo_url FROM pets WHERE pet_id=2')
    p.goto(edit + '2')
    upload('jpeg', 300)
    save()
    assert visitor.request.get(base + previous).status == 404
    current = db.sql('SELECT photo_url FROM pets WHERE pet_id=2')
    assert visitor.request.get(base + current).ok
    p.goto(edit + '2')
    invalid = {'name': 'broken.png', 'mimeType': 'image/png', 'buffer': b'broken'}
    p.set_input_files('#pet-photo', invalid)
    p.wait_for_selector('#photo-note.text-danger')
    assert p.locator('#pet-photo').evaluate('input => !input.files.length')
    # Submit the same invalid file without the browser preview.
    p.eval_on_selector('#pet-photo', 'input => input.onchange = null')
    p.set_input_files('#pet-photo', invalid)
    p.click('text=Save changes')
    assert 'Choose a valid JPG' in p.locator('body').inner_text()
    assert db.sql('SELECT photo_url FROM pets WHERE pet_id=2') == current
    assert visitor.request.get(base + current).ok
    print('PASS replacement, cleanup and invalid photo rejection')
    # A stale editor must not write an unchanged external URL over a new upload.
    p.context.route('https://example.com/**', lambda route: route.abort())
    stale = p.context.new_page()
    stale.set_default_timeout(5000)
    p.goto(edit + '2')
    p.fill('#photo', 'https://example.com/old.png')
    save()
    stale.goto(edit + '2')
    p.goto(edit + '2')
    upload('png', 320)
    save()
    latest = db.sql('SELECT photo_url FROM pets WHERE pet_id=2')
    assert latest.startswith('uploads/pets/')
    stale.fill('[name=color]', 'Brown')
    stale.click('text=Save changes')
    assert 'Pet updated.' in stale.inner_text('body')
    assert db.sql('SELECT color FROM pets WHERE pet_id=2') == 'Brown'
    assert db.sql('SELECT photo_url FROM pets WHERE pet_id=2') == latest
    assert visitor.request.get(base + latest).ok
    visitor.goto(base + 'pet_detail.php?id=2')
    assert visitor.locator('img.portrait').first.evaluate('img => img.naturalWidth') == 320
    print('PASS stale metadata edit preserves new photo, file and public portrait')

    for action in ['remove', 'link', 'upload']:
        p.goto(edit + '2')
        stale.goto(edit + '2')
        if action == 'upload':
            # Use the upload helper on the now-stale page.
            upload('png', 220)
        elif action == 'remove':
            p.check('[name=remove_photo]')
        else:
            p.fill('#photo', 'https://example.com/stale.png')
        stale.check('[name=remove_photo]')
        stale.click('text=Save changes')
        assert visitor.request.get(base + latest).status == 404
        p.click('text=Save changes')
        assert 'The photo changed' in p.inner_text('body')
        assert p.input_value('#photo') == ''
        assert db.sql('SELECT photo_url IS NULL FROM pets WHERE pet_id=2') == '1'
        upload('png', 320)
        save()
        latest = db.sql('SELECT photo_url FROM pets WHERE pet_id=2')
        assert visitor.request.get(base + latest).ok
    stale.close()
    print('PASS conflicting remove, link and upload require fresh confirmation')
    visitor.close()
    print('PASS search, status filters, photo preview, resize, public display, retention and reset')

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
    upload('png', 200)
    p.click('text=Create pet')
    photo = row('Newborn').locator('img').evaluate('img=>img.src')
    assert p.request.get(photo).ok
    assert '0 mo' in row('Newborn').inner_text()
    row('Newborn').locator('[value=delete]').click()
    assert not row('Newborn').count()
    assert p.request.get(photo).status == 404
    print('PASS date-based age, zero estimate, create and delete unlinked pet')

    p.goto(base + 'admin/records.php')
    p.click('[data-filter=new]')
    p.fill('.care-tools input', 'Coco')
    assert p.is_visible('.care-empty')
    p.click('.care-empty button')
    p.fill('.care-tools input', 'Lucky')
    assert p.locator('.care-entry:visible').count() == 1
    p.click('.care-entry:visible .btn')
    assert 'Lucky' in p.inner_text('h1') and p.is_visible('.care-history .care-empty')
    p.select_option('[name=visit_method]', 'video')
    p.fill('[name=remark]', 'Settling in well')
    p.click('text=Save visit')
    assert 'Settling in well' in p.inner_text('.care-history li:first-child')
    p.click('.care-back')
    p.click('[data-filter=seen]')
    lucky = p.locator('.care-entry').filter(has_text='Lucky')
    assert lucky.is_visible() and '1 visit' in lucky.inner_text()
    lucky.locator('.btn').click()
    with p.expect_navigation():
        p.select_option('#record', '1')
    assert 'Coco' in p.inner_text('h1')
    print('PASS adoption filters, first visit, timeline, updated counts and record switching')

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
