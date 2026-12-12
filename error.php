<?php
declare(strict_types=1);

/*
 * Páginas de error propias (ErrorDocument en .htaccess): error.php?c=403|404|500
 */

require __DIR__ . '/includes/bootstrap.php';

$codigo = get_entero('c', 404);
pagina_error(in_array($codigo, [403, 404, 405, 500, 503], true) ? $codigo : 404);
