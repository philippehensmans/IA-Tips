<?php
/**
 * IA-Tips - Configuration
 * Application de collecte d'articles et prompts sur l'IA
 */

// Charger la configuration locale si elle existe (non versionnée)
$configLocalPath = __DIR__ . '/config.local.php';
if (file_exists($configLocalPath)) {
    require_once $configLocalPath;
} else {
    // Avertissement si le fichier n'existe pas
    error_log("ATTENTION: config.local.php manquant. Copiez config.local.php.example vers config.local.php");
}

// Mode debug (à désactiver en production)
if (!defined('DEBUG_MODE')) {
    define('DEBUG_MODE', false);
}

// Configuration de la base de données SQLite
if (!defined('DB_PATH')) {
    define('DB_PATH', __DIR__ . '/data/wikitips.db');
}

// Configuration de l'API Claude
if (!defined('CLAUDE_API_KEY')) {
    define('CLAUDE_API_KEY', getenv('CLAUDE_API_KEY') ?: 'YOUR_API_KEY_HERE');
}
if (!defined('CLAUDE_API_URL')) {
    define('CLAUDE_API_URL', 'https://api.anthropic.com/v1/messages');
}
if (!defined('CLAUDE_MODEL')) {
    define('CLAUDE_MODEL', 'claude-sonnet-4-20250514');
}

// Configuration du site
if (!defined('SITE_NAME')) {
    define('SITE_NAME', 'IA-Tips');
}
if (!defined('SITE_DESCRIPTION')) {
    define('SITE_DESCRIPTION', 'Collection d\'articles et de prompts sur l\'Intelligence Artificielle');
}
if (!defined('SITE_URL')) {
    define('SITE_URL', 'http://localhost:8080');
}

// Configuration de sécurité
if (!defined('API_SECRET_KEY')) {
    // Vide = API d'analyse désactivée (aucune valeur par défaut connue)
    define('API_SECRET_KEY', getenv('API_SECRET_KEY') ?: '');
}

// Configuration Bluesky (AT Protocol)
// Créez un "App Password" sur https://bsky.app/settings/app-passwords
if (!defined('BLUESKY_IDENTIFIER')) {
    define('BLUESKY_IDENTIFIER', ''); // Votre handle (ex: user.bsky.social) ou email
}
if (!defined('BLUESKY_APP_PASSWORD')) {
    define('BLUESKY_APP_PASSWORD', ''); // App Password (pas votre mot de passe principal)
}
if (!defined('BLUESKY_AUTO_SHARE')) {
    define('BLUESKY_AUTO_SHARE', false); // Partage automatique à la création d'article
}

// Chemin de base (auto-détecté ou défini manuellement)
// Ex: si installé dans /wikitips/, définir BASE_PATH = '/wikitips'
if (!defined('BASE_PATH')) {
    // Auto-détection du chemin de base
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
    $basePath = rtrim(dirname($scriptName), '/');
    // Éviter les doubles slashes pour la racine
    define('BASE_PATH', $basePath === '/' ? '' : $basePath);
}

/**
 * Génère une URL avec le chemin de base
 */
function url(string $path = ''): string {
    $path = ltrim($path, '/');
    return BASE_PATH . '/' . $path;
}

// Fuseau horaire
date_default_timezone_set('Europe/Brussels');

// En-têtes de sécurité (envoyés avant toute sortie)
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// Session : cookie HttpOnly, SameSite, Secure en HTTPS, démarrée avant toute sortie
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Gestion des erreurs
if (DEBUG_MODE) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// Autoloader simple
spl_autoload_register(function ($class) {
    $file = __DIR__ . '/includes/' . $class . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// Charger les fonctions utilitaires
require_once __DIR__ . '/includes/Helpers.php';
