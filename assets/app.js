// Show / Hide button on every password field.
document.querySelectorAll('input[type=password]').forEach(input => {
    const wrap = document.createElement('span'), button = document.createElement('button');
    wrap.className = 'pw';
    button.type = 'button';
    button.textContent = 'Show';
    button.setAttribute('aria-label', 'Show password');
    input.replaceWith(wrap);
    wrap.append(input, button);
    button.addEventListener('click', () => {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.textContent = show ? 'Hide' : 'Show';
        button.setAttribute('aria-label', (show ? 'Hide' : 'Show') + ' password');
    });
});
