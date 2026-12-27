"""Automated HTTP tests for the Pharmacy Inventory and Sales System (Python standard library only).

Usage: import a fresh database.sql, start the app, then run
    python3 tests/test_app.py http://localhost:8000
"""
import csv as csvmod, http.cookiejar, io, re, sys, urllib.error, urllib.parse, urllib.request
from datetime import date, timedelta

BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8000').rstrip('/')
passed = failed = 0

def check(name, cond):
    global passed, failed
    if cond:
        passed += 1
        print('PASS', name)
    else:
        failed += 1
        print('FAIL', name)

class Client:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
    def req(self, path, data=None):
        r = urllib.request.Request(BASE + path, data=data)
        try:
            with self.op.open(r) as resp:
                return resp.status, resp.read().decode('utf-8', 'replace'), resp.geturl()
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode('utf-8', 'replace'), e.geturl()
    def get(self, path):
        return self.req(path)
    def token(self, path):
        s, html, _ = self.get(path)
        m = re.search(r'name="csrf" value="([0-9a-f]+)"', html)
        return m.group(1) if m else ''
    def post(self, path, fields, form_page=None, csrf=True):
        items = list(fields.items())
        if csrf:
            items.append(('csrf', self.token(form_page or path)))
        return self.req(path, urllib.parse.urlencode(items).encode())
    def login(self, user, pw):
        return self.post('/auth/login.php', {'username': user, 'password': pw})

def card(html, label):
    m = re.search(re.escape(label) + r'</span><strong>([^<]+)</strong>', html)
    return m.group(1) if m else None

def content(html):
    """The page itself, without the menu and the notification panel."""
    return html.split('<main>', 1)[-1]

def bell(html):
    return html.split('notification-menu', 1)[-1].split('</details>', 1)[0]

def med_stock(c, name):
    """Sellable stock shown on the Medicines page for the first row matching name."""
    s, html, _ = c.get('/stock/medicines.php?q=' + urllib.parse.quote(name.split(' ')[0]))
    m = re.search(re.escape(name) + r'.*?<td class="num">[^<]*</td>\s*<td class="num">(\d+)', content(html), re.S)
    return int(m.group(1)) if m else None

def med_id(c, name):
    s, html, _ = c.get('/stock/medicines.php?q=' + urllib.parse.quote(name.split(' ')[0]))
    m = re.search(re.escape(name) + r'.*?medicine_form\.php\?id=(\d+)', content(html), re.S)
    return m.group(1) if m else None

def alert(html):
    m = re.search(r'<div class="alert[^"]*">([^<]+)</div>', html)
    return m.group(1) if m else ''

# ---------- Login and access ----------
anon = Client()
s, html, url = anon.get('/index.php')
check('dashboard redirects to login when signed out', url.endswith('/auth/login.php'))
s, html, url = anon.login('admin', 'wrong')
check('wrong password is rejected', 'Invalid username or password' in html)
s, html, url = anon.post('/auth/login.php', {'username': 'admin', 'password': 'admin123'}, csrf=False)
check('form without CSRF token is rejected (400)', s == 400)

admin = Client()
s, html, url = admin.login('admin', 'admin123')
check('admin can sign in', url.endswith('/index.php') and 'Dashboard' in html)
check('dashboard shows expired batches on shelf = 2', card(html, 'Expired batches on shelf') == '2')
check('dashboard shows sales today', (card(html, 'Sales today') or '').startswith('Rs '))
cashier = Client()
s, html, url = cashier.login('cashier', 'cashier123')
check('cashier can sign in', 'Dashboard' in html)
check('cashier menu hides Reports', 'reports.php' not in html)
for page in ['/reports/reports.php', '/stock/stock_in.php', '/stock/suppliers.php', '/stock/medicine_form.php']:
    s, html, _ = cashier.get(page)
    check('cashier gets 403 on ' + page, s == 403)

# ---------- Notifications ----------
s, html, _ = admin.get('/index.php')
check('bell names the expired batches', 'batch PAR-2607A' in bell(html) and 'Azithromycin 500 mg Tablet' in bell(html))
check('admin bell shows profit', 'Profit today' in bell(html))
s, html, _ = cashier.get('/index.php')
check('cashier bell hides profit and waiting accounts', 'Low stock' in bell(html) and 'Profit' not in bell(html) and 'approval' not in bell(html))

def new_alerts(html):
    m = re.search(r'notification-count">(\d+)', html)
    return int(m.group(1)) if m else 0

viewer = Client()
viewer.login('cashier', 'cashier123')
before = viewer.get('/index.php')[1]
s, html, url = viewer.post('/notification_seen.php', {'alert': 'expired'}, form_page='/index.php')
check('opening an alert goes to its list', url.endswith('/stock/inventory.php?filter=expired'))
check('opened alert is marked seen and leaves the red number', new_alerts(html) == new_alerts(before) - 2 and 'danger seen' in bell(html))
check('seen alert still names the batches', 'batch PAR-2607A' in bell(html))
check('seen alerts of one user do not change another user', 'seen"' not in bell(admin.get('/index.php')[1]))
check('unknown alert is rejected (400)', viewer.post('/notification_seen.php', {'alert': 'x'}, form_page='/index.php')[0] == 400)
check('marking seen without CSRF token is rejected (400)', viewer.post('/notification_seen.php', {'alert': 'expired'}, csrf=False)[0] == 400)
check('marking seen needs POST (405)', viewer.get('/notification_seen.php')[0] == 405)

# ---------- Stock rules ----------
para = med_stock(admin, 'Paracetamol 500 mg Tablet')
check('expired Paracetamol batch is not counted as sellable stock', para is not None and para == 475)
s, html, _ = admin.get('/stock/medicines.php?q=Paracetamol')
check('medicines page shows the expired quantity separately', '+238 expired' in html)

# ---------- Point of sale ----------
s, html, _ = cashier.get('/sales/pos.php?q=paracetamol')
check('POS search finds paracetamol', 'Paracetamol 500 mg Tablet' in html and 'Paracetamol 120 mg/5 mL' in html)
pid = med_id(admin, 'Paracetamol 500 mg Tablet')
s, html, _ = cashier.post('/sales/pos.php', {'action': 'add', 'medicine_id': pid, 'qty': 476})
check('cannot add more than unexpired stock', 'Only 475 tab' in html)
s, html, _ = cashier.post('/sales/pos.php', {'action': 'add', 'medicine_id': pid, 'qty': 20})
check('add 20 paracetamol to cart', 'Added 20 x Paracetamol' in html)
s, html, _ = cashier.post('/sales/pos.php', {'action': 'barcode', 'barcode': '4800000001185'})  # Amoxicillin (id 5)
check('barcode scan adds Amoxicillin', 'Added 1 x Amoxicillin' in html)
check('cart asks for prescription when an Rx item is present', 'Rx required' in html)
s, html, _ = cashier.post('/sales/pos.php', {'action': 'update', 'qty[5]': 7}, form_page='/sales/pos.php')
check('update quantity to 7', 'name="qty[5]" value="7"' in html)
s, html, _ = cashier.post('/sales/pos.php', {'action': 'checkout', 'discount_type': 'none', 'cash': 500, 'customer_name': '', 'rx_reference': ''})
check('checkout without prescription is refused', 'prescription (Rx) medicine' in html)
s, html, _ = cashier.post('/sales/pos.php', {'action': 'checkout', 'discount_type': 'senior', 'cash': 500, 'customer_name': '', 'rx_reference': 'Dr. Test / Rx 1'})
check('senior discount without customer name is refused', 'Enter the customer name' in html)
s, html, _ = cashier.post('/sales/pos.php', {'action': 'checkout', 'discount_type': 'none', 'cash': 100, 'customer_name': '', 'rx_reference': 'Dr. Test / Rx 1'})
check('cash below amount due (146.00) is refused', 'less than the amount due' in html)
xss = '<script>alert(1)</script> Juan'
s, html, url = cashier.post('/sales/pos.php', {'action': 'checkout', 'discount_type': 'senior', 'cash': 200, 'customer_name': xss, 'rx_reference': 'Dr. Test / Rx 1'})
check('sale completes and opens the receipt', '/sales/receipt.php?id=' in url and 'SALES RECEIPT' in html)
sale_id = re.search(r'id=(\d+)', url).group(1)
check('receipt shows 20% senior discount 29.20 and total 116.80', '-Rs 29.20' in html and 'Rs 116.80' in html)
check('receipt shows change 83.20', 'Rs 83.20' in html)
check('customer name is HTML-escaped on the receipt', '&lt;script&gt;' in html and '<script>alert(1)</script>' not in html)
check('receipt lists the batch used (FEFO)', 'Batch PAR-' in html)
check('paracetamol stock went down by 20', med_stock(admin, 'Paracetamol 500 mg Tablet') == 455)
s, html, _ = cashier.get('/sales/pos.php')
check('cart is empty after the sale', 'The cart is empty' in html)

# ---------- Void ----------
s, html, _ = cashier.post('/sales/sales.php', {'sale_id': sale_id, 'reason': 'test'}, form_page='/sales/pos.php')
check('cashier cannot void a sale (403)', s == 403)
s, html, _ = admin.post('/sales/sales.php', {'sale_id': sale_id, 'reason': 'Customer changed mind'})
check('admin voids the sale', 'was voided' in html)
check('void returned stock to 475', med_stock(admin, 'Paracetamol 500 mg Tablet') == 475)
s, html, _ = admin.post('/sales/sales.php', {'sale_id': sale_id, 'reason': 'again'})
check('cannot void twice', 'Only completed sales can be voided' in html)
s, html, _ = admin.get('/sales/receipt.php?id=' + sale_id)
check('receipt is marked VOIDED', 'VOIDED - SALES RECEIPT' in html)

# ---------- Inventory: dispose expired ----------
s, html, _ = admin.get('/stock/inventory.php?filter=expired')
ids = re.findall(r'name="batch_id" value="(\d+)"', html)
check('expired filter lists 2 batches with a Dispose button', len(ids) == 2)
s, html, _ = admin.post('/stock/inventory.php', {'batch_id': ids[0], 'filter': 'expired'}, form_page='/stock/inventory.php?filter=expired')
check('dispose expired batch', 'expired unit(s) disposed of' in html)
s, html, _ = admin.post('/stock/inventory.php', {'batch_id': '2', 'filter': 'all'}, form_page='/stock/inventory.php')
check('an unexpired batch cannot be disposed of', 'Only expired batches' in html)
s, html, _ = admin.get('/index.php')
check('dashboard now shows 1 expired batch', card(html, 'Expired batches on shelf') == '1')

# ---------- Stock in ----------
yesterday = (date.today() - timedelta(days=1)).isoformat()
nextyear = (date.today() + timedelta(days=500)).isoformat()
s, html, _ = admin.post('/stock/stock_in.php', {'medicine_id': '8', 'supplier_id': '1', 'batch_no': 'AZI-9001', 'expiry_date': yesterday, 'qty': 50, 'cost_price': '37.40'})
check('receiving an already-expired batch is refused', 'already expired' in html)
s, html, _ = admin.post('/stock/stock_in.php', {'medicine_id': '8', 'supplier_id': '1', 'batch_no': 'azi-9001', 'expiry_date': nextyear, 'qty': 50, 'cost_price': '37.40'})
check('receive 50 Azithromycin', 'Received 50 tab of Azithromycin' in html and 'AZI-9001' in html)
check('Azithromycin stock is now 50', med_stock(admin, 'Azithromycin 500 mg Tablet') == 50)
s, html, _ = admin.post('/stock/stock_in.php', {'medicine_id': '8', 'supplier_id': '1', 'batch_no': 'AZI-9001', 'expiry_date': nextyear, 'qty': 5, 'cost_price': '37.40'})
check('duplicate batch number is refused', 'already received' in html)

# ---------- Medicines ----------
s, html, _ = admin.post('/stock/medicine_form.php', {'barcode': '4800000001000', 'generic_name': 'Zinc Sulfate', 'strength': '20 mg/mL', 'dosage_form': 'Drops 15 mL',
                                               'unit': 'bottle', 'category_id': '8', 'price': '95.50', 'reorder_level': '5', 'is_active': '1'})
check('add new medicine', 'Medicine saved: Zinc Sulfate' in html)
s, html, _ = admin.post('/stock/medicine_form.php', {'barcode': '4800000001000', 'generic_name': 'Duplicate', 'strength': '', 'dosage_form': 'Tablet',
                                               'unit': 'tab', 'category_id': '', 'price': '1', 'reorder_level': '1'})
check('duplicate barcode is refused', 'already uses this barcode' in html)
s, html, _ = admin.post('/stock/medicine_form.php', {'barcode': '12', 'generic_name': '', 'dosage_form': 'Tablet', 'unit': 'tab', 'price': '-5', 'reorder_level': '1'})
check('validation errors are shown', 'Generic name is required' in html and 'valid selling price' in html and 'Barcode must be' in html)
check('new medicine with no batches is out of stock', med_stock(admin, 'Zinc Sulfate') == 0)

# ---------- Reports and CSV ----------
s, html, _ = cashier.post('/sales/pos.php', {'action': 'add', 'medicine_id': pid, 'qty': 10})
s, html, url = cashier.post('/sales/pos.php', {'action': 'checkout', 'discount_type': 'pwd', 'cash': 50, 'customer_name': '=HYPERLINK("http://x")', 'rx_reference': ''})
check('PWD sale saved (45.00 - 9.00 = 36.00)', 'Rs 36.00' in html and '-Rs 9.00' in html)
s, html, _ = admin.get('/reports/reports.php?from=%s&to=%s' % ((date.today() - timedelta(days=30)).isoformat(), date.today().isoformat()))
check('report shows transactions and top medicines', card(html, 'Transactions') is not None and 'Top 10 medicines' in html)
check('report shows gross profit card', (card(html, 'Gross profit (net - cost)') or '').startswith('Rs '))
s, body, _ = admin.get('/reports/reports.php?export=csv&from=%s&to=%s' % (date.today().isoformat(), date.today().isoformat()))
rows = list(csvmod.reader(io.StringIO(body)))
check('CSV has a header row', rows and rows[0][0] == 'OR No.')
check('CSV neutralizes formula in customer name', any(r[3].startswith("'=HYPERLINK") for r in rows[1:]))
check('CSV excludes voided sale', not any(r[0] == 'OR-%06d' % int(sale_id) for r in rows[1:]))

# ---------- Suppliers ----------
s, html, _ = admin.post('/stock/suppliers.php', {'action': 'supplier', 'name': 'Northern Drug Center', 'contact_person': 'Leo Tan', 'phone': '0919-555-0100', 'address': 'Baguio City'})
check('add supplier', 'Supplier added: Northern Drug Center' in html)
s, html, _ = admin.post('/stock/suppliers.php', {'action': 'category', 'name': 'Antibiotics'})
check('duplicate category is refused', 'already exists' in html)

# ---------- Daily briefing ----------
s, body, _ = cashier.get('/reports/briefing.php')
check('briefing downloads as a PDF', s == 200 and body.startswith('%PDF-'))
s, body, url = Client().get('/reports/briefing.php')
check('briefing needs a login', url.endswith('/auth/login.php'))
s, html, _ = cashier.post('/auth/account.php', {'action': 'briefing', 'daily_briefing': 'on'})
check('briefing cannot be turned on without an email', 'Add your email address before' in html)
s, html, _ = cashier.post('/auth/account.php', {'action': 'send_briefing'})
check('briefing cannot be sent now without an email', 'Add your email address before sending' in html)
s, html, _ = cashier.post('/auth/account.php', {'email': 'cashier@example.test', 'current_password': 'cashier123'})
check('email address can be added', 'has been updated' in html)
s, html, _ = cashier.post('/auth/account.php', {'action': 'briefing', 'daily_briefing': 'on'})
check('briefing can be turned on', 'Daily briefing turned on' in html and 'name="daily_briefing" checked' in html)
s, html, _ = cashier.post('/auth/account.php', {'action': 'send_briefing'})
check('send now reports the result (sent, or no mail server)', 'Briefing sent to cashier@example.test' in html or 'could not be sent' in html)
s, html, _ = cashier.post('/auth/account.php', {'action': 'briefing'})
check('briefing can be turned off', 'Daily briefing turned off' in html and 'name="daily_briefing" checked' not in html)

# ---------- Accounts and passwords ----------
def sign_in(username, password):
    c = Client()
    return (c,) + c.post('/auth/login.php', {'username': username, 'password': password})

s, html, _ = Client().get('/auth/login.php')
check('login page does not show passwords', 'admin123' not in html and 'cashier123' not in html)
new = {'full_name': 'Sana Tariq', 'username': 'sana', 'email': 'sana@example.test', 'password': 'first-pass-1', 'confirm_password': 'first-pass-1'}
s, html, _ = Client().post('/auth/signup.php', new)
check('sign up asks for approval', 'after an administrator approves it' in html)
c, s, html, url = sign_in('sana', 'first-pass-1')
check('unapproved account cannot sign in', 'waiting for an administrator' in html)
s, html, _ = c.get('/index.php')
check('unapproved account cannot open the dashboard', 'Sign in' in html and 'Sales today' not in html)
s, html, _ = cashier.get('/auth/users.php')
check('cashier gets 403 on /auth/users.php', s == 403)
s, html, _ = admin.get('/auth/users.php')
check('admin sees the waiting account', 'Sana Tariq' in content(html) and 'Users (1 waiting)' in html and 'Sana Tariq' in bell(html))
sana = re.search(r'Sana Tariq.*?name="user_id" value="(\d+)"', html, re.S).group(1)
s, html, _ = admin.post('/auth/users.php', {'user_id': sana, 'action': 'approve'})
check('admin approves the account', 'Sana Tariq: approved' in html)
s, html, _ = admin.post('/auth/users.php', {'user_id': '1', 'action': 'turn_off'})
check('admin cannot turn off their own account', 'cannot change your own account' in html)
one, s, html, url = sign_in('sana', 'first-pass-1')
check('approved account can sign in', 'Sales today' in html)
two = sign_in('sana', 'first-pass-1')[0]
change = {'action': 'password', 'current_password': 'wrong', 'new_password': 'second-pass-2', 'confirm_password': 'second-pass-2'}
s, html, _ = one.post('/auth/account.php', change)
check('password change needs the current password', 'current password is incorrect' in html)
s, html, _ = one.post('/auth/account.php', dict(change, current_password='first-pass-1'))
check('password can be changed', 'Password changed' in html)
s, html, url = two.get('/index.php')
check('changing the password signs out other devices', url.endswith('/auth/login.php'))
guest = Client()
s, known, _ = guest.post('/auth/forgot_password.php', {'email': 'sana@example.test'})
s2, unknown, _ = guest.post('/auth/forgot_password.php', {'email': 'nobody@example.test'})
notice = lambda page: re.findall(r'class="alert[^>]*>(.*?)</div>', page, re.S)
check('forgot password gives the same answer for any email', s == s2 == 200 and notice(known) and notice(known) == notice(unknown))
s, html, _ = guest.get('/auth/reset_password.php?token=' + 'a' * 64)
check('an invalid reset link is refused', s == 200 and 'name="password"' not in html)
for _ in range(5):
    s, html, _u = sign_in('sana', 'bad-guess')[1:]
check('five wrong passwords are only refused', 'Invalid username or password' in html)
s, html, _ = sign_in('SANA', 'second-pass-2')[1:]
check('after that even the right password must wait', 'Too many wrong passwords' in html)
s, html, _ = sign_in('cashier', 'cashier123')[1:]
check('other accounts can still sign in', 'Sales today' in html and 'using the demo password' in html)
s, html, _ = one.get('/index.php')
check('a session that is already open keeps working', 'Sales today' in html)
s, html, _ = admin.post('/auth/users.php', {'user_id': sana, 'action': 'turn_off'})
s, html, url = one.get('/sales/pos.php')
check('turning an account off signs it out at once', url.endswith('/auth/login.php'))

s, html, url = cashier.get('/auth/logout.php')
check('logout returns to login page', url.endswith('/auth/login.php'))
s, html, url = cashier.get('/sales/pos.php')
check('POS is locked after logout', url.endswith('/auth/login.php'))

print('\n%d passed, %d failed' % (passed, failed))
sys.exit(1 if failed else 0)
