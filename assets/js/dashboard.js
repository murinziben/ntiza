document.addEventListener('DOMContentLoaded', function () {

    // ── Sidebar toggle (mobile) ────────────────────────────
    var sidebar = document.getElementById('sidebar');
    var overlay = document.getElementById('sidebarOverlay');
    var toggle  = document.getElementById('topbarToggle');

    if (toggle && sidebar && overlay) {
        toggle.addEventListener('click', function () {
            sidebar.classList.toggle('open');
            overlay.classList.toggle('active');
        });
        overlay.addEventListener('click', function () {
            sidebar.classList.remove('open');
            overlay.classList.remove('active');
        });
    }

    // ── Intelligent card hover effects ───────────────────────
    // Matches every white card and applies lift + shadow + tinted bg
    var cards = document.querySelectorAll(
        '.stat-card, .dash-card, .welcome-banner, .kpi-card'
    );

    cards.forEach(function (card) {

        if (card.classList.contains('no-hover')) return;
        if (card.closest('table') || card.tagName === 'TR') return;

        // Skip dark backgrounds
        var style      = window.getComputedStyle(card);
        var bg         = style.backgroundColor;
        if (bg) {
            var rgb = bg.match(/\d+/g);
            if (rgb) {
                var brightness =
                    (parseInt(rgb[0]) * 299 +
                     parseInt(rgb[1]) * 587 +
                     parseInt(rgb[2]) * 114) / 1000;
                if (brightness < 128) return;
            }
        }

        var classes = card.className || '';

        // Determine hover background based on card accent color
        var hoverBg = '#f0fdf4'; // default green tint

        if (classes.includes('kpi-card')) {
            if      (classes.includes('green'))  hoverBg = '#f0fdf4';
            else if (classes.includes('blue'))   hoverBg = '#eff6ff';
            else if (classes.includes('orange')) hoverBg = '#fff7ed';
            else if (classes.includes('purple')) hoverBg = '#faf5ff';
            else if (classes.includes('red'))    hoverBg = '#fff1f2';
            else if (classes.includes('yellow')) hoverBg = '#fffbeb';
        } else if (classes.includes('stat-icon-blue')) {
            hoverBg = '#eff6ff';
        } else if (classes.includes('stat-icon-orange')) {
            hoverBg = '#fff7ed';
        } else if (classes.includes('stat-icon-purple')) {
            hoverBg = '#faf5ff';
        } else if (classes.includes('stat-icon-red')) {
            hoverBg = '#fff1f2';
        }

        card.style.transition =
            'transform 0.25s ease, box-shadow 0.25s ease, background-color 0.2s ease';

        var originalShadow = card.style.boxShadow || '';

        card.addEventListener('mouseenter', function () {
            this.style.transform       = 'translateY(-5px) scale(1.02)';
            this.style.boxShadow       = '0 16px 32px rgba(22,163,74,0.13)';
            this.style.backgroundColor = hoverBg;
            this.style.zIndex          = '10';
            this.style.position        = 'relative';
        });

        card.addEventListener('mouseleave', function () {
            this.style.transform       = 'none';
            this.style.boxShadow       = originalShadow;
            this.style.backgroundColor = '';
            this.style.zIndex          = '';
        });
    });

    // ── Quick action card special effect ─────────────────────
    var actionCards = document.querySelectorAll('.quick-action-card');

    actionCards.forEach(function (card) {
        var icon = card.querySelector('.quick-action-icon');

        card.style.transition = 'transform 0.25s ease, box-shadow 0.25s ease, border-color 0.2s ease';

        card.addEventListener('mouseenter', function () {
            this.style.transform   = 'translateY(-8px) scale(1.04)';
            this.style.boxShadow   = '0 20px 40px rgba(22,163,74,0.20)';
            this.style.borderColor = '#16a34a';
            if (icon) {
                icon.style.transform  = 'scale(1.15) rotate(-5deg)';
                icon.style.transition = 'transform 0.25s ease';
            }
        });

        card.addEventListener('mouseleave', function () {
            this.style.transform   = 'none';
            this.style.boxShadow   = '';
            this.style.borderColor = '';
            if (icon) {
                icon.style.transform = 'none';
            }
        });
    });

    // ── Table row hover ───────────────────────────────────────
    var tableRows = document.querySelectorAll('.dash-table tbody tr');
    tableRows.forEach(function (row) {
        row.style.transition = 'background 0.15s ease';
    });

    // ── Button press effect ───────────────────────────────────
    var buttons = document.querySelectorAll('.btn');
    buttons.forEach(function (btn) {
        btn.addEventListener('mousedown', function () {
            this.style.transform = 'scale(0.97)';
        });
        btn.addEventListener('mouseup', function () {
            this.style.transform = '';
        });
        btn.addEventListener('mouseleave', function () {
            this.style.transform = '';
        });
    });

    // ── Auto-dismiss alerts ───────────────────────────────────
    var alerts = document.querySelectorAll('.alert');
    alerts.forEach(function (alert) {
        setTimeout(function () {
            alert.style.opacity    = '0';
            alert.style.transition = 'opacity 0.5s ease';
            setTimeout(function () {
                if (alert.parentNode) alert.remove();
            }, 500);
        }, 5000);
    });

});