// Search while typing.
(function () {
    const form = document.getElementById('find');
    let timer, last = form.q.value.trim(), run = 0;
    async function search() {
        const q = form.q.value.trim();
        if (q === last) return;
        const id = ++run, url = location.pathname + (q ? '?q=' + encodeURIComponent(q) : '');
        try {
            const res = await fetch(url);
            const fresh = new DOMParser().parseFromString(await res.text(), 'text/html').getElementById('results');
            if (id !== run) return;
            if (!fresh) { location.href = url; return; }   // signed out
            document.getElementById('results').innerHTML = fresh.innerHTML;
            history.replaceState(null, '', url);
            last = q;
        } catch (err) { /* The Search button still works. */ }
    }
    form.q.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, 250); });
})();

// Cart quantities save as soon as they change.
(function () {
    const cart = document.getElementById('cart');
    if (!cart) return;
    let timer;
    const save = () => { clearTimeout(timer); if (cart.reportValidity()) cart.submit(); };
    cart.querySelectorAll('.stepper').forEach(s => {
        const input = s.querySelector('input');
        s.querySelectorAll('button').forEach(b => b.addEventListener('click', () => {
            input.value = Math.min(+input.max, Math.max(0, (parseInt(input.value, 10) || 0) + +b.dataset.step));
            clearTimeout(timer);
            timer = setTimeout(save, 500);
        }));
        input.addEventListener('change', save);
    });
    cart.querySelectorAll('.remove').forEach(b => {
        b.hidden = false;
        b.addEventListener('click', () => { b.closest('tr').querySelector('input').value = 0; save(); });
    });
})();

// Live totals while typing. The server recomputes everything when the sale is saved.
(function () {
    const f = document.querySelector('form.checkout'), key = 'pos-checkout', fields = ['discount_type', 'customer_name', 'rx_reference'];
    const store = { get() { try { return JSON.parse(sessionStorage.getItem(key)) || {}; } catch (e) { return {}; } },
                    set(v) { try { v ? sessionStorage.setItem(key, JSON.stringify(v)) : sessionStorage.removeItem(key); } catch (e) {} } };
    if (!f) { store.set(null); return; }
    // Keep the customer details when the page reloads after a cart change.
    if (f.dataset.error !== '1') {
        const saved = store.get();
        fields.forEach(n => { if (f.elements[n] && saved[n]) f.elements[n].value = saved[n]; });
    }
    const t = document.getElementById('totals'), sub = parseFloat(t.dataset.subtotal), rate = parseFloat(t.dataset.rate);
    const cur = t.dataset.currency, change = document.getElementById('change'), quick = document.getElementById('quick');
    const amount = n => cur + n.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    let shown = null;
    function update() {
        const type = f.discount_type.value;
        const disc = type === 'none' ? 0 : Math.round(sub * rate * 100) / 100;
        const total = Math.round((sub - disc) * 100) / 100;
        f.querySelector('.disc-note').hidden = type === 'none';
        f.customer_name.required = type !== 'none';
        document.getElementById('t-discount').textContent = amount(disc);
        document.getElementById('t-total').textContent = amount(total);
        const diff = Math.round((parseFloat(f.cash.value) - total) * 100) / 100;
        change.hidden = f.cash.value === '' || isNaN(diff);
        change.classList.toggle('short', diff < 0);
        change.children[0].textContent = diff < 0 ? 'Still needed' : 'Change';
        change.children[1].textContent = amount(Math.abs(diff));
        if (total !== shown) {
            shown = total;
            quick.replaceChildren(...[...new Set([total, ...[50, 100, 500, 1000, 5000].map(n => Math.ceil(total / n) * n)])].map((n, i) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'btn small';
                b.textContent = i === 0 ? 'Exact amount' : cur + n.toLocaleString('en-US');
                b.addEventListener('click', () => { f.cash.value = n.toFixed(2); update(); });
                return b;
            }));
        }
        store.set(Object.fromEntries(fields.map(n => [n, f.elements[n] ? f.elements[n].value : (store.get()[n] || '')])));
    }
    f.addEventListener('input', update);
    f.addEventListener('change', update);
    f.addEventListener('submit', () => { f.querySelector('.success').disabled = true; });
    window.addEventListener('pageshow', () => { f.querySelector('.success').disabled = false; });
    update();
})();
