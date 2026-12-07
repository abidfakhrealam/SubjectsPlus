<?php
/**
 * Guides readable offline (4.8.8): the page shown when a page is not available without a connection, and the
 * list of guides kept on this device (filled by assets/js/public/sp-offline.js). Same for everyone, so the
 * service worker (subjects/sp-sw.js) can keep a copy. The page is in the active theme (pages/offline.php).
 */
require_once __DIR__ . '/../control/includes/theme-pages.php';
header( 'X-Robots-Tag: noindex' );
require sp_theme_page( 'offline.php' );
