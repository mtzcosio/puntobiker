<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Los scripts de database/ y tests/ responden 404 fuera de CLI.

/** @return list<string> */
function scripts_solo_cli(): array
{
    $lista = array_merge(glob(RAIZ . '/database/*.php') ?: [], glob(RAIZ . '/tests/*.php') ?: []);
    // Database.php es una librería (solo define la clase): no es un script ejecutable.
    return array_values(array_filter($lista, static fn (string $f): bool => basename($f) !== 'Database.php'));
}

prueba('Todos los scripts empiezan con la guarda PHP_SAPI !== \'cli\' → 404', function (): void {
    foreach (scripts_solo_cli() as $f) {
        $codigo = (string) file_get_contents($f);
        $patron = "/^<\\?php\\s+declare\\(strict_types=1\\);\\s+if \\(PHP_SAPI !== 'cli'\\) \\{\\s+http_response_code\\(404\\);\\s+exit;/";
        afirmar((bool) preg_match($patron, $codigo), 'sin guarda al inicio: ' . basename($f));
    }
});

prueba('Ejecutados por CGI (como en un servidor web) devuelven 404 sin salida', function (): void {
    $cgi = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'php-cgi.exe' : 'php-cgi');
    if (!is_file($cgi)) {
        throw new FalloPrueba('No se encontró php-cgi junto a ' . PHP_BINARY . ' (la guarda estática sí se verificó).');
    }
    foreach (scripts_solo_cli() as $f) {
        $entorno = getenv() + [
            'REDIRECT_STATUS' => '200', 'GATEWAY_INTERFACE' => 'CGI/1.1', 'REQUEST_METHOD' => 'GET',
            'SCRIPT_FILENAME' => $f, 'SCRIPT_NAME' => '/' . basename($f), 'SERVER_PROTOCOL' => 'HTTP/1.1',
            'QUERY_STRING' => '', 'REMOTE_ADDR' => '127.0.0.1',
        ];
        $p = proc_open([$cgi], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias, null, $entorno);
        afirmar(is_resource($p), 'no se pudo lanzar php-cgi');
        fclose($tuberias[0]);
        $salida = (string) stream_get_contents($tuberias[1]);
        fclose($tuberias[1]);
        fclose($tuberias[2]);
        proc_close($p);
        afirmar(stripos($salida, 'Status: 404') !== false, basename($f) . ' no respondió 404: ' . substr($salida, 0, 120));
        $cuerpo = trim((string) substr($salida, (int) strpos($salida, "\r\n\r\n")));
        afirmar($cuerpo === '', basename($f) . ' produjo salida');
    }
});

prueba('.htaccess bloquea database/, includes/, tests/ y app/Core/', function (): void {
    $raiz = (string) file_get_contents(RAIZ . '/.htaccess');
    afirmar(str_contains($raiz, 'database|includes|tests|storage|app/Core'));
    afirmar(str_contains($raiz, 'Options -Indexes'));
    foreach (['database', 'includes', 'tests', 'storage', 'app/Core'] as $d) {
        afirmar(str_contains((string) @file_get_contents(RAIZ . "/{$d}/.htaccess"), 'Require all denied'), $d);
    }
});
