<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

// Solo POST con CSRF.
post_exigir('index.php');

Auth::logout();
flash('exito', 'Cerraste sesión.');
redirigir('login.php');
