<?php
$current_uri = strtok($_SERVER['REQUEST_URI'], '?');
$current_uri = rtrim($current_uri, '/');

function nav_active(string $path, string $uri): string {
    if ($path === '/' && ($uri === '' || $uri === '/ntiza-platform'
        || preg_match('#^/?$#', $uri))) {
        return 'nav-active';
    }
    if ($path !== '/' && str_contains($uri, $path)) {
        return 'nav-active';
    }
    return '';
}

// Flag image helper — inline so it works without lang_flag() call too
function flag_img(string $code): string {
    $map = [
        'en' => ['gb', 'EN'],
        'rw' => ['rw', 'RW'],
    ];
    $f = $map[$code] ?? ['us', 'EN'];
    return '<img src="https://flagcdn.com/w20/' . $f[0] . '.png"
        srcset="https://flagcdn.com/w40/' . $f[0] . '.png 2x"
        width="20" height="14"
        style="border-radius:2px;object-fit:cover;vertical-align:middle;flex-shrink:0;"
        alt="' . $f[1] . '">';
}
?>
<nav class="navbar">
    <div class="container navbar-inner">

        <a href="<?php echo SITE_URL; ?>" class="navbar-brand">
            <div class="brand-logo">N</div>
            <div class="brand-text">
                <span class="brand-name">NTIZA</span>
                <span class="brand-tagline">Digital Agriculture Platform</span>
            </div>
        </a>

        <ul class="navbar-links" id="navbarLinks">
            <li><a href="<?php echo SITE_URL; ?>/"
                class="<?php echo nav_active('/', $current_uri); ?>">
                <?php echo __('nav.home'); ?></a></li>
            <li><a href="<?php echo SITE_URL; ?>/pages/equipment.php"
                class="<?php echo nav_active('equipment', $current_uri); ?>">
                <?php echo __('nav.equipment'); ?></a></li>
            <li><a href="<?php echo SITE_URL; ?>/pages/experts.php"
                class="<?php echo nav_active('experts', $current_uri); ?>">
                <?php echo __('nav.experts'); ?></a></li>
            <li><a href="<?php echo SITE_URL; ?>/pages/training.php"
                class="<?php echo nav_active('training', $current_uri); ?>">
                <?php echo __('nav.training'); ?></a></li>
            <li><a href="<?php echo SITE_URL; ?>/pages/agents.php"
                class="<?php echo nav_active('agents', $current_uri); ?>">
                <?php echo __('nav.agents'); ?></a></li>
            <li><a href="<?php echo SITE_URL; ?>/pages/about.php"
                class="<?php echo nav_active('about', $current_uri); ?>">
                <?php echo __('nav.about'); ?></a></li>
            <li><a href="<?php echo SITE_URL; ?>/pages/contact.php"
                class="<?php echo nav_active('contact', $current_uri); ?>">
                <?php echo __('nav.contact'); ?></a></li>
        </ul>

        <div class="navbar-actions">

            <!-- Language Switcher -->
            <div class="lang-switcher" id="langSwitcher">
                <button class="lang-btn" onclick="toggleLangDropdown(event)">
                    <?php echo flag_img(current_lang()); ?>
                    <span><?php echo lang_name(); ?></span>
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
                            <?php echo flag_img('en'); ?>
                            <?php echo __('lang.english'); ?>
                        </button>
                        <button type="submit" name="lang" value="rw"
                            class="lang-option
                            <?php echo current_lang() === 'rw' ? 'active' : ''; ?>">
                            <?php echo flag_img('rw'); ?>
                            <?php echo __('lang.kinyarwanda'); ?>
                        </button>
                    </form>
                </div>
            </div>

            <a href="<?php echo SITE_URL; ?>/auth/login.php"
                class="btn btn-ghost">
                <?php echo __('nav.login'); ?>
            </a>
            <a href="<?php echo SITE_URL; ?>/auth/register.php"
                class="btn btn-outline">
                <?php echo __('nav.signup'); ?>
            </a>
            <a href="<?php echo SITE_URL; ?>/auth/register.php"
                class="btn btn-primary">
                <?php echo __('nav.get_started'); ?>
            </a>
        </div>

        <button class="navbar-toggle" id="navbarToggle"
            aria-label="Toggle navigation">
            <i class="fas fa-bars" id="navbarIcon"></i>
        </button>
    </div>

    <!-- Mobile menu -->
    <div class="navbar-mobile" id="navbarMobile">
        <ul>
            <li><a href="<?php echo SITE_URL; ?>/"
                class="<?php echo nav_active('/', $current_uri); ?>">
                <?php echo __('nav.home'); ?></a></li>
            <li><a href="<?php echo SITE_URL; ?>/pages/equipment.php"
                class="<?php echo nav_active('equipment', $current_uri); ?>">
                <?php echo __('nav.equipment'); ?></a></li>
            <li><a href="<?php echo SITE_URL; ?>/pages/experts.php"
                class="<?php echo nav_active('experts', $current_uri); ?>">
                <?php echo __('nav.experts'); ?></a></li>
            <li><a href="<?php echo SITE_URL; ?>/pages/training.php"
                class="<?php echo nav_active('training', $current_uri); ?>">
                <?php echo __('nav.training'); ?></a></li>
            <li><a href="<?php echo SITE_URL; ?>/pages/agents.php"
                class="<?php echo nav_active('agents', $current_uri); ?>">
                <?php echo __('nav.agents'); ?></a></li>
            <li><a href="<?php echo SITE_URL; ?>/pages/about.php"
                class="<?php echo nav_active('about', $current_uri); ?>">
                <?php echo __('nav.about'); ?></a></li>
            <li><a href="<?php echo SITE_URL; ?>/pages/contact.php"
                class="<?php echo nav_active('contact', $current_uri); ?>">
                <?php echo __('nav.contact'); ?></a></li>
        </ul>

        <!-- Mobile language switcher -->
        <div style="padding:12px 16px;border-bottom:1px solid #e5e7eb;">
            <p style="font-size:11px;font-weight:600;color:#9ca3af;
                text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px;">
                <?php echo __('lang.select'); ?>
            </p>
            <form method="POST"
                action="<?php echo SITE_URL; ?>/functions/set_language.php"
                style="display:flex;gap:8px;">
                <input type="hidden" name="redirect"
                    value="<?php echo htmlspecialchars(
                        $_SERVER['REQUEST_URI'], ENT_QUOTES, 'UTF-8'); ?>">
                <button type="submit" name="lang" value="en"
                    style="flex:1;padding:9px 8px;border-radius:8px;
                    border:1px solid <?php echo current_lang() === 'en'
                        ? '#16a34a' : '#e5e7eb'; ?>;
                    background:<?php echo current_lang() === 'en'
                        ? '#f0fdf4' : '#fff'; ?>;
                    color:<?php echo current_lang() === 'en'
                        ? '#16a34a' : '#374151'; ?>;
                    font-size:13px;font-weight:600;cursor:pointer;
                    font-family:inherit;display:flex;align-items:center;
                    justify-content:center;gap:6px;">
                    <?php echo flag_img('en'); ?>
                    <?php echo __('lang.english'); ?>
                    <?php if (current_lang() === 'en'): ?>
                        <i class="fas fa-check"
                            style="font-size:10px;margin-left:2px;"></i>
                    <?php endif; ?>
                </button>
                <button type="submit" name="lang" value="rw"
                    style="flex:1;padding:9px 8px;border-radius:8px;
                    border:1px solid <?php echo current_lang() === 'rw'
                        ? '#16a34a' : '#e5e7eb'; ?>;
                    background:<?php echo current_lang() === 'rw'
                        ? '#f0fdf4' : '#fff'; ?>;
                    color:<?php echo current_lang() === 'rw'
                        ? '#16a34a' : '#374151'; ?>;
                    font-size:13px;font-weight:600;cursor:pointer;
                    font-family:inherit;display:flex;align-items:center;
                    justify-content:center;gap:6px;">
                    <?php echo flag_img('rw'); ?>
                    <?php echo __('lang.kinyarwanda'); ?>
                    <?php if (current_lang() === 'rw'): ?>
                        <i class="fas fa-check"
                            style="font-size:10px;margin-left:2px;"></i>
                    <?php endif; ?>
                </button>
            </form>
        </div>

        <div class="navbar-mobile-actions">
            <a href="<?php echo SITE_URL; ?>/auth/login.php"
                class="btn btn-outline btn-block">
                <?php echo __('nav.login'); ?>
            </a>
            <a href="<?php echo SITE_URL; ?>/auth/register.php"
                class="btn btn-primary btn-block">
                <?php echo __('nav.get_started'); ?>
            </a>
        </div>
    </div>
    <style>
#langDropdown {
    display: none !important;
}
.lang-switcher.open #langDropdown {
    display: block !important;
    animation: langDropIn 0.15s ease;
}
@keyframes langDropIn {
    from { opacity: 0; transform: translateY(-6px); }
    to   { opacity: 1; transform: translateY(0); }
}
</style>
</nav>

<script>
function toggleLangDropdown(e) {
    e.stopPropagation();
    var switcher = document.getElementById('langSwitcher');
    if (switcher) switcher.classList.toggle('open');
}

document.addEventListener('click', function(e) {
    var switcher = document.getElementById('langSwitcher');
    if (switcher && !switcher.contains(e.target)) {
        switcher.classList.remove('open');
    }
});
</script>