<?php

if (!function_exists('parseKeywords')) {

    /**
     * Parse keywords into a clean, unique phrase array.
     *
     * Supports:
     *  - String input  ("cctv camera")
     *  - Array input   (["cctv camera", "road", "ecg machine"])
     *
     * Example:
     *  Input:  "cctv camera"
     *  Output: ["cctv camera"]
     *
     *  Input:  ["cctv camera", "road", "ecg machine"]
     *  Output: ["cctv camera", "road", "ecg machine"]
     *
     * @param mixed $input
     * @return array
     */
    function parseKeywords($input)
    {
        if (empty($input)) {
            return [];
        }

        $keywords = [];

        // Normalize to array
        $inputs = is_array($input) ? $input : [$input];

        foreach ($inputs as $item) {

            if (!is_string($item)) {
                continue;
            }

            $item = trim($item);

            if ($item === '') {
                continue;
            }

            // Lowercase (UTF-8 safe if mbstring exists)
            if (function_exists('mb_strtolower')) {
                $item = mb_strtolower($item, 'UTF-8');
            } else {
                $item = strtolower($item);
            }

            // Remove special characters (keep letters, numbers, spaces)
            $item = preg_replace('/[^\p{L}\p{N}\s]/u', '', $item);

            // Normalize multiple spaces
            $item = preg_replace('/\s+/', ' ', $item);

            $item = trim($item);

            // Add unique full phrase (NOT splitting into words)
            if ($item !== '' && !in_array($item, $keywords, true)) {
                $keywords[] = $item;
            }
        }

        return $keywords;
    }

    /**
     * Specialized parser for the "words" filter.
     * Splits by common delimiters like comma.
     */
    function parseWordsInput($input)
    {
        if (empty($input)) {
            return [];
        }

        // Split by common delimiters if string
        if (is_string($input)) {
            $delimiters = ["\r\n", "\n", "\r", ",", ";", "|", "/", "\\"];
            $input = str_replace($delimiters, '|||', $input);
            $input = explode('|||', $input);
        }

        return parseKeywords($input);
    }
}


// if (!function_exists('buildKeywordPriority')) {

//     /**
//      * Build prioritized keyword list.
//      *
//      * Supports:
//      *  - String input  ("cctv camera")
//      *  - Array input   (["cctv camera", "road", "ecg machine"])
//      *
//      * Example:
//      *  Input:  "cctv camera"
//      *  Output: ["cctv camera", "cctv", "camera"]
//      *
//      *  Input:  ["cctv camera", "road", "ecg machine"]
//      *  Output: [
//      *      "cctv camera",
//      *      "cctv",
//      *      "camera",
//      *      "road",
//      *      "ecg machine",
//      *      "ecg",
//      *      "machine"
//      *  ]
//      *
//      * @param mixed $input
//      * @return array
//      */
//     function buildKeywordPriority($input)
//     {
//         if (empty($input)) {
//             return [];
//         }

//         $result = [];

//         // Normalize input to array
//         $inputs = is_array($input) ? $input : [$input];

//         foreach ($inputs as $item) {

//             if (!is_string($item)) {
//                 continue;
//             }

//             $item = trim($item);

//             if ($item === '') {
//                 continue;
//             }

//             // Lowercase safely (UTF-8 fallback)
//             if (function_exists('mb_strtolower')) {
//                 $item = mb_strtolower($item, 'UTF-8');
//             } else {
//                 $item = strtolower($item);
//             }

//             // Remove special characters except letters, numbers and space
//             $item = preg_replace('/[^\p{L}\p{N}\s]/u', '', $item);

//             // Normalize multiple spaces
//             $item = preg_replace('/\s+/', ' ', $item);

//             if ($item === '') {
//                 continue;
//             }

//             // 1️⃣ Add full phrase first
//             if (!in_array($item, $result, true)) {
//                 $result[] = $item;
//             }

//             // 2️⃣ Add individual words
//             $words = explode(' ', $item);

//             foreach ($words as $word) {
//                 $word = trim($word);

//                 if ($word !== '' && !in_array($word, $result, true)) {
//                     $result[] = $word;
//                 }
//             }
//         }

//         return $result;
//     }
// }

if (!function_exists('buildKeywordPriority')) {

    /**
     * Build keyword list.
     *
     * Supports:
     *  - String input
     *  - Array input
     *
     * Example:
     * Input:  "cctv camera"
     * Output: ["cctv camera"]
     *
     * Input:  ["cctv camera", "road", "ecg machine"]
     * Output: ["cctv camera", "road", "ecg machine"]
     *
     * @param mixed $input
     * @return array
     */
    function buildKeywordPriority($input)
    {
        if (empty($input)) {
            return [];
        }

        $result = [];

        // Normalize input to array
        $inputs = is_array($input) ? $input : [$input];

        foreach ($inputs as $item) {

            if (!is_string($item)) {
                continue;
            }

            $item = trim($item);

            if ($item === '') {
                continue;
            }

            // Lowercase safely
            if (function_exists('mb_strtolower')) {
                $item = mb_strtolower($item, 'UTF-8');
            } else {
                $item = strtolower($item);
            }

            // Remove special characters except letters, numbers and space
            $item = preg_replace('/[^\p{L}\p{N}\s]/u', '', $item);

            // Normalize spaces
            $item = preg_replace('/\s+/', ' ', $item);

            if ($item !== '' && !in_array($item, $result, true)) {
                $result[] = $item;
            }
        }

        return $result;
    }
}

function highlight_get_stem_pattern($word) {
    $word = strtolower(trim($word));
    if ($word === '') {
        return '';
    }

    // If multi-word phrase, stem each word and join with \s+
    if (strpos($word, ' ') !== false) {
        $words = array_values(array_filter(array_map('trim', explode(' ', $word))));
        $patterns = array_map('highlight_get_stem_pattern', $words);
        return implode('\s+', $patterns);
    }

    // If the word has non-alphanumeric characters, just quote it and return
    if (!preg_match('/^[a-z0-9]+$/i', $word)) {
        return preg_quote($word, '/');
    }
    
    // Short words: match literally
    if (strlen($word) <= 2) {
        return preg_quote($word, '/');
    }

    // Step 1: Normalize plural/verb/adjective inflections to singular/root form
    $singular = $word;
    $strippedInflection = null;

    if (preg_match('/ies$/i', $word)) {
        $singular = preg_replace('/ies$/i', 'y', $word);
        $strippedInflection = 'ies';
    } elseif (preg_match('/sses$/i', $word)) {
        $singular = preg_replace('/sses$/i', 'ss', $word);
        $strippedInflection = 'sses';
    } elseif (preg_match('/([^s])s$/i', $word)) {
        $singular = substr($word, 0, -1);
        $strippedInflection = 's';
    }
    
    // Handle verb participle endings (e.g. "conditioning" -> "condition", "installed" -> "install")
    if (preg_match('/ating$/i', $singular)) {
        $singular = preg_replace('/ating$/i', 'ate', $singular);
        $strippedInflection = 'ating';
    } elseif (preg_match('/ated$/i', $singular)) {
        $singular = preg_replace('/ated$/i', 'ate', $singular);
        $strippedInflection = 'ated';
    } elseif (preg_match('/ing$/i', $singular)) {
        // Words ending in 'ing' that are root nouns/verbs (not -ing participles)
        $nonParticiples = [
            'ring', 'sing', 'wing', 'king', 'ping',
            'bring', 'spring', 'string', 'thing', 'sling', 'cling', 'fling', 'swing', 'wring'
        ];
        if (!in_array($singular, $nonParticiples) && (strlen($singular) > 5 || in_array($singular, ['going', 'doing', 'being']))) {
            $singular = substr($singular, 0, -3);
            $strippedInflection = 'ing';
        }
    } elseif (preg_match('/ed$/i', $singular) && strlen($singular) > 4 && !in_array($singular, ['need', 'feed', 'seed', 'weed', 'bleed', 'speed', 'breed'])) {
        $singular = substr($singular, 0, -2);
        $strippedInflection = 'ed';
    }

    // Strip doubled consonants ONLY if an inflection was actually stripped (e.g. "planning" -> "plann" -> "plan", "running" -> "run", "stopped" -> "stop")
    // Keep natural double letters like "ll", "ss", "ff", "tt" in uninflected roots like "butt", "watt"
    $strippedDoubledConsonant = false;
    if ($strippedInflection === 'ing' || $strippedInflection === 'ed') {
        if (preg_match('/([b-df-hj-np-tv-z])\1$/i', $singular) && !preg_match('/(?:ll|ss|ff)$/i', $singular)) {
            $singular = substr($singular, 0, -1);
            $strippedDoubledConsonant = true;
        } elseif (!$strippedDoubledConsonant && preg_match('/[aeiou][b-df-hj-np-tv-z]$/i', $singular)) {
            // In English, if -ing or -ed was attached to a single consonant without doubling (e.g. firing, piping, wiring, boring, tubing, casing, paving, tuning, mining, timing),
            // the root ended in silent 'e' (fire, pipe, wire, bore, tube, case, pave, tune, mine, time).
            $singular = $singular . 'e';
        }
    }

    // Step 2: Determine suffixes based on singular form ending
    if ($singular === 'install') {
        $pattern = 'install(?:ation|ations|s|ed|ing|er|ers)?';
    } elseif (preg_match('/^architect(?:ural|ure)?$/i', $singular)) {
        // Handle architect / architectural / architecture
        $pattern = 'architect(?:s|ure|ures|ural|urally)?';
    } elseif (preg_match('/^consult(?:anc|ant|at)?$/i', $singular) || $singular === 'consult') {
        // Handle consult / consultancy / consultant / consultation
        $pattern = 'consult(?:ant|ants|ancy|ancies|ation|ations|ing|ed|s)?';
    } elseif (preg_match('/ment$/i', $singular) && strlen($singular) > 5) {
        $stem = substr($singular, 0, -4);
        if (preg_match('/e$/i', $stem)) {
            $stemWithoutE = substr($stem, 0, -1);
            $pattern = preg_quote($stemWithoutE, '/') . '(?:e|es|ed|ing|er|ers|ement|ements)?';
        } elseif (preg_match('/(?:ch|sh|x|z|s)$/i', $stem)) {
            $pattern = preg_quote($stem, '/') . '(?:es|ed|ing|er|ers|ment|ments)?';
        } else {
            $pattern = preg_quote($stem, '/') . '(?:s|ed|ing|er|ers|ment|ments)?';
        }
    } elseif (preg_match('/([oe])r$/i', $singular) && strlen($singular) > 4) {
        $stem = substr($singular, 0, -2);
        if (preg_match('/(?:at|ct)$/i', $stem)) {
            $pattern = preg_quote($stem, '/') . '(?:e|es|ed|ing|ings|ion|ions|or|ors|er|ers|ered|ering|erings|ation|ations|ration|rations|eration|erations|al|als|ment|ments)?';
        } elseif (preg_match('/(?:ch|sh|x|z|s)$/i', $stem)) {
            $pattern = preg_quote($stem, '/') . '(?:es|ed|ing|ings|or|ors|er|ers|ment|ments)?';
        } else {
            $pattern = preg_quote($stem, '/') . '(?:e|es|ed|ing|ings|or|ors|er|ers|ered|ering|erings|ation|ations|ration|rations|eration|erations|al|als|ment|ments)?';
        }
    } elseif (preg_match('/y$/i', $singular)) {
        // e.g. "supply" -> "suppl(y|ys|ies|ied|ying|ier|iers)"
        $stem = substr($singular, 0, -1);
        $pattern = preg_quote($stem, '/') . '(?:y|ys|ies|ied|ying|yings|ier|iers)?';
    } elseif (preg_match('/ion$/i', $singular) && strlen($singular) > 3) {
        $stem = substr($singular, 0, -3);
        if (preg_match('/(?:at|ct)$/i', $stem)) {
            $pattern = preg_quote($stem, '/') . '(?:e|es|ed|ing|ings|ion|ions|or|ors|er|ers|ered|ering|erings|ation|ations|ration|rations|eration|erations|al|als|ment|ments)?';
        } else {
            $pattern = preg_quote($stem, '/') . 'ion(?:s|ing|ings|ed|er|ers|al)?';
        }
    } elseif (preg_match('/e$/i', $singular) && strlen($singular) > 3) {
        $stem = substr($singular, 0, -1);
        if (preg_match('/(?:at|ct)$/i', $stem)) {
            $pattern = preg_quote($stem, '/') . '(?:e|es|ed|ing|ings|ion|ions|or|ors|er|ers|ered|ering|erings|ation|ations|ration|rations|eration|erations|al|als|ment|ments)?';
        } else {
            $pattern = preg_quote($stem, '/') . '(?:e|es|ed|ing|ings|er|ers|ered|ering|erings|ation|ations|ration|rations|eration|erations|al|als|ment|ments)?';
        }
    } elseif (preg_match('/(?:ch|sh|x|z|s)$/i', $singular)) {
        // Default: allow plural "s" or "es"
        $pattern = preg_quote($singular, '/') . '(?:es|ed|ing|ings|er|ers|ment|ments)?';
    } elseif (strlen($singular) >= 3) {
        // Check if root ends in single consonant preceded by single vowel (CVC rule like plan, stop, fit, scan, drop, rob, bid)
        if (preg_match('/[aeiou][b-df-hj-np-tv-z]$/i', $singular) && !preg_match('/[wxy]$/i', $singular)) {
            $c = substr($singular, -1);
            $pattern = preg_quote($singular, '/') . '(?:' . preg_quote($c, '/') . '?(?:ed|ing|ings|er|ers)|s|ation|ations|ration|rations|eration|erations|al|als|ment|ments)?';
        } else {
            $pattern = preg_quote($singular, '/') . '(?:s|ed|ing|ings|er|ers|ered|ering|erings|ation|ations|ration|rations|eration|erations|al|als|ment|ments)?';
        }
    } else {
        $pattern = preg_quote($singular, '/') . 's?';
    }

    // Safety net: ensure pattern ALWAYS matches the original word
    if (!preg_match('/^\b(' . $pattern . ')\b$/iu', $word)) {
        $pattern = '(?:' . $pattern . '|' . preg_quote($word, '/') . 's?)';
    }

    return $pattern;
}

function highlight_search_term($text, $searchTerm, $highlightMarkup = '<b>', $closingHighlightMarkup = '</b>')
{
    if (empty($searchTerm)) {
        return $text;
    }
    
    // Generate English stemming-aware regex pattern for the search term, enforcing strict word boundaries on both ends
    $stemPattern = highlight_get_stem_pattern($searchTerm);
    if (empty($stemPattern)) {
        return $text;
    }
    $regex = '/\b(' . $stemPattern . ')\b/iu';

    // Split the HTML into alternating tokens:
    //   odd-indexed  = HTML tags  (<...>)  — leave untouched
    //   even-indexed = text nodes          — apply highlighting
    $parts = preg_split('/(<[^>]+>)/s', $text, -1, PREG_SPLIT_DELIM_CAPTURE);

    $result = '';
    $inHighlightTag = false;
    foreach ($parts as $i => $part) {
        if ($i % 2 === 1) {
            // HTML tag — pass through unchanged
            $result .= $part;
            
            // Track if we are inside a tag matching our highlightMarkup (e.g. <b> or <strong...>)
            if (preg_match('/^<(?:b|strong)\b/i', $part)) {
                $inHighlightTag = true;
            } elseif (preg_match('/^<\/(?:b|strong)>/i', $part)) {
                $inHighlightTag = false;
            }
        } else {
            // Plain text node
            if ($inHighlightTag) {
                $result .= $part;
            } else {
                $result .= preg_replace($regex, $highlightMarkup . '$1' . $closingHighlightMarkup, $part);
            }
        }
    }

    return $result;
}

function highlight_all_keywords($text, $keywords, $markup = '<b>', $closingMarkup = '</b>', $contextText = '')
{
    if (empty($text) || empty($keywords)) {
        return $text;
    }

    // Ensure array
    $inputs = is_array($keywords) ? $keywords : [$keywords];

    // Normalize comma-separated lists
    $flat_keywords = [];
    foreach ($inputs as $input) {
        if (is_string($input)) {
            $split = explode(',', $input);
            foreach ($split as $s) {
                $s = trim($s);
                if ($s !== '') {
                    $flat_keywords[] = $s;
                }
            }
        } else {
            $flat_keywords[] = $input;
        }
    }
    $flat_keywords = array_values(array_unique($flat_keywords));

    $valid_phrases = [];
    $valid_words = [];
    $matchTarget = !empty($contextText) ? strip_tags($contextText) : strip_tags($text);

    foreach ($flat_keywords as $phrase) {
        $phrase = trim($phrase);
        if ($phrase === '') continue;

        // Strip possessive 's or ’s before cleaning punctuation (e.g. "johnson's" -> "johnson")
        $phrase = preg_replace("/['’]s\b/iu", "", $phrase);

        // Clean punctuation for matching words
        $cleanPhrase = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $phrase);
        $words = array_values(array_filter(array_map('trim', explode(' ', $cleanPhrase))));
        if (empty($words)) continue;

        if (count($words) === 1) {
            $word = $words[0];
            $stemPattern = highlight_get_stem_pattern($word);
            if (preg_match('/\b(' . $stemPattern . ')\b/iu', $matchTarget)) {
                if (!in_array($word, $valid_words)) {
                    $valid_words[] = $word;
                }
            }
        } else {
            // Multi-word phrase: check if ALL words match the context (taking stemming into account)
            $phrase_matches = true;
            foreach ($words as $word) {
                $stemPattern = highlight_get_stem_pattern($word);
                // Enforce strict word boundary on both ends
                if (!preg_match('/\b(' . $stemPattern . ')\b/iu', $matchTarget)) {
                    $phrase_matches = false;
                    break;
                }
            }

            if ($phrase_matches) {
                // Check if the phrase appears as an adjacent stemmed phrase in the text
                $cleanPhraseStr = implode(' ', $words);
                $phraseStemPattern = highlight_get_stem_pattern($cleanPhraseStr);
                $phraseRegex = '/\b(' . $phraseStemPattern . ')\b/iu';

                if (preg_match($phraseRegex, strip_tags($text))) {
                    // Match found as adjacent phrase in text
                    if (!in_array($cleanPhraseStr, $valid_phrases)) {
                        $valid_phrases[] = $cleanPhraseStr;
                    }
                } else {
                    // Words matched in context but are separated in text
                    foreach ($words as $word) {
                        if (!in_array($word, $valid_words)) {
                            $valid_words[] = $word;
                        }
                    }
                }
            } else {
                // Fallback: if the phrase did not match via strict stemmed logic,
                // check if the exact phrase (or its clean version) is present in the text.
                $cleanText = strip_tags($text);
                $quotedWords = array_map(function($w) {
                    return preg_quote($w, '/');
                }, $words);
                $phraseRegex = '/\b' . implode('\s+', $quotedWords) . '\b/iu';
                if (preg_match($phraseRegex, $cleanText)) {
                    $fullPhrase = implode(' ', $words);
                    if (!in_array($fullPhrase, $valid_phrases)) {
                        $valid_phrases[] = $fullPhrase;
                    }
                }
            }
        }
    }

    if (empty($valid_phrases) && empty($valid_words)) {
        return $text;
    }

    // Sort valid phrases longest first
    usort($valid_phrases, function ($a, $b) {
        $lengthComparison = strlen($b) - strlen($a);
        if ($lengthComparison !== 0) {
            return $lengthComparison;
        }
        return strcmp($a, $b);
    });

    // Sort valid words longest first to prevent sub-string highlight conflicts
    usort($valid_words, function ($a, $b) {
        $lengthComparison = strlen($b) - strlen($a);
        if ($lengthComparison !== 0) {
            return $lengthComparison;
        }
        return strcmp($a, $b);
    });

    $highlighted = $text;

    // First highlight full phrases
    foreach ($valid_phrases as $phrase) {
        $highlighted = highlight_search_term($highlighted, $phrase, $markup, $closingMarkup);
    }

    // Next highlight individual words
    foreach ($valid_words as $word) {
        $highlighted = highlight_search_term($highlighted, $word, $markup, $closingMarkup);
    }

    // Clean up any adjacent highlight tags separated only by whitespace (e.g. <b>word1</b> <b>word2</b> -> <b>word1 word2</b>)
    $escapedMarkup = preg_quote($markup, '/');
    $escapedClosing = preg_quote($closingMarkup, '/');
    $highlighted = preg_replace('/' . $escapedClosing . '(\s+)' . $escapedMarkup . '/u', '$1', $highlighted);

    return $highlighted;
}


/**
 * Fill optional filter keys that callers may omit, so the query builders
 * don't raise "Undefined array key" warnings on PHP 8+.
 * Empty string matches the old behaviour of a missing key (filter skipped).
 */
function with_filter_defaults(array $filters): array
{
    return $filters + [
        'tender_value_from' => '',
        'tender_value_to'   => '',
        'state'             => '',
        'city'              => '',
        'agency'            => '',
        'department'        => '',
        'tender_type'       => '',
    ];
}

function normalize_filters_array($value, $toLower = true)
{
    if (empty($value)) return [];

    $normalize = function ($v) use ($toLower) {
        $v = trim($v);
        return $toLower ? mb_strtolower($v) : $v;
    };

    if (is_array($value)) {
        return array_values(
            array_filter(
                array_map($normalize, $value)
            )
        );
    }

    // Convert comma-separated string to array
    return array_values(
        array_filter(
            array_map(
                $normalize,
                explode(',', $value)
            )
        )
    );
}

/**
 * Priority resolver
 * 1. POST value (if not empty)
 * 2. User stored value
 * 3. Default
 */
function prefer($primary, $secondary = null, $default = null)
{
    // Handle arrays
    if (is_array($primary)) {
        return !empty($primary)
            ? $primary
            : (!empty($secondary) ? $secondary : $default);
    }

    // Handle numbers and strings safely
    if ($primary !== null && $primary !== '' && $primary !== 0) {
        return $primary;
    }

    if ($secondary !== null && $secondary !== '' && $secondary !== 0) {
        return $secondary;
    }

    return $default;
}

/**
 * Tender types are stored exactly as imported ("Normal Tender" and "normal tender"
 * both exist) and .keyword matching is case-sensitive, so search every common casing.
 */
function tender_type_case_variants($value): array
{
    $variants = [];
    foreach (normalize_filters_array($value, false) as $type) {
        $lower = mb_strtolower($type, 'UTF-8');
        $variants[] = $type;
        $variants[] = $lower;
        $variants[] = mb_convert_case($lower, MB_CASE_TITLE, 'UTF-8');
        $variants[] = mb_strtoupper(mb_substr($lower, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($lower, 1, null, 'UTF-8');
        $variants[] = mb_strtoupper($type, 'UTF-8');
    }

    return array_values(array_unique($variants));
}

function normalize_filter_tender_types(array $input): array
{
    return array_map(function ($item) {
        return trim(preg_replace('/\btenders\b/i', '', $item));
    }, $input);
}

/**
 * The index stemmer (kstem) already matches most plurals (chair/chairs), but its
 * dictionary keeps some, like "bag"/"bags", as two different words. Product words
 * listed here are searched in both forms. Pairs whose meaning differs
 * (good/goods, glass/glasses, work/works) are left out on purpose.
 */
function plural_word_forms(string $word): array
{
    static $map = null;
    if ($map === null) {
        $singulars = [
            'bag', 'ball', 'bearing', 'binocular', 'board', 'book', 'boot', 'bowl', 'brace',
            'curtain', 'drawer', 'frame', 'fruit', 'goggle', 'light', 'lock', 'nut', 'paint',
            'pajama', 'pant', 'peanut', 'pipe', 'pyjama', 'racket', 'racquet', 'rope', 'stair',
            'starter', 'sweet', 'tap', 'trouser', 'trunk', 'wheel'
        ];
        $map = ['dish' => ['dish', 'dishes'], 'clutch' => ['clutch', 'clutches']];
        foreach ($singulars as $singular) {
            $map[$singular] = [$singular, $singular . 's'];
        }
        foreach ($map as $forms) {
            $map[$forms[1]] = [$forms[1], $forms[0]];
        }
    }

    return $map[mb_strtolower($word, 'UTF-8')] ?? [$word];
}

/**
 * "cloth bag" => ["cloth bag", "cloth bags"]. The original phrase is always first.
 */
function plural_phrase_variants(string $phrase, int $limit = 8): array
{
    $variants = [''];
    foreach (preg_split('/\s+/u', trim($phrase), -1, PREG_SPLIT_NO_EMPTY) as $word) {
        $forms = plural_word_forms($word);
        if (count($variants) * count($forms) > $limit) {
            $forms = [$word];
        }
        $next = [];
        foreach ($forms as $form) {
            foreach ($variants as $variant) {
                $next[] = ltrim($variant . ' ' . $form);
            }
        }
        $variants = $next;
    }

    return $variants;
}

/**
 * Exact phrase match in any singular/plural form of the phrase.
 */
function build_phrase_match(string $phrase, array $options): array
{
    $queries = array_map(function ($variant) use ($options) {
        return ['multi_match' => ['query' => $variant, 'type' => 'phrase'] + $options];
    }, plural_phrase_variants($phrase));

    return count($queries) === 1
        ? $queries[0]
        : ['bool' => ['should' => $queries, 'minimum_should_match' => 1]];
}

function buildDetailedKeywordQuery($keyword)
{
    // Build per-word mandatory clauses: every word must appear somewhere in title or description.
    // This enforces strict AND — e.g. "pcc road repair" requires "pcc", "road", AND "repair" all present.
    $words = array_values(array_filter(array_map('trim', explode(' ', $keyword))));

    $perWordMust = array_values(array_filter(
        array_map(function ($word) {
            if ($word === '') return null;
            return [
                'multi_match' => [
                    // Either singular or plural form may match (default operator is OR)
                    'query'  => implode(' ', plural_word_forms($word)),
                    'fields' => ['title.minimal^3', 'description.minimal'],
                    'type'   => 'best_fields'
                ]
            ];
        }, $words)
    ));

    return [
        'bool' => [
            // MUST: all words must be present (AND gate) — prevents partial-word matches
            'must'   => $perWordMust,
            // SHOULD: boost scoring for phrase/proximity/fuzzy matches (does NOT filter)
            'should' => [
                // 1. Exact phrase (all words consecutive, slop=0) — highest precision
                [
                    'multi_match' => [
                        'query'    => $keyword,
                        'fields'   => ['title.minimal', 'description.minimal'],
                        'type'     => 'phrase',
                        'slop'     => 0,
                        'boost'    => 5
                    ]
                ],
                // 2. Flexible Title (proximity — words can be apart, handles word order)
                [
                    'match_phrase' => [
                        'title.minimal' => [
                            'query' => $keyword,
                            'slop'  => 50,
                            'boost' => 3
                        ]
                    ]
                ],
                // 3. Flexible Description (proximity)
                [
                    'match_phrase' => [
                        'description.minimal' => [
                            'query' => $keyword,
                            'slop'  => 50,
                            'boost' => 1
                        ]
                    ]
                ],
                // 4. Fuzzy ALL-words match — handles singular/plural, typos
                //    e.g. "arrangement" will match "arrangements"
                [
                    'multi_match' => [
                        'query'     => $keyword,
                        'fields'    => ['title.minimal^3', 'description.minimal'],
                        'operator'  => 'and',
                        'fuzziness' => 'AUTO',
                        'boost'     => 2
                    ]
                ],
            ]
        ]
    ];
}

function buildDetailedWordsQuery($wordsInput)
{
    $wordsArray = array_values(array_filter(array_map('trim', explode(' ', $wordsInput))));
    if (empty($wordsArray)) return ['match_none' => (object)[]];

    return [
        'bool' => [
            'must' => [
                build_phrase_match($wordsInput, [
                    'fields' => ['title.minimal^5', 'description.minimal'],
                    'slop'   => 0,
                    'boost'  => 10
                ])
            ],
            'should' => [
                // Extra boost for exact phrase match
                [
                    'multi_match' => [
                        'query'  => $wordsInput,
                        'fields' => ['title.minimal^10', 'description.minimal^2'],
                        'type'   => 'phrase',
                        'slop'   => 0,
                        'boost'  => 20
                    ]
                ]
            ]
        ]
    ];
}

function build_elastic_query(array $filters, int $page = 1, int $size = 10): array
{
    $filters = with_filter_defaults($filters);
    $from = ($page - 1) * $size;

    $must = [];
    $filter = [];
    $should = [];
    $sort = [];

    /* ---------- Exact match ---------- */
    if (!empty($filters['ref_no'])) {
        $must[] = ['term' => ['ref_no' => $filters['ref_no']]];
    }

    if (!empty($filters['tender_id'])) {
        $must[] = ['term' => ['tender_id' => $filters['tender_id']]];
    }

    /* ---------- Full text search ---------- */
    $allKwArray = [];
    if (!empty($filters['keyword'])) {
        $keywords = parseKeywords($filters['keyword']);
        if (!empty($keywords)) {
            foreach ($keywords as $keyword) {
                // Use the new detailed query builder
                $should[] = buildDetailedKeywordQuery($keyword);
                $allKwArray[] = $keyword;
            }
        }
    }

    /* ---------- Tender Words ---------- */
    if (!empty($filters['words'])) {
        $wordsArray = parseKeywords($filters['words']);
        if (!empty($wordsArray)) {
            foreach ($wordsArray as $word) {
                $should[] = buildDetailedWordsQuery($word);
                $allKwArray[] = $word;
            }
        }
    }

    $functionScore = null;
    if (!empty($allKwArray)) {
        $sortKeywords = buildKeywordPriority($allKwArray);

        $functions = [];
        $baseWeight = 1000;

        foreach ($sortKeywords as $index => $keyword) {
            $weight = $baseWeight - ($index * 10);

            $functions[] = [
                'filter' => [
                    'match_phrase' => [
                        'title' => [
                            'query' => $keyword,
                            'slop' => 1
                        ]
                    ]
                ],
                'weight' => $weight + 100
            ];

            $functions[] = [
                'filter' => [
                    'match' => [
                        'title' => [
                            'query' => $keyword,
                            'operator' => 'and'
                        ]
                    ]
                ],
                'weight' => $weight
            ];

            // OPTIONAL: boost exact phrase higher
            $functions[] = [
                'filter' => [
                    'match_phrase' => [
                        'title' => $keyword
                    ]
                ],
                'weight' => $weight + 50
            ];
        }

        $functionScore = [
            'function_score' => [
                'query' => null, // will assign later
                'functions' => $functions,
                'score_mode' => 'max',
                'boost_mode' => 'replace'
            ]
        ];

    } else {
        $sort[] = ['publish_date' => ['order' => 'desc']];
    }

    // All-india-tenders script sort — apply regardless of keyword presence
    $allIndiaTendersSort = null;
    if (!empty($filters['all-india-tenders'])) {
        $allIndiaTendersSort = [
            '_script' => [
                'type' => 'number',
                'script' => [
                    'lang' => 'painless',
                    'source' => "if (doc.containsKey('tenders.keyword') && doc['tenders.keyword'].size() > 0) { def val = doc['tenders.keyword'].value; if (val == 'new') return 1; if (val == 'live') return 2; } return 3;"
                ],
                'order' => 'asc'
            ]
        ];
    }

    /* ---------- Publish Date range ---------- */
    if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
        $must[] = [
            'range' => [
                'publish_date' => [
                    'gte' => $filters['start_date'],
                    'lte' => $filters['end_date']
                ]
            ]
        ];
    }

    /* ---------- Due Date range ---------- */
    if (!empty($filters['due_date'])) {
         $filter_due_date = explode(" ~ ", $filters['due_date']);
        $start_due_date = $filter_due_date[0];
        $timestamp1 = strtotime($start_due_date);
        $start_due_date = date("Y-m-d", $timestamp1);

        $end_due_date = $filter_due_date[1];
        $timestamp2 = strtotime($end_due_date);
        $end_due_date = date("Y-m-d", $timestamp2);
        $must[] = [
            'range' => [
                'due_date' => [
                    'gte' => $start_due_date,
                    'lte' => $end_due_date
                ]
            ]
        ];
    }

    /* ---------- Tender value range ---------- */
    if ($filters['tender_value_from'] !== '' && $filters['tender_value_from'] > 0 && $filters['tender_value_to'] !== '' && $filters['tender_value_to'] > 0) {
        $filter[] = [
            'range' => [
                'tender_value' => [
                    'gte' => (float)$filters['tender_value_from'],
                    'lte' => (float)$filters['tender_value_to']
                ]
            ]
        ];
    }

    /* ---------- IN filters ---------- */
    $states = normalize_filters_array($filters['state']);
    if (!empty($states)) {
        $filter[] = ['terms' => ['state.keyword' => $states]];
    }

    $cities = normalize_filters_array($filters['city']);
    if (!empty($cities)) {
        $filter[] = ['terms' => ['city.keyword' => $cities]];
    }

    // Agency filter
    $agencies = normalize_filters_array($filters['agency'], false);
    if (!empty($agencies)) {
        $filter[] = ['terms' => ['agency_type.keyword' => $agencies]];
    }

    // Department filter
    $department = normalize_filters_array($filters['department']);
    if (!empty($department)) {
        $normalizeDepartment = normalize_filter_tender_types($department);
        $filter[] = ['terms' => ['department.keyword' => $normalizeDepartment]];
    }

    // tender type filter
    $tender_type = tender_type_case_variants($filters['tender_type']);
    if (!empty($tender_type)) {
        $filter[] = ['terms' => ['tender_type.keyword' => $tender_type]];
    }

    /* ---------- Build BOOL safely ---------- */
    $bool = [];

    if ($must)   $bool['must'] = $must;
    if ($filter) $bool['filter'] = $filter;
    if ($should) {
        $bool['should'] = $should;
        $bool['minimum_should_match'] = 1;
    }

    /* ---------- Final Query ---------- */
    /* ---------- Due Date Sort ---------- */
    $dueDateSortRule = null;
    if (!empty($filters['due_date_sort'])) {
        $sortOrder = strtoupper(trim($filters['due_date_sort']));
        if ($sortOrder === 'HIGH_TO_LOW') {
            $dueDateSortRule = ['due_date' => ['order' => 'desc']];
        } else if ($sortOrder === 'LOW_TO_HIGH') {
            $dueDateSortRule = ['due_date' => ['order' => 'asc']];
        }
    }

    return [
        'from' => $from,
        'size' => $size,
        'track_total_hits' => true,
        'query' => (function() use ($bool, $functionScore) {
            $baseQuery = $bool
                ? ['bool' => $bool]
                : ['match_all' => (object)[]];

            if ($functionScore) {
                $functionScore['function_score']['query'] = $baseQuery;
                return $functionScore;
            }

            return $baseQuery;
        })(),
        'sort' => $dueDateSortRule
        ? array_values(array_filter([
            $allIndiaTendersSort,
            $dueDateSortRule
          ]))
        : (!empty($allKwArray)
            ? array_values(array_filter([
                $allIndiaTendersSort,
                ['_score' => ['order' => 'desc']],
                ['title.keyword' => ['order' => 'asc']]
              ]))
            : (array_merge(
                $allIndiaTendersSort ? [$allIndiaTendersSort] : [],
                $sort
              ))
          )

    ];
}


function build_elastic_wise_query(array $filters, int $page = 1, int $size = 10): array
{
    $filters = with_filter_defaults($filters);
    $from = ($page - 1) * $size;

    $filter = [];
    $sort = [];

    // Filter to only new and live tenders
    $filter[] = [
        'terms' => [
            'tenders.keyword' => ['new', 'live']
        ]
    ];

    // Filter by agency, city, or state
    if (!empty($filters['state'])) {
        $states = normalize_filters_array($filters['state']);
        if (!empty($states)) {
            $filter[] = ['terms' => ['state.keyword' => $states]];
        }
    }

    if (!empty($filters['city'])) {
        $cities = normalize_filters_array($filters['city']);
        if (!empty($cities)) {
            $filter[] = ['terms' => ['city.keyword' => $cities]];
        }
    }

    if (!empty($filters['agency'])) {
        $agencies = normalize_filters_array($filters['agency'], false);
        if (!empty($agencies)) {
            $filter[] = ['terms' => ['agency_type.keyword' => $agencies]];
        }
    }

    if (!empty($filters['department'])) {
        $department = normalize_filters_array($filters['department'], false);
        if (!empty($department)) {
            $filter[] = ['terms' => ['department.keyword' => $department]];
        }
    }

    // Status sort: new (1) first, live (2) second
    $statusSort = [
        '_script' => [
            'type' => 'number',
            'script' => [
                'lang' => 'painless',
                'source' => "if (doc.containsKey('tenders.keyword') && doc['tenders.keyword'].size() > 0) { def val = doc['tenders.keyword'].value; if (val == 'new') return 1; if (val == 'live') return 2; } return 3;"
            ],
            'order' => 'asc'
        ]
    ];

    $sort = [
        $statusSort,
        ['publish_date' => ['order' => 'desc']]
    ];

    return [
        'from' => $from,
        'size' => $size,
        'track_total_hits' => true,
        'query' => [
            'bool' => [
                'filter' => $filter
            ]
        ],
        'sort' => $sort
    ];
}


// function build_elastic_query(array $filters, int $page = 1, int $size = 10): array
// {
//     $from = ($page - 1) * $size;

//     $must = [];
//     $filter = [];
//     $should = [];
//     $sort = [];

//     /* ---------- Exact match ---------- */
//     if (!empty($filters['ref_no'])) {
//         $must[] = ['term' => ['ref_no' => $filters['ref_no']]];
//     }

//     if (!empty($filters['tender_id'])) {
//         $must[] = ['term' => ['tender_id' => $filters['tender_id']]];
//     }

//     /* ---------- Full text search ---------- */
//     $allKwArray = [];
//     if (!empty($filters['keyword'])) {
//         $keywords = parseKeywords($filters['keyword']);
//         if (!empty($keywords)) {
//             foreach ($keywords as $keyword) {
//                 // Use the new detailed query builder
//                 $should[] = buildDetailedKeywordQuery($keyword);
//                 $allKwArray[] = $keyword;
//             }
//         }
//     }

//     /* ---------- Tender Words ---------- */
//     if (!empty($filters['words'])) {
//         $wordsArray = parseKeywords($filters['words']);
//         if (!empty($wordsArray)) {
//             foreach ($wordsArray as $word) {
//                 $should[] = buildDetailedWordsQuery($word);
//                 $allKwArray[] = $word;
//             }
//         }
//     }

//     $functionScore = null;
//     if (!empty($allKwArray)) {
//         $sortKeywords = buildKeywordPriority($allKwArray);

//         $functions = [];
//         $baseWeight = 1000;

//         foreach ($sortKeywords as $index => $keyword) {
//             $weight = $baseWeight - ($index * 10);

//             $functions[] = [
//                 'filter' => [
//                     'match_phrase' => [
//                         'title' => [
//                             'query' => $keyword,
//                             'slop' => 1
//                         ]
//                     ]
//                 ],
//                 'weight' => $weight + 100
//             ];

//             $functions[] = [
//                 'filter' => [
//                     'match' => [
//                         'title' => [
//                             'query' => $keyword,
//                             'operator' => 'and'
//                         ]
//                     ]
//                 ],
//                 'weight' => $weight
//             ];

//             // OPTIONAL: boost exact phrase higher
//             $functions[] = [
//                 'filter' => [
//                     'match_phrase' => [
//                         'title' => $keyword
//                     ]
//                 ],
//                 'weight' => $weight + 50
//             ];
//         }

//         $functionScore = [
//             'function_score' => [
//                 'query' => null, // will assign later
//                 'functions' => $functions,
//                 'score_mode' => 'max',
//                 'boost_mode' => 'replace'
//             ]
//         ];

//         // $sort[] = [
//         //     '_script' => [
//         //         'type' => 'number',
//         //         'script' => [
//         //             'lang'   => 'painless',
//         //             'source' => "
//         //                 String title = '';
//         //                 if (params['_source'].containsKey('title')) {
//         //                     title = params['_source']['title'].toString().toLowerCase();
//         //                 } else if (doc.containsKey('title.keyword') && doc['title.keyword'].size() > 0) {
//         //                     title = doc['title.keyword'].value.toLowerCase();
//         //                 }

//         //                 if (title.length() > 0) {
//         //                     for (int i = 0; i < params.keywords.length; i++) {
//         //                         String kw = params.keywords[i];
                                
//         //                         // 1. Direct contains (covers 'chair' -> 'chairs', 'air condition' -> 'air conditioner')
//         //                         if (title.contains(kw)) {
//         //                             return i;
//         //                         }

//         //                         // 2. Handle 'sample' -> 'sampling' (dropping 'e')
//         //                         if (kw.length() > 3 && kw.endsWith('e')) {
//         //                             String root = kw.substring(0, kw.length() - 1);
//         //                             if (title.contains(root)) {
//         //                                 return i;
//         //                             }
//         //                         }
                                
//         //                         // 3. Handle 'y' -> 'ies' (e.g. 'supply' -> 'supplies')
//         //                         if (kw.length() > 3 && kw.endsWith('y')) {
//         //                              String root = kw.substring(0, kw.length() - 1); // suppl
//         //                              if (title.contains(root)) {
//         //                                  return i;
//         //                              }
//         //                         }
//         //                     }
//         //                 }
//         //                 return params.keywords.length;
//         //             ",
//         //             'params' => ['keywords' => $sortKeywords]
//         //         ],
//         //         'order' => 'asc'
//         //     ]
//         // ];

//         // // Secondary Sort: Title ASC
//         // $sort[] = ['title.keyword' => ['order' => 'asc']];
//     } else {
//         $sort[] = ['publish_date' => ['order' => 'desc']];
//     }

//     /* ---------- Publish Date range ---------- */
//     if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
//         $must[] = [
//             'range' => [
//                 'publish_date' => [
//                     'gte' => $filters['start_date'],
//                     'lte' => $filters['end_date']
//                 ]
//             ]
//         ];
//     }

//     /* ---------- Due Date range ---------- */
//     if (!empty($filters['due_date'])) {
//          $filter_due_date = explode(" ~ ", $filters['due_date']);
//         $start_due_date = $filter_due_date[0];
//         $timestamp1 = strtotime($start_due_date);
//         $start_due_date = date("Y-m-d", $timestamp1);

//         $end_due_date = $filter_due_date[1];
//         $timestamp2 = strtotime($end_due_date);
//         $end_due_date = date("Y-m-d", $timestamp2);
//         $must[] = [
//             'range' => [
//                 'due_date' => [
//                     'gte' => $start_due_date,
//                     'lte' => $end_due_date
//                 ]
//             ]
//         ];
//     }

//     /* ---------- Tender value range ---------- */
//     if ($filters['tender_value_from'] !== '' && $filters['tender_value_from'] > 0 && $filters['tender_value_to'] !== '' && $filters['tender_value_to'] > 0) {
//         $filter[] = [
//             'range' => [
//                 'tender_value' => [
//                     'gte' => (float)$filters['tender_value_from'],
//                     'lte' => (float)$filters['tender_value_to']
//                 ]
//             ]
//         ];
//     }

//     /* ---------- IN filters ---------- */
//     $states = normalize_filters_array($filters['state']);
//     if (!empty($states)) {
//         $filter[] = ['terms' => ['state.keyword' => $states]];
//     }

//     $cities = normalize_filters_array($filters['city']);
//     if (!empty($cities)) {
//         $filter[] = ['terms' => ['city.keyword' => $cities]];
//     }

//     // Agency filter
//     $agencies = normalize_filters_array($filters['agency'], false);
//     if (!empty($agencies)) {
//         $filter[] = ['terms' => ['agency_type.keyword' => $agencies]];
//     }

//     // Department filter
//     $department = normalize_filters_array($filters['department']);
//     if (!empty($department)) {
//         $normalizeDepartment = normalize_filter_tender_types($department);
//         $filter[] = ['terms' => ['department.keyword' => $normalizeDepartment]];
//     }

//     // tender type filter
//     $tender_type = normalize_filters_array($filters['tender_type']);
//     if (!empty($tender_type)) {
//         $filter[] = ['terms' => ['tender_type.keyword' => $tender_type]];
//     }

//     /* ---------- Build BOOL safely ---------- */
//     $bool = [];

//     if ($must)   $bool['must'] = $must;
//     if ($filter) $bool['filter'] = $filter;
//     if ($should) {
//         $bool['should'] = $should;
//         $bool['minimum_should_match'] = 1;
//     }

//     /* ---------- Final Query ---------- */
//     return [
//         'from' => $from,
//         'size' => $size,
//         'track_total_hits' => true,
//         'query' => (function() use ($bool, $functionScore) {
//             $baseQuery = $bool
//                 ? ['bool' => $bool]
//                 : ['match_all' => (object)[]];

//             if ($functionScore) {
//                 $functionScore['function_score']['query'] = $baseQuery;
//                 return $functionScore;
//             }

//             return $baseQuery;
//         })(),
//         'sort' => !empty($allKwArray)
//         ? [
//             ['_score' => ['order' => 'desc']],
//             ['title.keyword' => ['order' => 'asc']]
//           ]
//         : $sort
//         // 'query' => $bool
//         //     ? ['bool' => $bool]
//         //     : ['match_all' => (object)[]],
//         // 'sort' => $sort

//     ];
// }

function build_elastic_user_query(array $filters, int $page = 1, int $size = 10): array
{
    $filters = with_filter_defaults($filters);
    $from = ($page - 1) * $size;

    $must = [];
    $filter = [];
    $must_not = [];
    $should = [];
    $sort = [];

    /* ---------- Exact match ---------- */
    if (!empty($filters['ref_no'])) {
        $must[] = ['term' => ['ref_no' => $filters['ref_no']]];
    }

    if (!empty($filters['tender_id'])) {
        $must[] = ['term' => ['tender_id' => $filters['tender_id']]];
    }

    /* ---------- Search Keyword ---------- */
    if (!empty($filters['search_keyword'])) {
        /*
          This handles the "search within results" scenario:
          The user already has a set of filtered tenders (via saved keywords),
          and now wants to strict-match a new phrase in Title/Description.
        */
        $searchKeyword = parseKeywords($filters['search_keyword']);
        if (!empty($searchKeyword)) {
            foreach ($searchKeyword as $keyword) {
                $must[] = build_phrase_match($keyword, [
                    'fields' => ['title.minimal', 'description.minimal']
                ]); 
            }
        }
    }

    /* ---------- Full text search ---------- */
    $allKwArray = [];
    if (!empty($filters['keyword'])) {
        $keywords = parseKeywords($filters['keyword']);
        if (!empty($keywords)) {
            foreach ($keywords as $kw) {
                // Use the new detailed query builder
                $should[] = buildDetailedKeywordQuery($kw);
                $allKwArray[] = $kw;
            }
        }
    }

    /* ---------- Tender Words ---------- */
    if (!empty($filters['words'])) {
        $wordsArray = parseWordsInput($filters['words']);
        if (!empty($wordsArray)) {
            foreach ($wordsArray as $word) {
                $should[] = buildDetailedWordsQuery($word);
                $allKwArray[] = $word;
            }
        }
    }

    /* ---------- Sorting ---------- */
    $dueDateSortRule = null;
    if (!empty($filters['due_date_sort'])) {
        $sortOrder = strtoupper(trim($filters['due_date_sort']));
        if ($sortOrder === 'HIGH_TO_LOW') {
            $dueDateSortRule = ['due_date' => ['order' => 'desc']];
        } else if ($sortOrder === 'LOW_TO_HIGH') {
            $dueDateSortRule = ['due_date' => ['order' => 'asc']];
        }
    }

    if (isset($filters['all-india-tenders']) && $filters['all-india-tenders'] === true) {
        $sort[] = [
            '_script' => [
                'type' => 'number',
                'script' => [
                    'lang' => 'painless',
                    'source' => "if (doc.containsKey('tenders.keyword') && doc['tenders.keyword'].size() > 0) { def val = doc['tenders.keyword'].value; if (val == 'new') return 1; if (val == 'live') return 2; } return 3;"
                ],
                'order' => 'asc'
            ]
        ];
        if ($dueDateSortRule) {
            $sort[] = $dueDateSortRule;
        }
    } else if ($dueDateSortRule) {
        $sort[] = $dueDateSortRule;
    } else if (!empty($allKwArray)) {
        // Primary Sort: Sort by the index of the matched keyword (e.g., if "chair" is first, matches get score 0)
        $sortKeywords = buildKeywordPriority($allKwArray);
        $sort[] = [
            '_script' => [
                'type' => 'number',
                'script' => [
                    'lang'   => 'painless',
                    'source' => "
                        String title = '';
                        if (doc.containsKey('title.keyword') && doc['title.keyword'].size() > 0) {
                            title = doc['title.keyword'].value.toLowerCase();
                        } else if (params['_source'].containsKey('title')) {
                            title = params['_source']['title'].toString().toLowerCase();
                        }

                        if (title.length() > 0) {
                            for (int i = 0; i < params.keywords.length; i++) {
                                String kw = params.keywords[i];
                                
                                // 1. Direct contains (covers 'chair' -> 'chairs', 'air condition' -> 'air conditioner')
                                if (title.contains(kw)) {
                                    return i;
                                }

                                // 2. Handle 'sample' -> 'sampling' (dropping 'e')
                                if (kw.length() > 3 && kw.endsWith('e')) {
                                    String root = kw.substring(0, kw.length() - 1);
                                    if (title.contains(root)) {
                                        return i;
                                    }
                                }
                                
                                // 3. Handle 'y' -> 'ies' (e.g. 'supply' -> 'supplies')
                                if (kw.length() > 3 && kw.endsWith('y')) {
                                        String root = kw.substring(0, kw.length() - 1); // suppl
                                        if (title.contains(root)) {
                                            return i;
                                        }
                                }
                            }
                        }
                        return params.keywords.length;
                    ",
                    'params' => ['keywords' => $sortKeywords]
                ],
                'order' => 'asc'
            ]
        ];

        // Secondary Sort: Title ASC
        $sort[] = ['title.keyword' => ['order' => 'asc']];
    } else {
        $sort[] = ['publish_date' => ['order' => 'desc']];
    }

    /* ---------- NOT USED KEYWORDS (EXCLUDE) ---------- */
    if (!empty($filters['not_used_keywords']) && is_array($filters['not_used_keywords'])) {

        foreach ($filters['not_used_keywords'] as $badKw) {

            $badKw = trim($badKw);
            if ($badKw === '') continue;

            $must_not[] = [
                'multi_match' => [
                    'query'    => $badKw,
                    'fields'   => ['title.minimal', 'description.minimal'],
                    'operator' => 'and'
                ]
            ];
        }
    }

    /* ---------- Publish Date range publish_date ---------- */
    if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
        $must[] = [
            'range' => [
                'due_date' => [
                    'gte' => $filters['start_date'],
                    'lte' => $filters['end_date']
                ]
            ]
        ];
    }

    /* ---------- Due Date range ---------- */
    if (!empty($filters['due_date'])) {
         $filter_due_date = explode(" ~ ", $filters['due_date']);
        $start_due_date = $filter_due_date[0];
        $timestamp1 = strtotime($start_due_date);
        $start_due_date = date("Y-m-d", $timestamp1);

        $end_due_date = $filter_due_date[1];
        $timestamp2 = strtotime($end_due_date);
        $end_due_date = date("Y-m-d", $timestamp2);
        $must[] = [
            'range' => [
                'due_date' => [
                    'gte' => $start_due_date,
                    'lte' => $end_due_date
                ]
            ]
        ];
    }

    /* ---------- Tender value range ---------- */
    if ($filters['tender_value_from'] !== '' && $filters['tender_value_from'] > 0 && $filters['tender_value_to'] !== '' && $filters['tender_value_to'] > 0 && (float)$filters['tender_value_from'] <= (float)$filters['tender_value_to']) {
        $filter[] = [
            'range' => [
                'tender_value' => [
                    'gte' => (float)$filters['tender_value_from'],
                    'lte' => (float)$filters['tender_value_to']
                ]
            ]
        ];
    }

    /* ---------- IN filters ---------- */
    $states = normalize_filters_array($filters['state']);
    if (!empty($states)) {
        $filter[] = ['terms' => ['state.keyword' => $states]];
    }

    $cities = normalize_filters_array($filters['city']);
    if (!empty($cities)) {
        $filter[] = ['terms' => ['city.keyword' => $cities]];
    }

    // Agency filter
    $agencies = normalize_filters_array($filters['agency'], false);
    if (!empty($agencies)) {
        $filter[] = ['terms' => ['agency_type.keyword' => $agencies]];
    }

    // Department filter
    $department = normalize_filters_array($filters['department']);
    if (!empty($department)) {
        $normalizeDepartment = normalize_filter_tender_types($department);
        $filter[] = ['terms' => ['department.keyword' => $normalizeDepartment]];
    }

    // tender type filter
    $tender_type = tender_type_case_variants($filters['tender_type']);
    if (!empty($tender_type)) {
        $filter[] = ['terms' => ['tender_type.keyword' => $tender_type]];
    }

    /* ---------- Build BOOL safely ---------- */
    $bool = [];

    if ($must)   $bool['must'] = $must;
    if ($filter) $bool['filter'] = $filter;
    if ($must_not)  $bool['must_not'] = $must_not;
    if ($should) {
        $bool['should'] = $should;
        $bool['minimum_should_match'] = 1;
    }

    /* ---------- Final Query ---------- */
    return [
        'from' => $from,
        'size' => $size,
        'track_total_hits' => true,
        'query' => $bool
            ? ['bool' => $bool]
            : ['match_all' => (object)[]],
        'sort' => $sort

    ];
}

/**
 * Lightweight ES query for the Archive page.
 * Key differences from build_elastic_cms_query:
 *  - No Painless script sort (expensive JVM script runs on every hit).
 *  - Date range in FILTER context (cached by ES, much faster).
 *  - _source projection built-in (reduces response payload).
 */
function build_elastic_cms_archive_query(array $filters, int $page = 1, int $size = 10): array
{
    $filters = with_filter_defaults($filters);
    $from = ($page - 1) * $size;

    $must     = [];
    $filter   = [];
    $must_not = [];
    $should   = [];

    /* ---------- Search Keyword ---------- */
    if (!empty($filters['search_keyword'])) {
        /*
          This handles the "search within results" scenario:
          The user already has a set of filtered tenders (via saved keywords),
          and now wants to strict-match a new phrase in Title/Description.
        */
        $searchKeyword = parseKeywords($filters['search_keyword']);
        if (!empty($searchKeyword)) {
            foreach ($searchKeyword as $keyword) {
                $must[] = build_phrase_match($keyword, [
                    'fields' => ['title.minimal', 'description.minimal']
                ]); 
            }
        }
    }

    /* ---------- Full text keyword search ---------- */
    if (!empty($filters['keyword'])) {
        $keywords = parseKeywords($filters['keyword']);
        if (!empty($keywords)) {
            foreach ($keywords as $kw) {
                $should[] = buildDetailedKeywordQuery($kw);
            }
        }
    }

    /* ---------- Exclude keywords ---------- */
    if (!empty($filters['not_used_keywords']) && is_array($filters['not_used_keywords'])) {
        foreach ($filters['not_used_keywords'] as $badKw) {
            $badKw = trim($badKw);
            if ($badKw === '') continue;
            $must_not[] = ['multi_match' => ['query' => $badKw, 'fields' => ['title.minimal', 'description.minimal'], 'operator' => 'and']];
        }
    }

    /* ---------- Date range (filter context — benefits from ES cache) ---------- */
    if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
        $filter[] = ['range' => ['publish_date' => ['gte' => $filters['start_date'], 'lte' => $filters['end_date']]]];
    }

    /* ---------- Geo / category filters ---------- */
    $states = normalize_filters_array($filters['state']);
    if (!empty($states)) $filter[] = ['terms' => ['state.keyword' => $states]];

    $cities = normalize_filters_array($filters['city']);
    if (!empty($cities)) $filter[] = ['terms' => ['city.keyword' => $cities]];

    $agencies = normalize_filters_array($filters['agency'], false);
    if (!empty($agencies)) $filter[] = ['terms' => ['agency_type.keyword' => $agencies]];

    $department = normalize_filters_array($filters['department']);
    if (!empty($department)) $filter[] = ['terms' => ['department.keyword' => normalize_filter_tender_types($department)]];

    $tender_type = tender_type_case_variants($filters['tender_type']);
    if (!empty($tender_type)) $filter[] = ['terms' => ['tender_type.keyword' => $tender_type]];

    if (!empty($filters['tender_value_from']) && $filters['tender_value_from'] > 0 && !empty($filters['tender_value_to']) && $filters['tender_value_to'] > 0) {
        $filter[] = ['range' => ['tender_value' => ['gte' => (float)($filters['tender_value_from'] ?? 0), 'lte' => (float)$filters['tender_value_to']]]];
    }

    /* ---------- Bool ---------- */
    $bool = [];
    if ($must)     $bool['must']     = $must;
    if ($filter)   $bool['filter']   = $filter;
    if ($must_not) $bool['must_not'] = $must_not;
    if ($should) { $bool['should'] = $should; $bool['minimum_should_match'] = 1; }

    return [
        'from'             => $from,
        'size'             => $size,
        'track_total_hits' => true,
        'query'            => $bool ? ['bool' => $bool] : ['match_all' => (object)[]],
        // 'sort'             => [['publish_date' => ['order' => 'desc']], ['_id' => ['order' => 'desc']]],
        '_source'          => ['title','ref_no','city','state','pincode','agency_type','publish_date','due_date','tender_value','tender_fee','tender_emd','department'],
    ];
}

function build_elastic_cms_query(array $filters, int $page = 1, int $size = 10): array
{
    $filters = with_filter_defaults($filters);
    $from = ($page - 1) * $size;

    $must = [];
    $filter = [];
    $must_not = [];
    $should = [];
    $sort = [];

    /* ---------- Exact match ---------- */
    if (!empty($filters['ref_no'])) {
        $must[] = ['term' => ['ref_no' => $filters['ref_no']]];
    }

    if (!empty($filters['tender_id'])) {
        $must[] = ['term' => ['tender_id' => $filters['tender_id']]];
    }

     /* ---------- Search Keyword ---------- */
    if (!empty($filters['search_keyword'])) {
        /*
          This handles the "search within results" scenario:
          The user already has a set of filtered tenders (via saved keywords),
          and now wants to strict-match a new phrase in Title/Description.
        */
        $searchKeyword = parseKeywords($filters['search_keyword']);
        if (!empty($searchKeyword)) {
            foreach ($searchKeyword as $keyword) {
                $must[] = build_phrase_match($keyword, [
                    'fields' => ['title.minimal', 'description.minimal']
                ]); 
            }
        }
    }

    /* ---------- Full text search ---------- */
    $allKwArray = [];
    if (!empty($filters['keyword'])) {
        $keywords = parseKeywords($filters['keyword']);
        if (!empty($keywords)) {
            foreach ($keywords as $kw) {
                // Use the new detailed query builder
                $should[] = buildDetailedKeywordQuery($kw);
                $allKwArray[] = $kw;
            }
        }
    }


   /* ---------- Tender Words ---------- */
    if (!empty($filters['words'])) {
        $wordsArray = parseWordsInput($filters['words']);
        if (!empty($wordsArray)) {
            foreach ($wordsArray as $word) {
                $should[] = buildDetailedWordsQuery($word);
                $allKwArray[] = $word;
            }
        }
    }

    /* ---------- Sorting for Keyword and Words ---------- */
    if (!empty($allKwArray)) {
        // Primary Sort: Sort by the index of the matched keyword (e.g., if "chair" is first, matches get score 0)
        $sortKeywords = buildKeywordPriority($allKwArray);
        $sort[] = [
            '_script' => [
                'type' => 'number',
                'script' => [
                    'lang'   => 'painless',
                    'source' => "
                        String title = '';
                        if (doc.containsKey('title.keyword') && doc['title.keyword'].size() > 0) {
                            title = doc['title.keyword'].value.toLowerCase();
                        } else if (params['_source'].containsKey('title')) {
                            title = params['_source']['title'].toString().toLowerCase();
                        }

                        if (title.length() > 0) {
                            for (int i = 0; i < params.keywords.length; i++) {
                                String kw = params.keywords[i];
                                
                                // 1. Direct contains (covers 'chair' -> 'chairs', 'air condition' -> 'air conditioner')
                                if (title.contains(kw)) {
                                    return i;
                                }

                                // 2. Handle 'sample' -> 'sampling' (dropping 'e')
                                if (kw.length() > 3 && kw.endsWith('e')) {
                                    String root = kw.substring(0, kw.length() - 1);
                                    if (title.contains(root)) {
                                        return i;
                                    }
                                }
                                
                                // 3. Handle 'y' -> 'ies' (e.g. 'supply' -> 'supplies')
                                if (kw.length() > 3 && kw.endsWith('y')) {
                                        String root = kw.substring(0, kw.length() - 1); // suppl
                                        if (title.contains(root)) {
                                            return i;
                                        }
                                }
                            }
                        }
                        return params.keywords.length;
                    ",
                    'params' => ['keywords' => $sortKeywords]
                ],
                'order' => 'asc'
            ]
        ];

        // Secondary Sort: Title ASC
        $sort[] = ['title.keyword' => ['order' => 'asc']];
    } else {
        $sort[] = ['publish_date' => ['order' => 'desc']];
    }

    /* ---------- NOT USED KEYWORDS (EXCLUDE) ---------- */
    if (!empty($filters['not_used_keywords']) && is_array($filters['not_used_keywords'])) {

        foreach ($filters['not_used_keywords'] as $badKw) {

            $badKw = trim($badKw);
            if ($badKw === '') continue;

            $must_not[] = [
                'multi_match' => [
                    'query'    => $badKw,
                    'fields'   => ['title.minimal', 'description.minimal'],
                    'operator' => 'and'
                ]
            ];
        }
    }

    /* ---------- Due Date range ---------- */
    if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
        $must[] = [
            'range' => [
                'due_date' => [
                    'gte' => $filters['start_date'],
                    'lte' => $filters['end_date']
                ]
            ]
        ];
    }

    /* ---------- Due Date range ---------- */
    if (!empty($filters['due_date'])) {
         $filter_due_date = explode(" ~ ", $filters['due_date']);
        $start_due_date = $filter_due_date[0];
        $timestamp1 = strtotime($start_due_date);
        $start_due_date = date("Y-m-d", $timestamp1);

        $end_due_date = $filter_due_date[1];
        $timestamp2 = strtotime($end_due_date);
        $end_due_date = date("Y-m-d", $timestamp2);
        $must[] = [
            'range' => [
                'due_date' => [
                    'gte' => $start_due_date,
                    'lte' => $end_due_date
                ]
            ]
        ];
    }

    /* ---------- Tender value range ---------- */
    if ($filters['tender_value_from'] !== '' && $filters['tender_value_from'] > 0 && $filters['tender_value_to'] !== '' && $filters['tender_value_to'] > 0) {
        $filter[] = [
            'range' => [
                'tender_value' => [
                    'gte' => (float)$filters['tender_value_from'],
                    'lte' => (float)$filters['tender_value_to']
                ]
            ]
        ];
    }

    /* ---------- IN filters ---------- */
    $states = normalize_filters_array($filters['state']);
    if (!empty($states)) {
        $filter[] = ['terms' => ['state.keyword' => $states]];
    }

    $cities = normalize_filters_array($filters['city']);
    if (!empty($cities)) {
        $filter[] = ['terms' => ['city.keyword' => $cities]];
    }

    // Agency filter
    $agencies = normalize_filters_array($filters['agency'], false);
    if (!empty($agencies)) {
        $filter[] = ['terms' => ['agency_type.keyword' => $agencies]];
    }

    // Department filter
    $department = normalize_filters_array($filters['department']);
    if (!empty($department)) {
        $normalizeDepartment = normalize_filter_tender_types($department);
        $filter[] = ['terms' => ['department.keyword' => $normalizeDepartment]];
    }

    // tender type filter
    $tender_type = tender_type_case_variants($filters['tender_type']);
    if (!empty($tender_type)) {
        $filter[] = ['terms' => ['tender_type.keyword' => $tender_type]];
    }

    /* ---------- Build BOOL safely ---------- */
    $bool = [];

    if ($must)   $bool['must'] = $must;
    if ($filter) $bool['filter'] = $filter;
    if ($must_not)  $bool['must_not'] = $must_not;
    if ($should) {
        $bool['should'] = $should;
        $bool['minimum_should_match'] = 1;
    }

    /* ---------- Final Query ---------- */
    return [
        'from' => $from,
        'size' => $size,
        'track_total_hits' => true,
        'query' => $bool
            ? ['bool' => $bool]
            : ['match_all' => (object)[]],
        'sort' => $sort

    ];
}

function build_elastic_admin_query(array $filters, int $page = 1, int $size = 10): array
{
    $filters = with_filter_defaults($filters);
    $from = ($page - 1) * $size;
    $filter = [];
    $should = [];
    $sort = [];

    // Normalize keyword
    $keyword = isset($filters['keyword']) ? trim(urldecode($filters['keyword'])) : '';

    // Date filter (non-scoring)
    if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
        $filter[] = [
            'range' => [
                'publish_date' => [
                    'gte' => $filters['start_date'],
                    'lte' => $filters['end_date']
                ]
            ]
        ];
    }
    
    /* ---------- Keyword-based search ---------- */
    if ($keyword !== '') {
     /* 🔥 Exact match FIRST (keyword fields) */
        $should[] = [
            'term' => [
                'tender_id' => [
                    'value' => $keyword,
                    'boost' => 500
                ]
            ]
        ];

        $should[] = [
            'term' => [
                'ref_no' => [
                    'value' => $keyword,
                    'boost' => 450
                ]
            ]
        ];

        /* ⚠️ Fallback only (partial / dirty data) */
        $should[] = [
            'wildcard' => [
                'tender_id' => [
                    'value' => '*' . $keyword . '*',
                    'boost' => 150
                ]
            ]
        ];

        $should[] = [
            'wildcard' => [
                'ref_no' => [
                    'value' => '*' . $keyword . '*',
                    'boost' => 120
                ]
            ]
        ];

        /* ---------- Text search ---------- */
        $should[] = [
            'match_phrase' => [
                'title' => [
                    'query' => $keyword,
                    'boost' => 40
                ]
            ]
        ];

        $should[] = [
            'multi_match' => [
                'query' => $keyword,
                'fields' => ['title^10', 'city^5', 'state^5'],
                'operator' => 'and'
            ]
        ];

        $sort[] = ['_score' => ['order' => 'desc']];
    } else {
        // No keyword: default sort
        $sort[] = ['publish_date' => ['order' => 'desc']];
    }

    /* ---------- Build BOOL query ---------- */
    $bool = [];

    if (!empty($filter)) {
        $bool['filter'] = $filter;
    }

    if (!empty($should)) {
        $bool['should'] = $should;
        $bool['minimum_should_match'] = 1;
    }

    return [
        'from' => $from,
        'size' => $size,
        'track_total_hits' => true,
        'query' => [
            'bool' => $bool
        ],
        'sort' => $sort
    ];
}

function build_elastic_client_query(array $filters, int $page = 1, int $size = 10): array
{
    $filters = with_filter_defaults($filters);
    $from = ($page - 1) * $size;

    $must = [];
    $filter = [];
    $must_not = [];
    $should = [];
    $sort = [];

    // Normalize search
    $search = isset($filters['search']) ? trim(urldecode($filters['search'])) : '';

    /* ==========================================================
       SEARCH STRING (tender_id / ref_no / free text)
    ========================================================== */
    if ($search !== '') {

        /*
          This handles the "search within results" scenario:
          The user already has a set of filtered tenders (via saved keywords),
          and now wants to strict-match a new phrase in Title/Description.
        */
        $searchKeyword = parseKeywords($search);
        if (!empty($searchKeyword)) {
            foreach ($searchKeyword as $keyword) {
                $must[] = [
                    'multi_match' => [
                        'query'    => $keyword,
                        'fields'   => ['title', 'description', 'tender_id', 'ref_no', 'agency_type'],
                        'operator' => 'and'
                    ]
                ];
            }
        }
    }        

    /* ---------- Full text search ---------- */
    $allKwArray = [];
    if (!empty($filters['keyword'])) {
        $keywords = parseKeywords($filters['keyword']);
        if (!empty($keywords)) {
            foreach ($keywords as $kw) {
                // Use the new detailed query builder
                $should[] = buildDetailedKeywordQuery($kw);
                $allKwArray[] = $kw;
            }
        }
    }

    /* ---------- Tender Words ---------- */
    if (!empty($filters['words'])) {
        $wordsArray = parseWordsInput($filters['words']);
        if (!empty($wordsArray)) {
            foreach ($wordsArray as $word) {
                $should[] = buildDetailedWordsQuery($word);
                $allKwArray[] = $word;
            }
        }
    }

    /* ---------- Sorting for Keyword and Words ---------- */
    if (!empty($allKwArray)) {
        // Primary Sort: Sort by the index of the matched keyword (e.g., if "chair" is first, matches get score 0)
        $sortKeywords = buildKeywordPriority($allKwArray);
        $sort[] = [
            '_script' => [
                'type' => 'number',
                'script' => [
                    'lang'   => 'painless',
                    'source' => "
                        String title = '';
                        if (doc.containsKey('title.keyword') && doc['title.keyword'].size() > 0) {
                            title = doc['title.keyword'].value.toLowerCase();
                        } else if (params['_source'].containsKey('title')) {
                            title = params['_source']['title'].toString().toLowerCase();
                        }

                        if (title.length() > 0) {
                            for (int i = 0; i < params.keywords.length; i++) {
                                String kw = params.keywords[i];
                                
                                // 1. Direct contains (covers 'chair' -> 'chairs', 'air condition' -> 'air conditioner')
                                if (title.contains(kw)) {
                                    return i;
                                }

                                // 2. Handle 'sample' -> 'sampling' (dropping 'e')
                                if (kw.length() > 3 && kw.endsWith('e')) {
                                    String root = kw.substring(0, kw.length() - 1);
                                    if (title.contains(root)) {
                                        return i;
                                    }
                                }
                                
                                // 3. Handle 'y' -> 'ies' (e.g. 'supply' -> 'supplies')
                                if (kw.length() > 3 && kw.endsWith('y')) {
                                        String root = kw.substring(0, kw.length() - 1); // suppl
                                        if (title.contains(root)) {
                                            return i;
                                        }
                                }
                            }
                        }
                        return params.keywords.length;
                    ",
                    'params' => ['keywords' => $sortKeywords]
                ],
                'order' => 'asc'
            ]
        ];

        // Secondary Sort: Title ASC
        $sort[] = ['title.keyword' => ['order' => 'asc']];
    } else {
        $sort[] = ['due_date' => ['order' => 'desc']];
    }    

    /* ==========================================================
       EXCLUDE KEYWORDS
    ========================================================== */
    if (!empty($filters['not_used_keywords']) && is_array($filters['not_used_keywords'])) {
        foreach ($filters['not_used_keywords'] as $badKw) {
            $badKw = trim($badKw);
            if ($badKw === '') continue;

            $must_not[] = [
                'multi_match' => [
                    'query'    => $badKw,
                    'fields'   => ['title.minimal', 'description.minimal'],
                    'operator' => 'and'
                ]
            ];
        }
    }

    /* ---------- Tender value range ---------- */
    if ($filters['tender_value_from'] !== '' && $filters['tender_value_from'] > 0 && $filters['tender_value_to'] !== '' && $filters['tender_value_to'] > 0) {
        $filter[] = [
            'range' => [
                'tender_value' => [
                    'gte' => (float)$filters['tender_value_from'],
                    'lte' => (float)$filters['tender_value_to']
                ]
            ]
        ];
    }

    /* ---------- IN filters ---------- */
     $states = normalize_filters_array($filters['state']);
    if (!empty($states)) {
        $filter[] = ['terms' => ['state.keyword' => $states]];
    }

    $cities = normalize_filters_array($filters['city']);
    if (!empty($cities)) {
        $filter[] = ['terms' => ['city.keyword' => $cities]];
    }

    // Agency filter
    $agencies = normalize_filters_array($filters['agency'], false);
    if (!empty($agencies)) {
        $filter[] = ['terms' => ['agency_type.keyword' => $agencies]];
    }

    // Department filter
    $department = normalize_filters_array($filters['department']);
    if (!empty($department)) {
        $normalizeDepartment = normalize_filter_tender_types($department);
        $filter[] = ['terms' => ['department.keyword' => $normalizeDepartment]];
    }

    // tender type filter
    $tender_type = tender_type_case_variants($filters['tender_type']);
    if (!empty($tender_type)) {
        $filter[] = ['terms' => ['tender_type.keyword' => $tender_type]];
    }

    /* ---------- Build BOOL safely ---------- */
    $bool = [];

    if ($must)   $bool['must'] = $must;
    if ($filter) $bool['filter'] = $filter;
    if ($must_not)  $bool['must_not'] = $must_not;
    if ($should) {
        $bool['should'] = $should;
        $bool['minimum_should_match'] = 1;
    }

    /* ---------- Final Query ---------- */
    return [
        'from' => $from,
        'size' => $size,
        'track_total_hits' => true,
        'query' => $bool
            ? ['bool' => $bool]
            : ['match_all' => (object)[]],
        'sort' => $sort

    ];
}


