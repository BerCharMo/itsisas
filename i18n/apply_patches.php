<?php

/**
 * Idempotently apply the i18n overlay's hooks to upstream files.
 *
 * Upstream updates (git reset --hard) overwrite them, so this runs on every
 * container start and puts them back. The overlay itself is safe: it lives in
 * its own i18n/ directory, which no update touches.
 *
 *   functions/email.php  - translate the subject and body of every queued email
 *   cron/cron.php        - load the overlay in the cron process (PHP's
 *                          auto_prepend_file only applies to the web SAPI, and
 *                          jobs are require'd into this one process)
 *
 * Every hook is guarded by function_exists()/getenv() so a container running
 * with ITFLOW_I18N unset behaves exactly like stock ITFlow.
 */

$appDir = getenv('ITFLOW_APP_DIR') ?: '/var/www/html';
$appDir = rtrim($appDir, '/');
$overlay = getenv('ITFLOW_I18N') === 'es';

/** Insert $line after the first line containing $anchor. Returns 'applied', 'already' or 'missing'. */
function itflow_i18n_patch_after(string $src, string $anchor, string $line): array {
    if (str_contains($src, $line)) {
        return [$src, 'already'];
    }
    $lines = preg_split('/\R/', $src);
    if (!is_array($lines)) {
        return [$src, 'missing'];
    }
    $out = [];
    $status = 'missing';
    foreach ($lines as $l) {
        $out[] = $l;
        if ($status === 'missing' && str_contains($l, $anchor)) {
            $out[] = $line;
            $status = 'applied';
        }
    }
    return [rtrim(implode("\n", $out), "\n") . "\n", $status];
}

/** Insert $line right after the line that closes the call opened by $anchor. */
function itflow_i18n_patch_after_call(string $src, string $anchor, string $close, string $line): array {
    if (str_contains($src, $line)) {
        return [$src, 'already'];
    }
    $lines = preg_split('/\R/', $src);
    if (!is_array($lines)) {
        return [$src, 'missing'];
    }
    $out = [];
    $open = false;
    $status = 'missing';
    foreach ($lines as $l) {
        $out[] = $l;
        if ($status === 'missing' && str_contains($l, $anchor)) {
            $open = true;
            continue;
        }
        if ($open && str_contains($l, $close)) {
            $out[] = $line;
            $open = false;
            $status = 'applied';
        }
    }
    return [rtrim(implode("\n", $out), "\n") . "\n", $status];
}

$changed = false;

// Email subject and body - only worth doing when the overlay is on.
$emailFile = $appDir . '/functions/email.php';
if ($overlay && is_file($emailFile)) {
    $src = file_get_contents($emailFile);
    if ($src !== false) {
        [$src, $status] = itflow_i18n_patch_after($src, '$subject = emailFit($subject);',
            "    if (function_exists('itflow_i18n_text')) { \$subject = itflow_i18n_text(\$subject); }");
        if ($status === 'applied') {
            $changed = true;
        } elseif ($status === 'missing') {
            fwrite(STDERR, "i18n: subject anchor not found in functions/email.php\n");
        }
        [$src, $status] = itflow_i18n_patch_after_call($src, '$html = emailHtml(array_merge($email, [', '));',
            "        if (function_exists('itflow_i18n_html')) { \$html = itflow_i18n_html(\$html); }");
        if ($status === 'applied') {
            $changed = true;
        } elseif ($status === 'missing') {
            fwrite(STDERR, "i18n: emailHtml anchor not found in functions/email.php\n");
        }
        if ($changed && file_put_contents($emailFile, $src) === false) {
            fwrite(STDERR, "i18n: could not write functions/email.php\n");
        }
    }
}

// The cron process, where auto_prepend_file does not apply.
$cronFile = $appDir . '/cron/cron.php';
if ($overlay && is_file($cronFile)) {
    $src = file_get_contents($cronFile);
    if ($src !== false) {
        [$src, $status] = itflow_i18n_patch_after($src, 'require_once "../config.php";',
            'if (getenv(\'ITFLOW_I18N\') === \'es\' && is_file(\'/opt/itflow-i18n/translator.php\')) { require_once \'/opt/itflow-i18n/translator.php\'; }');
        if ($status === 'applied' && file_put_contents($cronFile, $src) !== false) {
            echo "i18n: cron hook applied\n";
        } elseif ($status === 'missing') {
            fwrite(STDERR, "i18n: config.php anchor not found in cron/cron.php\n");
        }
    }
}

if ($changed) {
    echo "i18n: email hooks applied\n";
}
