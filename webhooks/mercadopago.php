<?php
declare(strict_types=1);

/*
 * Webhook de Mercado Pago. Registra en el panel de Mercado Pago:
 *   https://puntobiker.com/webhooks/mercadopago.php
 * Toda la lógica (firma, confirmación con la API, idempotencia) está en includes/webhooks.php.
 */

const SIN_SESION = true;

require __DIR__ . '/../includes/bootstrap.php';

webhook_atender('mercadopago');
