<?php

/**
 * ITFlow i18n overlay - translation engine.
 *
 * This file is loaded from outside the upstream application tree (via PHP's
 * auto_prepend_file) so an upstream `git reset --hard` during updates never
 * deletes it. It only translates client-facing HTML and email text; agent and
 * admin screens stay in English unless the route allowlist is extended.
 */

function itflow_i18n_dict(): array {
    static $dict = null;
    if ($dict !== null) {
        return $dict;
    }
    $file = __DIR__ . '/es.json';
    $raw = is_file($file) ? file_get_contents($file) : false;
    $data = $raw ? json_decode($raw, true) : null;
    if (!is_array($data)) {
        $data = [];
    }
    $dict = [
        'exact' => is_array($data['exact'] ?? null) ? $data['exact'] : [],
        'prefix' => is_array($data['prefix'] ?? null) ? $data['prefix'] : [],
        'patterns' => [],
    ];
    foreach ((array) ($data['patterns'] ?? []) as $rule) {
        if (!is_array($rule) || empty($rule['en']) || empty($rule['es'])) {
            continue;
        }
        $parts = preg_split('/(\{\{[a-zA-Z0-9_]+\}\})/', (string) $rule['en'], -1, PREG_SPLIT_DELIM_CAPTURE);
        if (count($parts) < 2) {
            continue;
        }
        $regex = '';
        $vars = [];
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $regex .= preg_quote($part, '/');
            } else {
                $regex .= '(.+?)';
                $vars[] = trim($part, '{}');
            }
        }
        $dict['patterns'][] = [
            'regex' => '/^' . $regex . '$/u',
            'es' => str_replace('\\$', '$', preg_replace('/\{\{([a-zA-Z0-9_]+)\}\}/', '\\$$1', (string) $rule['es'])),
            'vars' => $vars,
        ];
    }
    return $dict;
}

/** Translate one plain-text fragment (exact match, then wildcard patterns, then sentence parts). */
function itflow_i18n_text(string $text): string {
    $trimmed = trim($text);
    if ($trimmed === '' || itflow_i18n_is_code($trimmed)) {
        return $text;
    }
    $dict = itflow_i18n_dict();

    // Keep the line's leading/trailing whitespace intact.
    $lead = substr($text, 0, strspn($text, " \t\r\n"));
    $tail = substr($text, strlen($text) - strspn(strrev($text), " \t\r\n"));
    if ($tail === false) {
        $tail = '';
    }

    // Exact full-fragment lookup first (the common case for labels and buttons).
    if (isset($dict['exact'][$trimmed])) {
        return $lead . $dict['exact'][$trimmed] . $tail;
    }
    foreach ($dict['patterns'] as $rule) {
        if (preg_match($rule['regex'], $trimmed, $m)) {
            $result = $rule['es'];
            foreach ($rule['vars'] as $i => $var) {
                $result = str_replace(['$' . ($i + 1), '$' . $var], $m[$i + 1], $result);
            }
            return $lead . $result . $tail;
        }
    }

    // A fragment with several sentences: translate each one we know.
    $sentences = preg_split('/((?<=[.!?])\s+)/u', $trimmed, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (is_array($sentences) && count($sentences) > 1) {
        $out = '';
        $changed = false;
        foreach ($sentences as $part) {
            if (trim($part) !== '' && isset($dict['exact'][trim($part)])) {
                $out .= $dict['exact'][trim($part)];
                $changed = true;
            } else {
                $out .= $part;
            }
        }
        if ($changed) {
            return $lead . $out . $tail;
        }
    }

    // Prefix rules for fragments that join to a PHP variable ("Hello " . $name . ",").
    foreach ($dict['prefix'] as $en => $es) {
        if (str_starts_with($trimmed, $en)) {
            return $lead . $es . substr($trimmed, strlen($en)) . $tail;
        }
    }

    return $text;
}

/** Rough guard so code, tokens, URLs and SQL are never translated. */
function itflow_i18n_is_code(string $text): bool {
    return $text === ''
        || preg_match('/[{}<>\\\\]|<\?|SELECT\s|INSERT\s|UPDATE\s|DELETE\s|function\s+\w+\(|=>|::/', $text) === 1
        || filter_var($text, FILTER_VALIDATE_EMAIL) !== false
        || preg_match('/^(?:https?:\/\/|\/|[0-9 .,:%$€£¥+\/-]+$)/i', $text) === 1
        || preg_match('/^[A-Za-z0-9_\/.-]+\.(?:php|js|css|json|png|jpg|svg|pdf|ico)$/i', $text) === 1;
}

/** Translate a handful of human-facing attributes: placeholder, title, alt, aria-label and submit values. */
function itflow_i18n_attributes(string $tag): string {
    $attrs = [];
    if (preg_match_all('/\s(placeholder|title|alt|aria-label)\s*=\s*"([^"]*)"/i', $tag, $m, PREG_SET_ORDER)) {
        foreach ($m as $match) {
            $attrs[$match[0]] = [$match[1], $match[2]];
        }
    }
    if (preg_match('/type\s*=\s*"(submit|button|reset)"/i', $tag) && preg_match('/\svalue\s*=\s*"([^"]*)"/', $tag, $v)) {
        $attrs[' value="' . $v[1] . '"'] = ['value', $v[1]];
    }
    foreach ($attrs as $needle => [$name, $value]) {
        if ($value === '') {
            continue;
        }
        $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $translated = itflow_i18n_text($decoded);
        if ($translated === $decoded) {
            continue;
        }
        $tag = str_replace(' ' . $name . '="' . $value . '"', ' ' . $name . '="' . htmlspecialchars($translated, ENT_NOQUOTES, 'UTF-8') . '"', $tag);
    }
    return $tag;
}

/** Translate text nodes in an HTML document, leaving tags, attributes and scripts untouched. */
function itflow_i18n_html(string $html): string {
    if ($html === '' || !function_exists('mb_check_encoding') || !mb_check_encoding($html, 'UTF-8')) {
        return $html;
    }
    // ITFlow's ticket email parser looks for this exact line above quoted replies.
    $marker = '##- Please type your reply above this line -##';
    if (str_contains($html, $marker)) {
        $html = str_replace($marker, "\x01ITFLOW_REPLY_MARKER\x02", $html);
    }

    $chunks = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($chunks)) {
        return $html;
    }
    $skip_depth = 0;
    foreach ($chunks as $i => $chunk) {
        if ($chunk === '') {
            continue;
        }
        if ($chunk[0] === '<') {
            if (preg_match('/^<(script|style|pre|code|textarea)\b/i', $chunk)) {
                $skip_depth++;
            } elseif (preg_match('/^<\/(script|style|pre|code|textarea)\s*>/i', $chunk) && $skip_depth > 0) {
                $skip_depth--;
            }
            if ($skip_depth === 0 && !str_starts_with($chunk, '<!--') && str_contains($chunk, '=')) {
                $chunks[$i] = itflow_i18n_attributes($chunk);
            }
            continue;
        }
        if ($skip_depth > 0 || trim($chunk) === '') {
            continue;
        }
        $decoded = html_entity_decode($chunk, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $translated = itflow_i18n_text($decoded);
        if ($translated !== $decoded) {
            $chunks[$i] = htmlspecialchars($translated, ENT_NOQUOTES, 'UTF-8');
        }
    }
    $out = implode('', $chunks);
    return str_replace("\x01ITFLOW_REPLY_MARKER\x02", $marker, $out);
}

/** Output-buffer callback: translate only successful client-facing HTML responses. */
function itflow_i18n_ob(string $buffer): string {
    $code = http_response_code();
    if ($buffer === '' || ($code !== false && $code !== 200)) {
        return $buffer;
    }
    // Apache adds the default text/html Content-Type after PHP finishes, so a
    // missing header here still means HTML; only reject explicit non-HTML types.
    $contentType = null;
    foreach (headers_list() as $header) {
        if (stripos($header, 'Content-Type:') === 0) {
            $contentType = $header;
        }
    }
    if ($contentType !== null && stripos($contentType, 'text/html') === false) {
        return $buffer;
    }
    // A JSON body that never set its own Content-Type must not be touched.
    if (preg_match('/^\s*[{[]/', $buffer)) {
        return $buffer;
    }
    return itflow_i18n_html($buffer);
}

/** Start buffering client-facing pages only. */
function itflow_i18n_start_capture(): void {
    $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
    $path = '/' . ltrim($path, '/');
    $allowed = $path === '/' || $path === '/index.php'
        || preg_match('#^/(?:login|join)[a-z0-9_]*\.php$#i', $path) === 1
        || preg_match('#^/(?:client|guest)/#i', $path) === 1;
    if (!$allowed) {
        return;
    }
    ob_start('itflow_i18n_ob', 0, PHP_OUTPUT_HANDLER_STDFLAGS);
}
