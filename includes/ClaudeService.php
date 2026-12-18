<?php
/**
 * Service d'intégration avec l'API Claude
 * Analyse d'articles IA et formatage de prompts
 */
class ClaudeService {

    private $apiKey;
    private $apiUrl;
    private $model;

    // Catégories disponibles pour les articles
    private $articleCategories = [
        'llm-modeles-langage',
        'agents-ia',
        'vision-multimodal',
        'rag-embeddings',
        'fine-tuning-entrainement',
        'ethique-securite-ia',
        'outils-frameworks',
        'actualites-ia'
    ];

    // Catégories disponibles pour les prompts
    private $promptCategories = [
        'prompt-developpement',
        'prompt-redaction',
        'prompt-analyse',
        'prompt-creativite',
        'prompt-productivite',
        'prompt-education',
        'prompt-business',
        'prompt-systeme'
    ];

    public function __construct() {
        $this->apiKey = CLAUDE_API_KEY;
        $this->apiUrl = CLAUDE_API_URL;
        $this->model = CLAUDE_MODEL;
    }

    /**
     * Analyser un contenu selon son type (article ou prompt)
     */
    public function analyzeContent(string $content, string $sourceUrl = '', string $type = 'article'): array {
        if ($type === 'prompt') {
            $prompt = $this->buildPromptAnalysisPrompt($content, $sourceUrl);
        } else {
            $prompt = $this->buildArticleAnalysisPrompt($content, $sourceUrl);
        }

        $response = $this->callApi($prompt);

        if (isset($response['error'])) {
            return ['error' => $response['error']];
        }

        if ($type === 'prompt') {
            return $this->parsePromptResponse($response);
        } else {
            return $this->parseArticleResponse($response);
        }
    }

    /**
     * Générer une réponse synthétique à une question à partir des résultats de recherche
     */
    public function synthesizeAnswer(string $query, array $results): array {
        // Construire le contexte à partir des résultats
        $context = '';
        foreach ($results as $i => $result) {
            $num = $i + 1;
            $title = $result['title'] ?? '';
            $summary = strip_tags($result['summary'] ?? '');
            $points = strip_tags($result['main_points'] ?? '');
            $type = $result['type'] === 'prompt' ? 'Prompt' : 'Article';
            $promptContent = '';
            if (!empty($result['formatted_prompt'])) {
                $promptContent = "\nPrompt formate: " . strip_tags($result['formatted_prompt']);
            }
            $context .= "--- Resultat $num ($type) ---\nTitre: $title\nResume: $summary\nPoints cles: $points$promptContent\n\n";
        }

        $nbResults = count($results);

        $prompt = <<<SYNTH_TEXT
Tu es un assistant expert en Intelligence Artificielle et en prompt engineering. Un utilisateur cherche des informations dans notre base de prompts et articles. Tu dois synthetiser une reponse utile et structuree a partir des contenus fournis.

QUESTION DE L'UTILISATEUR:
$query

CONTENUS TROUVES DANS LA BASE ($nbResults resultats):
$context

---

Reponds UNIQUEMENT avec un objet JSON valide (sans markdown, sans ```json) contenant cette structure:

{
    "answer": "Reponse synthetique, claire et utile (3-5 phrases). Synthetise les informations des resultats trouves pour repondre au mieux a la question. Si c'est un prompt, explique brievement ce qu'il fait et comment l'utiliser.",
    "key_points": ["Point cle 1", "Point cle 2", "Point cle 3"],
    "recommended_ids": [1, 2],
    "confidence": "haute/moyenne/basse"
}

REGLES:
- "recommended_ids" contient les numeros (1-based) des resultats les plus pertinents
- Confiance "haute" : les resultats repondent directement a la question (meme partiellement)
- Confiance "moyenne" : les resultats sont lies au sujet mais ne repondent pas exactement
- Confiance "basse" : les resultats n'ont aucun rapport avec la question
- Reponds en francais
- Sois concis, pratique et valorise les contenus trouves
SYNTH_TEXT;

        $response = $this->callApi($prompt);

        if (isset($response['error'])) {
            return ['error' => $response['error']];
        }

        $text = trim($response['text']);
        $text = preg_replace('/^```json\s*/', '', $text);
        $text = preg_replace('/\s*```$/', '', $text);

        $data = $this->decodeJson($text);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return ['error' => 'Erreur de parsing JSON: ' . json_last_error_msg()];
        }

        return $data;
    }

    /**
     * Construire le prompt d'analyse pour un article IA
     */
    private function buildArticleAnalysisPrompt(string $content, string $sourceUrl): string {
        $categories = implode(', ', $this->articleCategories);
        return <<<ANALYSIS_TEXT
Tu es un expert en Intelligence Artificielle. Analyse le contenu suivant (article, tutoriel, ou actualite sur l'IA) et fournis une reponse structuree en JSON.

SOURCE: $sourceUrl

CONTENU A ANALYSER:
$content

---

Reponds UNIQUEMENT avec un objet JSON valide (sans markdown, sans ```json) contenant exactement cette structure:

{
    "title": "Titre propose pour l'article (concis et informatif)",
    "summary": "Resume detaille et approfondi du contenu en environ 500 mots (4-6 paragraphes). Chaque paragraphe doit etre separe par \\n\\n (double saut de ligne). Expliquer en profondeur le sujet, les concepts cles, le contexte, les implications pratiques et les perspectives futures. Le resume doit etre suffisamment complet pour permettre de comprendre tous les aspects importants de l'article sans avoir besoin de lire l'original.",
    "main_points": [
        "Point cle 1 - aspect important du contenu",
        "Point cle 2 - concept ou technique explique",
        "Point cle 3 - implication pratique",
        "Point cle 4 - autre element notable",
        "Point cle 5 - conclusion ou perspective"
    ],
    "analysis": {
        "topic_type": "Type de contenu (tutoriel, actualite, recherche, opinion, comparatif...)",
        "difficulty_level": "Niveau de difficulte (debutant, intermediaire, avance)",
        "technologies_mentioned": ["Liste des technologies/outils mentionnes"],
        "key_takeaways": ["Ce qu'il faut retenir 1", "Ce qu'il faut retenir 2", "Ce qu'il faut retenir 3"],
        "practical_applications": ["Application pratique 1", "Application pratique 2"]
    },
    "suggested_categories": ["llm-modeles-langage", "outils-frameworks"]
}

Les categories disponibles sont: $categories

Assure-toi que le JSON est valide et complet.
ANALYSIS_TEXT;
    }

    /**
     * Construire le prompt d'analyse pour un prompt IA
     */
    private function buildPromptAnalysisPrompt(string $content, string $sourceUrl): string {
        $categories = implode(', ', $this->promptCategories);
        return <<<ANALYSIS_TEXT
Tu es un expert en prompt engineering. Analyse le prompt suivant et reformate-le pour qu'il soit directement utilisable.

SOURCE: $sourceUrl

CONTENU A ANALYSER:
$content

---

Reponds UNIQUEMENT avec un objet JSON valide (sans markdown, sans ```json) contenant exactement cette structure:

{
    "title": "Nom descriptif du prompt (ex: 'Generateur de code Python avec explications')",
    "summary": "Description courte du prompt: ce qu'il fait, quand l'utiliser, et les resultats attendus (2-3 phrases).",
    "main_points": [
        "Cas d'usage 1",
        "Cas d'usage 2",
        "Cas d'usage 3"
    ],
    "formatted_prompt": "Le prompt reformate, nettoye et optimise. Il doit etre directement copiable et utilisable. Utilise des placeholders clairs entre crochets [comme ceci] pour les variables. Garde la structure originale si elle est bonne, sinon ameliore-la.",
    "analysis": {
        "prompt_type": "Type de prompt (system prompt, user prompt, few-shot, chain of thought...)",
        "complexity": "Complexite (simple, modere, complexe)",
        "variables": ["Liste des variables/placeholders du prompt"],
        "best_practices": ["Bonne pratique utilisee 1", "Bonne pratique utilisee 2"],
        "suggestions": ["Suggestion d'amelioration 1", "Suggestion d'amelioration 2"]
    },
    "suggested_categories": ["prompt-developpement"]
}

Les categories disponibles sont: $categories

IMPORTANT: Le champ "formatted_prompt" doit contenir le prompt pret a l'emploi, bien structure avec des sauts de ligne appropries (\\n pour les retours a la ligne).

Assure-toi que le JSON est valide et complet.
ANALYSIS_TEXT;
    }

    /**
     * Décoder le JSON renvoyé par Claude.
     * Claude insère parfois des sauts de ligne ou tabulations bruts dans les chaînes,
     * ce que json_decode refuse ("Control character error"). Dans ce cas, on échappe
     * ces caractères à l'intérieur des chaînes et on réessaie.
     */
    private function decodeJson(string $text) {
        $data = json_decode($text, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $data;
        }

        $fixed = '';
        $inString = false;
        $escaped = false;
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $c = $text[$i];
            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                    $fixed .= $c;
                } elseif ($c === '\\') {
                    $escaped = true;
                    $fixed .= $c;
                } elseif ($c === '"') {
                    $inString = false;
                    $fixed .= $c;
                } elseif ($c === "\n") {
                    $fixed .= '\\n';
                } elseif ($c === "\r") {
                    $fixed .= '\\r';
                } elseif ($c === "\t") {
                    $fixed .= '\\t';
                } elseif (ord($c) < 0x20) {
                    $fixed .= sprintf('\\u%04x', ord($c));
                } else {
                    $fixed .= $c;
                }
            } else {
                if ($c === '"') {
                    $inString = true;
                }
                $fixed .= $c;
            }
        }

        // Si la réparation échoue, json_last_error() reste disponible pour le message d'erreur
        return json_decode($fixed, true);
    }

    /**
     * Appeler l'API Claude
     */
    private function callApi(string $prompt): array {
        $data = [
            'model' => $this->model,
            'max_tokens' => 4096,
            'messages' => [
                [
                    'role' => 'user',
                    'content' => $prompt
                ]
            ]
        ];

        $ch = curl_init($this->apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-api-key: ' . $this->apiKey,
                'anthropic-version: 2023-06-01'
            ],
            CURLOPT_TIMEOUT => 120
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            return ['error' => 'Erreur cURL: ' . $error];
        }

        if ($httpCode !== 200) {
            $errorData = json_decode($response, true);
            return ['error' => 'Erreur API (' . $httpCode . '): ' . ($errorData['error']['message'] ?? $response)];
        }

        $result = json_decode($response, true);

        if (!is_array($result) || empty($result['content']) || !is_array($result['content'])) {
            error_log('IA-Tips API: réponse sans contenu (HTTP ' . $httpCode . '): ' . substr((string) $response, 0, 1000));
            return ['error' => 'Réponse API invalide'];
        }

        // Chercher le bloc de type "text" quel que soit son rang
        // (la réponse peut commencer par un bloc "thinking" ou autre)
        foreach ($result['content'] as $block) {
            if (is_array($block) && ($block['type'] ?? '') === 'text' && isset($block['text'])) {
                return ['text' => $block['text']];
            }
        }

        error_log('IA-Tips API: aucun bloc texte (stop_reason: ' . ($result['stop_reason'] ?? 'inconnu') . '): ' . substr((string) $response, 0, 1000));
        return ['error' => 'Réponse API invalide (aucun bloc texte, stop_reason: ' . ($result['stop_reason'] ?? 'inconnu') . ')'];
    }

    /**
     * Parser la réponse pour un article IA
     */
    private function parseArticleResponse(array $response): array {
        if (!isset($response['text'])) {
            return ['error' => 'Réponse vide'];
        }

        $text = trim($response['text']);

        // Nettoyer le JSON si nécessaire
        $text = preg_replace('/^```json\s*/', '', $text);
        $text = preg_replace('/\s*```$/', '', $text);

        $data = $this->decodeJson($text);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return ['error' => 'Erreur de parsing JSON: ' . json_last_error_msg(), 'raw' => $text];
        }

        // Formater les points principaux en HTML
        $mainPointsHtml = '<ul>';
        foreach ($data['main_points'] ?? [] as $point) {
            $mainPointsHtml .= '<li>' . htmlspecialchars($point) . '</li>';
        }
        $mainPointsHtml .= '</ul>';

        // Formater l'analyse en HTML
        $analysisHtml = $this->formatArticleAnalysis($data['analysis'] ?? []);

        // Formater le résumé en paragraphes HTML
        $summary = $this->formatSummaryParagraphs($data['summary'] ?? '');

        return [
            'type' => 'article',
            'title' => $data['title'] ?? 'Sans titre',
            'summary' => $summary,
            'main_points' => $mainPointsHtml,
            'main_points_raw' => $data['main_points'] ?? [],
            'analysis' => $analysisHtml,
            'analysis_raw' => $data['analysis'] ?? [],
            'suggested_categories' => $data['suggested_categories'] ?? []
        ];
    }

    /**
     * Parser la réponse pour un prompt
     */
    private function parsePromptResponse(array $response): array {
        if (!isset($response['text'])) {
            return ['error' => 'Réponse vide'];
        }

        $text = trim($response['text']);

        // Nettoyer le JSON si nécessaire
        $text = preg_replace('/^```json\s*/', '', $text);
        $text = preg_replace('/\s*```$/', '', $text);

        $data = $this->decodeJson($text);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return ['error' => 'Erreur de parsing JSON: ' . json_last_error_msg(), 'raw' => $text];
        }

        // Formater les cas d'usage en HTML
        $mainPointsHtml = '<ul>';
        foreach ($data['main_points'] ?? [] as $point) {
            $mainPointsHtml .= '<li>' . htmlspecialchars($point) . '</li>';
        }
        $mainPointsHtml .= '</ul>';

        // Formater l'analyse du prompt en HTML
        $analysisHtml = $this->formatPromptAnalysis($data['analysis'] ?? []);

        // Formater la description en paragraphes HTML
        $summary = $this->formatSummaryParagraphs($data['summary'] ?? '');

        return [
            'type' => 'prompt',
            'title' => $data['title'] ?? 'Sans titre',
            'summary' => $summary,
            'main_points' => $mainPointsHtml,
            'main_points_raw' => $data['main_points'] ?? [],
            'formatted_prompt' => $data['formatted_prompt'] ?? '',
            'analysis' => $analysisHtml,
            'analysis_raw' => $data['analysis'] ?? [],
            'suggested_categories' => $data['suggested_categories'] ?? []
        ];
    }

    /**
     * Formater un résumé en paragraphes HTML
     * Convertit les doubles sauts de ligne en balises <p>
     */
    private function formatSummaryParagraphs(string $summary): string {
        if (empty($summary)) return '';

        // Si le résumé contient déjà des balises <p>, le retourner tel quel
        if (stripos($summary, '<p>') !== false) {
            return $summary;
        }

        // Séparer par doubles sauts de ligne
        $paragraphs = preg_split('/\n\s*\n/', trim($summary));

        if (count($paragraphs) <= 1) {
            // Si pas de doubles sauts de ligne, essayer avec des simples sauts de ligne
            // uniquement si le texte est assez long (plus de 200 caractères)
            if (strlen($summary) > 200 && substr_count($summary, "\n") > 0) {
                $paragraphs = explode("\n", trim($summary));
                $paragraphs = array_filter($paragraphs, function($p) {
                    return trim($p) !== '';
                });
            }
        }

        if (count($paragraphs) <= 1) {
            return '<p>' . htmlspecialchars($summary) . '</p>';
        }

        $html = '';
        foreach ($paragraphs as $paragraph) {
            $paragraph = trim($paragraph);
            if (!empty($paragraph)) {
                $html .= '<p>' . htmlspecialchars($paragraph) . '</p>' . "\n";
            }
        }

        return $html;
    }

    /**
     * Formater l'analyse d'un article IA en HTML
     */
    private function formatArticleAnalysis(array $analysis): string {
        $html = '<div class="article-analysis">';

        // Type et niveau
        if (!empty($analysis['topic_type']) || !empty($analysis['difficulty_level'])) {
            $html .= '<div class="analysis-meta">';
            if (!empty($analysis['topic_type'])) {
                $html .= '<span class="badge badge-info">' . htmlspecialchars($analysis['topic_type']) . '</span> ';
            }
            if (!empty($analysis['difficulty_level'])) {
                $html .= '<span class="badge badge-level">' . htmlspecialchars($analysis['difficulty_level']) . '</span>';
            }
            $html .= '</div>';
        }

        // Technologies mentionnées
        if (!empty($analysis['technologies_mentioned'])) {
            $html .= '<div class="analysis-section">';
            $html .= '<h4>Technologies mentionnées</h4>';
            $html .= '<div class="tech-tags">';
            foreach ($analysis['technologies_mentioned'] as $tech) {
                $html .= '<span class="tech-tag">' . htmlspecialchars($tech) . '</span>';
            }
            $html .= '</div></div>';
        }

        // Points clés à retenir
        if (!empty($analysis['key_takeaways'])) {
            $html .= '<div class="analysis-section">';
            $html .= '<h4>À retenir</h4>';
            $html .= '<ul>';
            foreach ($analysis['key_takeaways'] as $takeaway) {
                $html .= '<li>' . htmlspecialchars($takeaway) . '</li>';
            }
            $html .= '</ul></div>';
        }

        // Applications pratiques
        if (!empty($analysis['practical_applications'])) {
            $html .= '<div class="analysis-section">';
            $html .= '<h4>Applications pratiques</h4>';
            $html .= '<ul>';
            foreach ($analysis['practical_applications'] as $app) {
                $html .= '<li>' . htmlspecialchars($app) . '</li>';
            }
            $html .= '</ul></div>';
        }

        $html .= '</div>';

        return $html;
    }

    /**
     * Formater l'analyse d'un prompt en HTML
     */
    private function formatPromptAnalysis(array $analysis): string {
        $html = '<div class="prompt-analysis">';

        // Type et complexité
        if (!empty($analysis['prompt_type']) || !empty($analysis['complexity'])) {
            $html .= '<div class="analysis-meta">';
            if (!empty($analysis['prompt_type'])) {
                $html .= '<span class="badge badge-type">' . htmlspecialchars($analysis['prompt_type']) . '</span> ';
            }
            if (!empty($analysis['complexity'])) {
                $html .= '<span class="badge badge-complexity">' . htmlspecialchars($analysis['complexity']) . '</span>';
            }
            $html .= '</div>';
        }

        // Variables du prompt
        if (!empty($analysis['variables'])) {
            $html .= '<div class="analysis-section">';
            $html .= '<h4>Variables</h4>';
            $html .= '<div class="variable-tags">';
            foreach ($analysis['variables'] as $var) {
                $html .= '<code class="variable-tag">' . htmlspecialchars($var) . '</code>';
            }
            $html .= '</div></div>';
        }

        // Bonnes pratiques
        if (!empty($analysis['best_practices'])) {
            $html .= '<div class="analysis-section">';
            $html .= '<h4>Bonnes pratiques utilisées</h4>';
            $html .= '<ul class="best-practices">';
            foreach ($analysis['best_practices'] as $practice) {
                $html .= '<li>' . htmlspecialchars($practice) . '</li>';
            }
            $html .= '</ul></div>';
        }

        // Suggestions d'amélioration
        if (!empty($analysis['suggestions'])) {
            $html .= '<div class="analysis-section">';
            $html .= '<h4>Suggestions d\'amélioration</h4>';
            $html .= '<ul class="suggestions">';
            foreach ($analysis['suggestions'] as $suggestion) {
                $html .= '<li>' . htmlspecialchars($suggestion) . '</li>';
            }
            $html .= '</ul></div>';
        }

        $html .= '</div>';

        return $html;
    }
}
