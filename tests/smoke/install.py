"""End-to-end check of a release ZIP: unpacked folder -> setup wizard -> sign-in -> inbox.

usage: install.py <base-url>
Expects the CI services: MySQL (root/root, database bkmail_smoke), Dovecot on 31993 (TLS)
and Mailpit on 1025 (STARTTLS), both with self-signed certificates.
"""
import http.cookiejar
import re
import sys
import urllib.error
import urllib.parse
import urllib.request

base = sys.argv[1].rstrip('/')
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))


def request(path, data=None):
    body = urllib.parse.urlencode(data).encode() if data is not None else None
    try:
        with opener.open(base + path, body, timeout=60) as response:
            return response.status, urllib.parse.urlparse(response.url).path, response.read().decode()
    except urllib.error.HTTPError as error:
        return error.code, path, error.read().decode()


def token(html):
    match = re.search(r'name="_csrf" value="([0-9a-f]{64})"', html)
    assert match, 'no CSRF token in:\n' + html[:2000]
    return match.group(1)


def post(path, fields, expect):
    _, _, html = request(path)
    status, landed, page = request(path, {'_csrf': token(html), **fields})
    assert status == 200 and landed == expect, f'{path}: expected {expect}, got {status} {landed}\n{page[:3000]}'
    print(f'ok  {path} -> {landed}')


account = {'email': 'test@ornek.com', 'password': 'test-secret'}
post('/setup/1', {}, '/setup/2')
post('/setup/2', {'host': '127.0.0.1', 'port': '3306', 'name': 'bkmail_smoke', 'user': 'root',
                  'password': 'root', 'prefix': 'bkm_'}, '/setup/3')
post('/setup/3', {'imap_host': 'localhost', 'imap_port': '31993', 'imap_encryption': 'ssl',
                  'smtp_host': 'localhost', 'smtp_port': '1025', 'smtp_encryption': 'starttls',
                  'self_signed': '1', 'allowed_domains': 'ornek.com',
                  'test_email': account['email'], 'test_password': account['password']}, '/setup/4')
post('/setup/4', {'name': 'BKmail', 'lang': 'tr', 'timezone': 'Europe/Istanbul'}, '/setup/5')
post('/setup/5', {}, '/setup/6')
post('/setup/6', {}, '/login')
post('/login', account, '/')

for path in ['/', '/folders', '/settings', '/settings/about', '/compose', '/offline']:
    status, landed, _ = request(path)
    assert status == 200 and landed == path, f'{path}: {status} {landed}'
    print(f'ok  GET {path}')
status, _, _ = request('/setup/1')
assert status == 404, f'/setup/1 after install: {status}'
print('ok  wizard is closed after installation')
