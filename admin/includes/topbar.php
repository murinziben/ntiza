<?php
$unread_count = get_unread_notification_count($_SESSION['user_id']);
$user_initial = strtoupper(substr($_SESSION['user_name'], 0, 1));
?>
<header class="topbar">
    <div class="topbar-left">
        <button class="topbar-toggle" id="topbarToggle">
            <i class="fas fa-bars"></i>
        </button>
        <span class="topbar-title">
            <?php echo isset($page_title) ? htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8') : 'Admin Dashboard'; ?>
        </span>
        <div class="topbar-search">
            <i class="fas fa-search search-icon"></i>
            <input type="text" id="globalSearch" placeholder="Search users, bookings, equipment..."
                autocomplete="off">
            <div class="search-results-dropdown" id="searchDropdown"></div>
        </div>
    </div>
    <div class="topbar-right">
        <!-- Language Switcher -->
        <div class="lang-switcher" id="langSwitcher"
            style="margin-right:8px;">
            <button class="lang-btn" onclick="toggleLangDropdown()">
                <?php echo lang_flag(); ?>
                <span class="lang-label"><?php echo lang_name(); ?></span>
                <i class="fas fa-chevron-down lang-chevron"></i>
            </button>
            <div class="lang-dropdown" id="langDropdown">
                <form method="POST"
                    action="<?php echo SITE_URL; ?>/functions/set_language.php">
                    <input type="hidden" name="redirect"
                        value="<?php echo htmlspecialchars(
                            $_SERVER['REQUEST_URI'], ENT_QUOTES, 'UTF-8'); ?>">
                    <button type="submit" name="lang" value="en"
                        class="lang-option
                        <?php echo current_lang() === 'en' ? 'active' : ''; ?>">
                        🇺🇸 English
                    </button>
                    <button type="submit" name="lang" value="rw"
                        class="lang-option
                        <?php echo current_lang() === 'rw' ? 'active' : ''; ?>">
                        🇷🇼 Kinyarwanda
                    </button>
                </form>
            </div>
        </div>
        <a href="<?php echo SITE_URL; ?>/admin/dashboard.php" class="topbar-notif" title="Notifications">
            <i class="fas fa-bell"></i>
            <?php if ($unread_count > 0): ?>
                <span class="notif-dot"></span>
            <?php endif; ?>
        </a>
        <span class="topbar-avatar"><?php echo $user_initial; ?></span>
        <span class="topbar-user-name">
            <?php echo htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8'); ?>
        </span>
    </div>
</header>
<script>
(function(){
    const input    = document.getElementById('globalSearch');
    const dropdown = document.getElementById('searchDropdown');
    if (!input) return;
    let timer;
    input.addEventListener('input', function(){
        clearTimeout(timer);
        const q = this.value.trim();
        if (q.length < 2) { dropdown.classList.remove('open'); return; }
        timer = setTimeout(() => {
            fetch('<?php echo SITE_URL; ?>/admin/search_api.php?q=' + encodeURIComponent(q))
                .then(r => r.json())
                .then(data => {
                    if (!data.length) {
                        dropdown.innerHTML = '<div class="search-no-results">No results found</div>';
                    } else {
                        dropdown.innerHTML = data.map(item =>
                            `<a class="search-result-item" href="${item.url}">
                                <i class="fas ${item.icon}"></i>
                                <span class="result-label">${item.label}</span>
                                <span class="result-sub">${item.type}</span>
                            </a>`
                        ).join('');
                    }
                    dropdown.classList.add('open');
                }).catch(() => dropdown.classList.remove('open'));
        }, 300);
    });
    document.addEventListener('click', function(e){
        if (!input.contains(e.target) && !dropdown.contains(e.target))
            dropdown.classList.remove('open');
    });
})();
</script>