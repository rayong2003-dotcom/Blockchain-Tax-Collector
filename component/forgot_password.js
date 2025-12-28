document.addEventListener('DOMContentLoaded', function () {
    initializeForgotPassword();
});

function initializeForgotPassword() {
    wireEventListeners();
    prefillEmailFromURL();
}

// ------------------------
// Event Listeners
// ------------------------
function wireEventListeners() {
    const resetForm = document.getElementById('resetForm');
    if (resetForm) {
        resetForm.addEventListener('submit', handleResetRequest);
    }

    const emailInput = document.getElementById('email');
    if (emailInput) {
        emailInput.addEventListener('input', clearEmailError);
    }
}

// ------------------------
// Pre-fill email (optional)
// ------------------------
function prefillEmailFromURL() {
    const params = new URLSearchParams(window.location.search);
    const email = params.get('email');
    if (email) {
        document.getElementById('email').value = email;
    }
}

// ------------------------
// Handle Reset Request
// ------------------------
function handleResetRequest(event) {
    event.preventDefault();

    clearAllErrors();
    const email = document.getElementById('email').value.trim();

    if (!validateEmailFormat(email)) {
        setFieldError('email', 'Please enter a valid email address');
        return;
    }

    setLoadingState(true);

    // Send to your PHP file
    fetch('forgot_password.php', {
        method: 'POST',
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: new URLSearchParams({ email: email })
    })
        .then(res => res.text())
        .then(() => {
            showSuccess('If your email is registered, a reset link has been sent.');
            resetForm();
        })
        .catch(() => {
            showError('Something went wrong. Please try again.');
        })
        .finally(() => {
            setLoadingState(false);
        });
}

// ------------------------
// Validation
// ------------------------
function validateEmailFormat(email) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
}

// ------------------------
// Error/Success Handling
// ------------------------
function setFieldError(fieldId, message) {
    document.getElementById(fieldId + 'Error').textContent = message;
}

function clearEmailError() {
    document.getElementById('emailError').textContent = '';
}

function clearAllErrors() {
    clearEmailError();
}

function showError(message) {
    const banner = document.getElementById('errorBanner');
    banner.textContent = message;
    banner.style.display = 'block';
    setTimeout(() => (banner.style.display = 'none'), 5000);
}

function showSuccess(message) {
    const banner = document.getElementById('successBanner');
    banner.textContent = message;
    banner.style.display = 'block';
    setTimeout(() => (banner.style.display = 'none'), 8000);
}

// ------------------------
// Loading State Control
// ------------------------
function setLoadingState(loading) {
    const btn = document.getElementById('sendButton');
    if (loading) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
    } else {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-paper-plane"></i> Send Instructions';
    }
}

// ------------------------
// Form Reset
// ------------------------
function resetForm() {
    const form = document.getElementById('resetForm');
    if (form) {
        form.reset();
    }
    clearAllErrors();
}

window.validateEmail = validateEmailFormat;
