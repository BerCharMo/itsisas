<?php

/**
 * ITFlow i18n overlay entry point.
 * Loaded with PHP's auto_prepend_file when ITFLOW_I18N=es is set.
 */

if (getenv('ITFLOW_I18N') !== 'es') {
    return;
}

require_once __DIR__ . '/translator.php';

// The web SAPI buffers responses; cron and other CLI entry points only need
// the functions, so they load the translator themselves (i18n/apply_patches.php).
if (PHP_SAPI !== 'cli') {
    itflow_i18n_start_capture();
}
