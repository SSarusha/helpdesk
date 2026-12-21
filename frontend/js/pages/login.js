/**
 * Sri Lanka Railways ICT Support & Maintenance System
 * Staff Login Page Controller
 */

'use strict';

document.addEventListener('DOMContentLoaded', () => {
    const loginForm = document.querySelector('#login-form');
    const loginMessage = document.querySelector('#login-message');
    const loginButton = document.querySelector('#login-button');
    const togglePassword = document.querySelector('#toggle-password');
    const passwordField = document.querySelector('#password');

    if (togglePassword && passwordField) {
        togglePassword.addEventListener('click', () => {
            const isHidden = passwordField.type === 'password';
            passwordField.type = isHidden ? 'text' : 'password';
            togglePassword.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
            togglePassword.setAttribute('title', isHidden ? 'Hide password' : 'Show password');
        });
    }

    // Show logged-out notification if URL query parameter is present
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('logged_out') === '1') {
        loginMessage.textContent = 'You have been successfully signed out.';
        loginMessage.classList.add('success-message');
    }

    if (!loginForm) return;

    loginForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        loginMessage.textContent = '';
        loginMessage.classList.remove('success-message');

        const usernameInput = document.querySelector('#username');
        const passwordInput = document.querySelector('#password');
        const username = usernameInput.value.trim();
        const password = passwordInput.value;

        if (!username || !password) {
            loginMessage.textContent = 'Enter your username and password.';
            return;
        }

        loginButton.disabled = true;
        const buttonSpan = loginButton.querySelector('span');
        if (buttonSpan) buttonSpan.textContent = 'Signing in…';

        try {
            const result = await window.api.post('login', { username, password });

            if (result.role === 'SUPER_ADMIN') {
                window.location.assign('admin-dashboard.html?workspace=super-admin');
                return;
            }

            if (result.role === 'ADMIN') {
                window.location.assign('admin-dashboard.html');
                return;
            }

            if (result.role === 'SYSTEM_USER') {
                window.location.assign('officer-dashboard.html');
                return;
            }
            if (result.role === 'SUBJECT') {
                window.location.assign('subject-dashboard.html');
                return;
            }
            if (result.role === 'TECHNICIAN') {
                window.location.assign('technician-dashboard.html');
                return;
            }

            loginMessage.textContent =
                `You are signed in as ${result.role.replaceAll('_', ' ')}. Your role-specific workspace is not available yet.`;
            loginMessage.classList.add('success-message');
        } catch (error) {
            loginMessage.classList.remove('success-message');
            loginMessage.textContent = error instanceof TypeError
                ? 'Could not reach the backend service. Check that PHP and MySQL are running.'
                : (error.message || 'Login failed. Please check your credentials.');
        } finally {
            loginButton.disabled = false;
            if (buttonSpan) buttonSpan.textContent = 'Sign in';
        }
    });
});
