document.addEventListener('DOMContentLoaded', function () {

    // Navbar mobile toggle
    var toggle = document.getElementById('navbarToggle');
    var mobile = document.getElementById('navbarMobile');
    var icon   = document.getElementById('navbarIcon');

    if (toggle && mobile) {
        toggle.addEventListener('click', function () {
            mobile.classList.toggle('open');
            if (mobile.classList.contains('open')) {
                icon.classList.replace('fa-bars', 'fa-times');
            } else {
                icon.classList.replace('fa-times', 'fa-bars');
            }
        });
    }

    // Password visibility toggle
    var passwordToggles = document.querySelectorAll('.toggle-password');
    passwordToggles.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var targetId = this.getAttribute('data-target');
            var input    = document.getElementById(targetId);
            if (!input) return;

            if (input.type === 'password') {
                input.type = 'text';
                this.classList.replace('fa-eye', 'fa-eye-slash');
            } else {
                input.type = 'password';
                this.classList.replace('fa-eye-slash', 'fa-eye');
            }
        });
    });

    // Role selector on register page
    var roleOptions      = document.querySelectorAll('.role-option');
    var roleInput        = document.getElementById('roleInput');
    var applicationRoles = ['owner', 'expert', 'agent'];

    var applicationNotices = {
        agent:  'Booking Agents must submit an application for review. You will receive login credentials by email after admin approval.',
        owner:  'Equipment Owners must submit an application for review. You will receive login credentials by email after admin approval.',
        expert: 'Agricultural Experts must submit an application for review. You will receive login credentials by email after admin approval.'
    };

    roleOptions.forEach(function (option) {
        option.addEventListener('click', function () {
            roleOptions.forEach(function (o) { o.classList.remove('selected'); });
            this.classList.add('selected');

            var selectedRole = this.getAttribute('data-role');

            if (roleInput) {
                roleInput.value = selectedRole;
            }

            updateFormForRole(selectedRole);
        });
    });

    function updateFormForRole(role) {
        var directForm = document.getElementById('directRegisterForm');
        var appForm    = document.getElementById('applicationForm');
        var appNotice  = document.getElementById('applicationNotice');

        if (!directForm || !appForm) return;

        if (applicationRoles.indexOf(role) !== -1) {
            directForm.style.display = 'none';
            appForm.style.display    = 'block';
            if (appNotice) {
                appNotice.textContent = applicationNotices[role] || '';
            }
        } else {
            directForm.style.display = 'block';
            appForm.style.display    = 'none';
        }
    }

    // Auto-dismiss alerts after 5 seconds
    var alerts = document.querySelectorAll('.alert');
    alerts.forEach(function (alert) {
        setTimeout(function () {
            alert.style.opacity    = '0';
            alert.style.transition = 'opacity 0.5s ease';
            setTimeout(function () { alert.remove(); }, 500);
        }, 5000);
    });

});

// ── Language switcher dropdown ────────────────────────────
function toggleLangDropdown() {
    var switcher = document.getElementById('langSwitcher');
    if (switcher) {
        switcher.classList.toggle('open');
    }
}

// Close dropdown when clicking outside
document.addEventListener('click', function(e) {
    var switcher = document.getElementById('langSwitcher');
    if (switcher && !switcher.contains(e.target)) {
        switcher.classList.remove('open');
    }
});