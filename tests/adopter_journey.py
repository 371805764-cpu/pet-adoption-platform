"""Exercise the applicant journey on a disposable database and site copy."""
import os
from pathlib import Path

from pet_management import db, preview, sync_playwright


def verify_layout(page, selector, name):
    for width in [320, 390, 768, 1440]:
        page.set_viewport_size({'width': width, 'height': 930})
        assert page.evaluate('document.body.scrollWidth <= innerWidth'), (name, width)
        if os.getenv('PREVIEW_DIR') and width in [390, 1440]:
            path = Path(os.environ['PREVIEW_DIR']) / f'{name}{width}.png'
            page.locator(selector).screenshot(path=path)
    page.set_viewport_size({'width': 1280, 'height': 900})


def login(page, username, password):
    page.fill('#username', username)
    page.fill('#password', password)
    page.click('button.btn-brand')


def submit(page, base):
    page.goto(base + 'pet_detail.php?id=8')
    page.fill('#motivation', 'I can offer Buddy a quiet home and daily walks.')
    page.click('.adoption-form button')
    assert 'submitted' in page.inner_text('body')


def run(browser, base):
    p = browser.new_page()
    p.set_default_timeout(6000)
    p.on('dialog', lambda dialog: dialog.accept())
    p.goto(base)
    p.click('.species a:has-text("Dogs")')
    p.select_option('[name=status]', 'all')
    p.fill('[name=q]', 'Buddy')
    p.click('.filters button')
    assert p.locator('.listing').count() == 1
    p.click('.listing')
    detail = p.url
    assert p.get_attribute('#mainNav a[href*="login.php"]', 'href') == p.get_attribute('main a[href*="login.php"]', 'href')
    direct = browser.new_page(viewport={'width': 390, 'height': 844})
    direct.goto(detail)
    direct.click('.navbar-toggler')
    direct.click('#mainNav a[href*="login.php"]')
    login(direct, 'linda_chen', '123456')
    assert direct.url == detail
    direct.click('.back-pets')
    assert direct.input_value('[name=q]') == 'Buddy'
    assert direct.input_value('[name=status]') == 'all'
    assert 'Dogs' in direct.inner_text('.species [aria-current]')
    direct.close()
    print('PASS mobile header login returns to the selected pet and filters')
    p.click('#mainNav a[href*="register.php"]')
    for key, value in dict(username='testadopter', email='applicant@example.com', full_name='Test Adopter',
                           password='Test1234', password_confirm='Test1234').items():
        p.fill('#' + key, value)
    p.click('button.btn-brand')
    login(p, 'testadopter', 'Test1234')
    assert 'pet_detail.php?id=8' in p.url
    p.click('.back-pets')
    assert p.input_value('[name=q]') == 'Buddy'
    assert p.input_value('[name=status]') == 'all'
    assert 'Dogs' in p.inner_text('.species [aria-current]')
    assert p.url.endswith('#pets')
    print('PASS filters preserved through registration, login and pet detail')

    p.goto(base + 'my_applications.php')
    verify_layout(p, '#profile', 'Profile')
    p.fill('#city', 'Shenzhen')
    p.fill('#birth_date', '2099-01-01')
    assert not p.eval_on_selector('#birth_date', 'el => el.checkValidity()')
    assert p.get_attribute('#phone', 'maxlength') == '30'
    # Exercise server validation independently of native browser constraints.
    p.eval_on_selector('#phone', "el => { el.form.noValidate = true; el.value = '1'.repeat(31); }")
    p.click('text=Save profile')
    assert '30 characters' in p.inner_text('#profile .alert')
    assert 'no later than today' in p.inner_text('#profile .alert')
    assert p.input_value('#city') == 'Shenzhen'
    profile = " FROM user_profiles JOIN users USING(user_id) WHERE username='testadopter'"
    assert db.sql('SELECT birth_date IS NULL AND phone IS NULL' + profile) == '1'
    p.fill('#birth_date', '1998-01-01')
    p.fill('#phone', '1' * 30)
    p.click('text=Save profile')
    assert 'Profile updated' in p.inner_text('body')
    assert db.sql("SELECT birth_date='1998-01-01' AND CHAR_LENGTH(phone)=30" + profile) == '1'
    print('PASS profile layout, validation, recovery and storage')

    submit(p, base)
    p.click('[name=withdraw]')
    submit(p, base)
    other = browser.new_page()
    other.goto(base + 'login.php')
    login(other, 'linda_chen', '123456')
    submit(other, base)
    admin = browser.new_page()
    admin.on('dialog', lambda dialog: dialog.accept())
    admin.goto(base + 'login.php')
    login(admin, 'admin', 'admin123')
    admin.goto(base + 'admin/applications.php')
    admin.locator('.review-card').filter(has_text='testadopter').locator('[value=approve]').click()
    p.goto(base + 'pet_detail.php?id=8')
    assert 'Welcome home, Buddy!' in p.inner_text('.homecoming')
    verify_layout(p, '.adoption', 'WelcomeBuddy')
    p.click('.homecoming a')
    assert p.locator('.request').count() == 1 and 'Buddy' in p.inner_text('.request')
    for visitor in (other, browser.new_page()):
        visitor.goto(base + 'pet_detail.php?id=8')
        assert not visitor.locator('.homecoming').count()
        assert 'not currently available' in visitor.inner_text('main')
    print('PASS withdrawal, reapplication and adopter-only success message')


if __name__ == '__main__':
    db.sql('CREATE DATABASE ' + db.DB + ' CHARACTER SET utf8mb4', connect=False)
    try:
        db.install()
        with preview() as base, sync_playwright() as pw:
            browser = pw.chromium.launch(channel=os.getenv('BROWSER_CHANNEL'))
            run(browser, base)
            browser.close()
    finally:
        db.sql('DROP DATABASE ' + db.DB, connect=False)
