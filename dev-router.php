<?php
// Solo para probar en la computadora (php -S). Imita las reglas de los .htaccess.
// No se publica: el .htaccess de la raíz lo bloquea y no se incluye al subir la web.
$ruta = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$prohibido = preg_match('#(^|/)\.(?!well-known(/|$))|^/(datos|inc)(/|$)|^/dev-router\.php$|^/admin/_|\.tmp$|^/(imagenes[ _-]de[ _-]los[ _-]productos|id[ _-]de[ _-]cliente|_[^/]*)(/|$)#i', $ruta)
    || preg_match('#(/error_log$|~$|\.(md|sql|sqlite|db|bak|old|orig|save|swp|swo|log|lock|zip|rar|7z|tar|gz|tgz|bz2|ini|conf|cfg|env|ya?ml|toml|json|pem|key|crt|p12|sh|inc|dist|phar|phtml)$|\.(bak|old|orig|save|copy|copia)\.[^./]*$)#i', $ruta)
    || (strpos($ruta, '/fotos/') === 0 && !preg_match('#^/fotos/[A-Za-z0-9_-]+\.webp$#', $ruta));
if ($ruta === '/sitemap.xml') { // igual que en el .htaccess
    require __DIR__ . '/sitemap.php';
    return true;
}
if ($prohibido) {
    http_response_code(403);
    echo 'Prohibido';
    return true;
}
return false;
