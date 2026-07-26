<?php
// ============================================================
// NTIZA Language System
// ============================================================

$_NTIZA_TRANSLATIONS = [];

function lang_init() {
    global $_NTIZA_TRANSLATIONS;
    $lang = $_SESSION['lang'] ?? 'en';
    if (!in_array($lang, ['en', 'rw'])) {
        $lang = 'en';
    }
    $lang_file = dirname(__DIR__) . '/languages/' . $lang . '.php';
    if (file_exists($lang_file)) {
        $_NTIZA_TRANSLATIONS = require $lang_file;
    } else {
        $en_file = dirname(__DIR__) . '/languages/en.php';
        if (file_exists($en_file)) {
            $_NTIZA_TRANSLATIONS = require $en_file;
        }
    }
}

function __($key) {
    global $_NTIZA_TRANSLATIONS;
    if (isset($_NTIZA_TRANSLATIONS[$key])) {
        return $_NTIZA_TRANSLATIONS[$key];
    }
    static $_EN_TRANSLATIONS = null;
    if ($_EN_TRANSLATIONS === null) {
        $en_file = dirname(__DIR__) . '/languages/en.php';
        $_EN_TRANSLATIONS = file_exists($en_file) ? require $en_file : [];
    }
    if (isset($_EN_TRANSLATIONS[$key])) {
        return $_EN_TRANSLATIONS[$key];
    }
    return $key;
}

function current_lang() {
    return $_SESSION['lang'] ?? 'en';
}

function is_rw() {
    return current_lang() === 'rw';
}

function lang_name() {
    return current_lang() === 'rw' ? 'Ikinyarwanda' : 'English';
}

function lang_flag() {
    if (current_lang() === 'rw') {
        return '<img src="https://flagcdn.com/w20/rw.png"
            srcset="https://flagcdn.com/w40/rw.png 2x"
            width="20" height="14"
            style="border-radius:2px;object-fit:cover;vertical-align:middle;"
            alt="RW">';
    }
    return '<img src="https://flagcdn.com/w20/us.png"
        srcset="https://flagcdn.com/w40/us.png 2x"
        width="20" height="14"
        style="border-radius:2px;object-fit:cover;vertical-align:middle;"
        alt="EN">';
}