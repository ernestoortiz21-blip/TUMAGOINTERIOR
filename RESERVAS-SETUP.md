# Agenda propia · Fase 1, exclusivamente Sandbox

La página /reservas-pruebas/ es un prototipo aislado, no enlazado desde la web pública, no indexable, sin reservas reales ni datos de consultantes. Solo permite una operación ficticia de 1 EUR en PayPal Sandbox. No existe opción Live en el código. Los enlaces actuales a Calendly y WhatsApp no se modifican.

Configuración privada en .tmi-reservas/config.json, carpeta hermana de public_html. Permisos 700 carpeta y 600 archivo; nunca introducir secretos en GitHub. PHP 8.1+ y cURL requeridos.

## Comprobar credenciales (sin crear orden ni cobrar)
Ejecutar por CLI: /usr/bin/php /home/u477772365/domains/tumagointerior.es/public_html/reservas-pruebas/index.php
El diagnóstico funciona con enabled=false, comprueba OAuth contra Sandbox y no imprime claves ni token. Salida esperada: PayPal Sandbox: CONEXION CORRECTA. Si aparece aviso de permisos, corregirlos antes de seguir.

## Prueba interactiva posterior
Solo después del diagnóstico: añadir sandbox_test_key (secreto aleatorio de al menos 32 caracteres, por ejemplo 64 hex) al config privado y cambiar enabled a true. Acceder a /reservas-pruebas/ y desbloquear con esa clave. Utilizar exclusivamente un comprador ficticio de Sandbox diferente del vendedor. No usar datos de tarjetas reales. Crear orden, aprobar en PayPal Sandbox, volver y verificar/capturar en servidor. La orden está ligada a la sesión del navegador y se verifica referencia, moneda, importe y captura completada. Reiniciar después y volver a desactivar. Sin persistencia de reservas reales.

## Pendiente antes de producción
Definir tarifas, horario real, intervalos y bloqueos; persistencia privada con transacciones y restricciones de solapamiento, expiración de retenciones y reconciliación de pagos; verificación de webhooks, idempotencia durable, reembolsos, cancelaciones y reprogramación; sincronización de Google Calendar, Meet y avisos; panel privado, privacidad, condiciones y seguridad; pruebas de concurrencia, errores, pagos pendientes y recuperación. Revisar requisitos de privacidad y protección de datos. No activar pagos reales ni sustituir Calendly hasta validar todo.
