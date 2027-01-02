<?php
/**
 * Constants the plugin and WordPress define while running, so PHPStan can't find them.
 *
 * @package EverestForms
 */

define( 'EVF_ABSPATH', dirname( __DIR__, 2 ) . '/' );
define( 'EVF_PLUGIN_BASENAME', 'everest-forms/everest-forms.php' );
define( 'EVF_VERSION', '0.0.0' );
define( 'EVF_LOG_DIR', '/evf-logs/' );
define( 'EVF_SESSION_CACHE_GROUP', 'evf_session_id' );
define( 'EVF_TEMPLATE_DEBUG_MODE', false );
define( 'EVF_DEV', false );
define( 'COOKIEHASH', '' );
define( 'COOKIEPATH', '/' );
