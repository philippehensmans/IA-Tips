<?php
/**
 * Fonctions utilitaires
 */

/**
 * Filtre le HTML pour n'autoriser que les balises de formatage sécurisées.
 *
 * Basé sur DOMDocument : chaque élément non autorisé est remplacé par son contenu,
 * et chaque attribut est supprimé sauf ceux explicitement permis.
 *
 * @param string $html Le HTML à filtrer
 * @return string Le HTML filtré et sécurisé
 */
function filterBasicHtml(?string $html): string {
    if (empty($html)) {
        return '';
    }

    // Sans DOM, on n'affiche que du texte (échec sécurisé)
    if (!class_exists('DOMDocument')) {
        return nl2br(htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8'));
    }

    $allowedTags = ['p', 'strong', 'b', 'em', 'i', 'u', 'br', 'sub', 'sup', 'ul', 'ol', 'li',
        'table', 'thead', 'tbody', 'tr', 'th', 'td', 'pre', 'code', 'a', 'img', 'span', 'figure', 'figcaption'];

    $doc = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"?><div id="ia-root">' . $html . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $root = (new DOMXPath($doc))->query('//div[@id="ia-root"]')->item(0);
    if (!$root) {
        return '';
    }

    ia_sanitize_children($root, $allowedTags);

    $output = '';
    foreach ($root->childNodes as $child) {
        $output .= $doc->saveHTML($child);
    }
    return $output;
}

/**
 * Nettoie récursivement les enfants d'un nœud DOM (usage interne de filterBasicHtml)
 */
function ia_sanitize_children(DOMNode $parent, array $allowedTags): void {
    $dangerous = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template',
        'noscript', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta', 'base'];

    foreach (iterator_to_array($parent->childNodes) as $child) {
        if ($child->nodeType === XML_TEXT_NODE) {
            continue;
        }
        if ($child->nodeType !== XML_ELEMENT_NODE) {
            // Commentaires, instructions de traitement, etc.
            $parent->removeChild($child);
            continue;
        }

        $name = strtolower($child->nodeName);
        if (in_array($name, $dangerous, true)) {
            $parent->removeChild($child);
            continue;
        }

        ia_sanitize_children($child, $allowedTags);

        // Élément non autorisé ou attributs invalides : on garde seulement son contenu
        if (!in_array($name, $allowedTags, true) || !ia_sanitize_attributes($child, $name)) {
            while ($child->firstChild) {
                $parent->insertBefore($child->firstChild, $child);
            }
            $parent->removeChild($child);
        }
    }
}

/**
 * Ne conserve que les attributs autorisés pour un élément.
 * Retourne false si l'élément doit être supprimé (ex. lien ou image non valide).
 */
function ia_sanitize_attributes(DOMElement $el, string $name): bool {
    $href  = trim($el->getAttribute('href'));
    $src   = trim($el->getAttribute('src'));
    $alt   = $el->getAttribute('alt');
    $class = $el->getAttribute('class');

    // Supprimer tous les attributs existants
    $names = [];
    foreach ($el->attributes as $attr) {
        $names[] = $attr->nodeName;
    }
    foreach ($names as $attrName) {
        $el->removeAttribute($attrName);
    }

    switch ($name) {
        case 'a':
            if (!preg_match('~^(https?://|#|mailto:)~i', $href)) {
                return false;
            }
            $el->setAttribute('href', $href);
            $el->setAttribute('target', '_blank');
            $el->setAttribute('rel', 'noopener noreferrer');
            return true;

        case 'img':
            if (!preg_match('~^https?://~i', $src) && !preg_match('~(^|/)uploads/~', $src)) {
                return false;
            }
            $el->setAttribute('src', $src);
            $el->setAttribute('alt', $alt);
            $el->setAttribute('style', 'max-width:100%;height:auto;');
            return true;

        case 'pre':
            if ($class === 'prompt') {
                $el->setAttribute('class', 'prompt');
            }
            return true;

        default:
            return true;
    }
}

/**
 * Valide une URL de redirection interne. Retourne l'accueil si l'URL est externe ou suspecte.
 */
function safe_redirect_url(?string $url): string {
    $url = (string)$url;
    if ($url === '' || $url[0] !== '/') {
        return url();
    }
    // Refuser "//host" et "/\host" (interprétés comme des URLs externes par les navigateurs)
    if (isset($url[1]) && ($url[1] === '/' || $url[1] === '\\')) {
        return url();
    }
    // Refuser les caractères de contrôle (injection d'en-têtes)
    if (preg_match('/[\x00-\x1F\x7F]/', $url)) {
        return url();
    }
    return $url;
}

/**
 * Jeton CSRF lié à la session
 */
function csrf_token(): string {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Champ caché à insérer dans chaque formulaire POST
 */
function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Vérifie un jeton CSRF fourni
 */
function csrf_is_valid(?string $token): bool {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $expected = $_SESSION['csrf_token'] ?? '';
    return $expected !== '' && is_string($token) && $token !== '' && hash_equals($expected, $token);
}

/**
 * Pour une page HTML : refuse toute requête POST sans jeton CSRF valide
 */
function csrf_require_post(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return;
    }
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!csrf_is_valid($token)) {
        http_response_code(403);
        die('Jeton de sécurité invalide. Rechargez la page et réessayez.');
    }
}

/**
 * Échappe le HTML pour l'affichage dans un formulaire
 * mais préserve le contenu pour l'édition
 *
 * @param string $html Le HTML à échapper
 * @return string Le HTML échappé
 */
function escapeForForm(?string $html): string {
    if (empty($html)) {
        return '';
    }
    return htmlspecialchars($html, ENT_QUOTES, 'UTF-8');
}

/**
 * Formate un résumé pour l'affichage avec des paragraphes HTML
 * Si le texte ne contient pas de balises <p>, convertit les doubles sauts de ligne en paragraphes
 *
 * @param string $summary Le résumé à formater
 * @return string Le résumé formaté en HTML avec des paragraphes
 */
function formatSummaryForDisplay(?string $summary): string {
    if (empty($summary)) {
        return '';
    }

    // Si le résumé contient déjà des balises <p>, le retourner tel quel
    if (stripos($summary, '<p>') !== false) {
        return $summary;
    }

    // Séparer par doubles sauts de ligne
    $paragraphs = preg_split('/\n\s*\n/', trim($summary));

    if (count($paragraphs) <= 1) {
        // Essayer avec des simples sauts de ligne si le texte est assez long
        if (strlen($summary) > 200 && substr_count($summary, "\n") > 0) {
            $paragraphs = explode("\n", trim($summary));
            $paragraphs = array_filter($paragraphs, function($p) {
                return trim($p) !== '';
            });
        }
    }

    if (count($paragraphs) <= 1) {
        return '<p>' . $summary . '</p>';
    }

    $html = '';
    foreach ($paragraphs as $paragraph) {
        $paragraph = trim($paragraph);
        if (!empty($paragraph)) {
            $html .= '<p>' . $paragraph . '</p>' . "\n";
        }
    }

    return $html;
}

/**
 * Extrait un aperçu texte d'un contenu HTML pour l'affichage en liste
 * Supprime les balises et décode les entités HTML
 *
 * @param string $html Le HTML à traiter
 * @param int $maxLength Longueur maximale du texte
 * @return string Le texte tronqué et sécurisé
 */
function getTextPreview(?string $html, int $maxLength = 120): string {
    if (empty($html)) {
        return '';
    }

    // Décoder les entités HTML, supprimer les balises, puis tronquer
    $text = html_entity_decode($html, ENT_QUOTES, 'UTF-8');
    $text = strip_tags($text);
    $text = preg_replace('/\s+/', ' ', trim($text)); // Normaliser les espaces

    if (mb_strlen($text) > $maxLength) {
        $text = mb_substr($text, 0, $maxLength) . '...';
    }

    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}
