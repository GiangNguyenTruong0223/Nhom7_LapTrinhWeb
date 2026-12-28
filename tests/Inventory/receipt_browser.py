"""Run from repository root using python tests/Inventory/receipt_browser.py.
Needs PHP, Composer dependencies, SQLite, Playwright and Chromium.
Uses Laravel's HTTP kernel via stdin, test user and test-only source. No Purchase connection.
"""
import json
import os
import subprocess
from urllib.parse import parse_qsl, urlsplit

from playwright.sync_api import sync_playwright

BASE = 'http://localhost/modules/inventory/receipts'
PATH = urlsplit(BASE).path
confirms = []
errors = []


def call(path, data):
    worker.stdin.write(json.dumps([path, data]) + '\n')
    worker.stdin.flush()
    return json.loads(worker.stdout.readline())


def route_request(route):
    request = route.request
    if request.url not in (BASE, BASE + '/lookup', BASE + '/confirm'):
        return route.abort()
    path = urlsplit(request.url).path[len(PATH):]
    raw = request.post_data or ''
    if path == '/confirm':
        status, body = call(path, json.loads(raw))
        confirms.append((raw, status, json.loads(body)))
        if len(confirms) == 1:
            # The database committed, but the browser did not receive the response.
            return route.abort()
        return route.fulfill(status=status, body=body, content_type='application/json')
    status, body = call(path, dict(parse_qsl(raw)))
    route.fulfill(status=status, body=body, content_type='text/html; charset=utf-8')


def exercise(page):
    page.set_default_timeout(6000)
    page.on('pageerror', lambda e: errors.append(str(e)))
    page.route('**/*', route_request)
    page.goto(BASE)
    for key, value in dict(source_id='PO-17', source_module='Fixture', source_version='2',
                           source_event_id='D-01', warehouse_id='W1', location_id='A-03').items():
        page.fill(f'#lookup [name={key}]', value)
    page.click('#lookup button')
    page.wait_for_selector('#entries')
    for key, value in dict(received_qty='9', accepted_qty='8', lot='LOT-17',
                           expiry='2028-01-01', reason='Thiếu 1, hỏng 1').items():
        page.fill(f'#entries [name={key}]', value)
    page.click('#submitReceipt')
    assert 'Thiếu 1, hỏng 1' in page.inner_text('#review')
    page.click('#post')
    page.wait_for_function("document.querySelector('#submitReceipt').textContent.includes('Gửi lại')")
    assert not page.is_visible('#resultPanel') and page.is_disabled('[name=received_qty]')
    assert call('ledger', {}) == [1, 1, 8]
    print('OK lost 201 after commit, inputs locked, no false success')
    page.click('#submitReceipt')
    page.wait_for_selector('#resultPanel')
    first, retry = confirms
    assert first[0] == retry[0] and (first[1], retry[1]) == (201, 200)
    assert retry[2]['replayed'] and first[2]['event_id'] == retry[2]['event_id']
    assert page.inner_text('#receiptCode') == first[2]['receipt_id']
    assert first[2]['lines'][0]['movement_id'] in page.inner_text('#resultLines')
    assert call('ledger', {}) == [1, 1, 8]
    print('OK exact retry, same event and receipt, 1 movement +8')
    page.click('#openSaved')
    page.wait_for_selector('#historyPanel')
    assert 'LOT-17' in page.inner_text('#historyPanel') and not errors, errors
    print('OK saved receipt opened through authorized lookup')


with subprocess.Popen(['php', 'tests/Inventory/verify_ui.php', '--sqlite', '--browser-stdio'],
                      stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, encoding='utf-8') as worker:
    try:
        for line in worker.stdout:
            if line.strip() == 'READY':
                break
        else:
            raise RuntimeError('Laravel test process did not start')
        with sync_playwright() as api:
            browser = api.chromium.launch(executable_path=os.getenv('CHROMIUM_PATH'))
            exercise(browser.new_page())
            browser.close()
    finally:
        worker.stdin.close()
        worker.wait(timeout=10)
if worker.returncode:
    raise RuntimeError('Laravel test process failed')
