<?php
// Centralized Language Loader and Session Manager

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Handle language switcher request
if (isset($_GET['lang'])) {
    $requested_lang = strtolower(trim($_GET['lang']));
    if (in_array($requested_lang, ['en', 'am'])) {
        $_SESSION['lang'] = $requested_lang;
    }
}

// Determine active language (Default to 'en')
$current_lang = $_SESSION['lang'] ?? 'en';
if (!in_array($current_lang, ['en', 'am'])) {
    $current_lang = 'en';
    $_SESSION['lang'] = 'en';
}

// Load language dictionary
$lang_file = __DIR__ . '/../languages/' . $current_lang . '.php';
if (file_exists($lang_file)) {
    require $lang_file;
} else {
    require __DIR__ . '/../languages/en.php';
}

// Translation helper function with format substitution support
if (!function_exists('__')) {
    function __($key, ...$args) {
        global $lang;
        $text = $lang[$key] ?? $key;
        if (!empty($args)) {
            return sprintf($text, ...$args);
        }
        return $text;
    }
}

// Helper to generate a language switch link preserving current URL and parameters
if (!function_exists('get_lang_url')) {
    function get_lang_url($target_lang) {
        $params = $_GET;
        $params['lang'] = $target_lang;
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        return htmlspecialchars($uri . '?' . http_build_query($params));
    }
}
