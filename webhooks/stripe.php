<?php
declare(strict_types=1);

/*
 * Webhook de Stripe. Registra en el panel de Stripe:
 *   https://puntobiker.com/webhooks/stripe.php
 * Toda la lógica (firma, confirmación con la API, idempotencia) está en includes/webhooks.php.
 */

const SIN_SESION = true;

require __DIR__ . '/../includes/bootstrap.php';

webhook_atender('stripe');
