const loginPassword = document.getElementById('password');
const passwordToggle = document.getElementById('passwordToggle');

passwordToggle.hidden = false;
passwordToggle.addEventListener('click', () => {
    const revealPassword = loginPassword.type === 'password';
    loginPassword.type = revealPassword ? 'text' : 'password';
    const action = revealPassword ? 'Ocultar' : 'Mostrar';
    passwordToggle.textContent = action;
    passwordToggle.setAttribute('aria-label', action + ' contraseña');
});
