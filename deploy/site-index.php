<?php
/*
 * teams.meriity.com → the Meriity Teams app, which lives OUTSIDE the website folder:
 *
 *   domains/teams.meriity.com/
 *   ├── meriity-teams/   ← the app (code, .env, uploaded files)
 *   └── public_html/     ← only this file, .htaccess, and the css, js, fonts and logo
 *
 * deploy/install.sh puts this here. Don't edit it on the server; the next update replaces it.
 */

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$app = dirname(__DIR__).'/meriity-teams';

if (! is_file($app.'/vendor/autoload.php') || ! is_file($app.'/.env')) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Meriity Teams is not installed yet. Run meriity-teams/deploy/install.sh (see SETUP.md).');
}

if (file_exists($maintenance = $app.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $app.'/vendor/autoload.php';

(require_once $app.'/bootstrap/app.php')->handleRequest(Request::capture());
