<?php

/*
 * Servidor de desenvolvimento (php artisan serve), igual ao IIS (public/web.config): só ARQUIVOS de public/ são
 * entregues direto; pastas (ex.: /oee/, que também tem os css/js do portal) vão para o Laravel. O original do
 * Laravel entregava a pasta public/oee no lugar da página inicial do portal.
 */
$publicPath = getcwd();

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');

if ($uri !== '/' && is_file($publicPath.$uri)) {
    return false;
}

file_put_contents('php://stdout', '['.date('D M j H:i:s Y').'] '.$_SERVER['REMOTE_ADDR'].':'.$_SERVER['REMOTE_PORT']
    .' ['.$_SERVER['REQUEST_METHOD']."] URI: {$uri}\n");

require_once $publicPath.'/index.php';
