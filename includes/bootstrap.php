<?php
/**
 * Common bootstrap for portal pages.
 * Starts a hardened session, loads config/auth/helpers, sends security headers.
 */

require_once __DIR__ . '/security.php';

portal_load_dotenv(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');
portal_session_start();
portal_security_headers();

require_once __DIR__ . '/cookies.php';
portal_handle_cookie_choice();
require_once __DIR__ . '/analytics.php';

require_once dirname(__DIR__) . '/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/portal_assets.php';
