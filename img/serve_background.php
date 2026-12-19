<?php
/**
 * Serve the scene background through PHP so CSS can load it even when
 * Apache hotlink rules block direct image requests with empty Referer.
 */
require_once dirname(__DIR__) . '/includes/background_image.php';
portal_serve_background();
