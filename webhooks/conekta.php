<?php
declare(strict_types=1);

/*
 * Webhook de Conekta. Registra en el panel de Conekta:
 *   https://puntobiker.com/webhooks/conekta.php
 * Toda la lógica (firma, confirmación con la API, idempotencia) está en includes/webhooks.php.
 */

const SIN_SESION = true;

require __DIR__ . '/../includes/bootstrap.php';

webhook_atender('conekta');
