# Newsletter propia: puesta en marcha en Hostinger

El código no requiere Brevo ni base de datos externa. Requiere hosting PHP 8.0+ con SimpleXML, mail(), cron y permiso de escritura fuera de public_html. El formulario solo se habilita cuando se ha configurado correctamente y el cron ha ejecutado en la última hora.

## Configuración privada (no subir a GitHub)
En el administrador de archivos, crear una carpeta .tmi-newsletter al mismo nivel que public_html (no dentro), permiso 0700. Dentro, crear config.json con permisos 0600. Ejemplo de estructura (los valores de muestra NO funcionan):
```json
{"enabled":true,"sender":"CORREO_REAL_DEL_DOMINIO","privacy_email":"CORREO_REAL_DE_CONTACTO","controller":"NOMBRE_LEGAL_DEL_RESPONSABLE","secret":"64_CARACTERES_HEXADECIMALES_ALEATORIOS"}
```
Generar el secreto en SSH con php -r 'echo bin2hex(random_bytes(32));' y no compartirlo. El remitente debe ser una dirección real autorizada de tumagointerior.es. Confirmar política del proveedor, SPF/DKIM/DMARC y adecuación de la información de privacidad (incluidos datos del responsable y prestadores) antes de activar. No publicar config.json, state.json ni direcciones de suscriptores. Hacer copias privadas protegidas.

## Cron
hPanel > Sitios web > Administrar > Tareas programadas (Cron). Tipo PHP. Ruta absoluta real que termine en /public_html/blog/newsletter.php. Programar cada 15 minutos. El primer arranque registra las entradas existentes sin enviarlas a suscriptores. Después, se descubren automáticamente las publicaciones nuevas del RSS. La salida muestra solo contadores, no correos ni tokens.

## Comprobar
1. Ejecutar el script por CLI y consultar la salida. php blog/newsletter.php --status muestra contadores y disponibilidad.
2. En la web, verificar el estado del formulario y suscribirse con una dirección propia de prueba. Comprobar llegada y confirmación; no enviar pruebas a lectores.
3. Probar una publicación nueva de prueba en un entorno separado con el RSS correspondiente. Verificar aviso, ausencia de duplicados en ejecuciones sucesivas y baja.
4. Si el PHP mail() no llega a la bandeja de entrada o el volumen crece, sustituir el transporte por SMTP autenticado o un servicio especializado. El límite interno es de 80 intentos por 24 horas y 8 por ejecución (Hostinger puede imponer límites adicionales compartidos con otros scripts). El éxito de mail() significa aceptación local, no entrega garantizada. Las solicitudes sin confirmar caducan en 7 días. Los intentos fallidos se reintentan hasta cinco veces. No hay seguimiento de aperturas ni panel público de datos.
5. Conservar este archivo y EDITORIAL.md como instrucciones. No activar ni anunciar el correo hasta completar estas comprobaciones.

## Seguridad
Las campañas de novedades solo se ejecutan por CLI. El POST de suscripción intenta entregar únicamente la confirmación correspondiente a la dirección solicitada y validada, con la misma cola, bloqueo y límites que el Cron. Ninguna URL permite iniciar campañas. Estado JSON con bloqueo exclusivo y escritura atómica, directorio fuera de la raíz pública, token aleatorio de confirmación y baja, límites de solicitudes por IP seudonimizada y campo señuelo. La suscripción se confirma por POST; baja elimina el correo y sus trabajos. Los identificadores de publicaciones no contienen datos personales. No publicar los datos de suscripción en el repositorio. Para campañas de mayor volumen, usar infraestructura dedicada y revisar cumplimiento y entregabilidad.

## Confirmación inmediata
La solicitud guarda primero el alta pendiente y después intenta enviar su propio correo mediante PHP mail(). Si el envío falla, la cola conserva la tarea para reintentos del Cron. No garantiza recepción instantánea; una aceptación local no confirma entrega. Los avisos de artículos siguen dependiendo del Cron (actualmente cada 30 minutos en Hostinger). No es necesario recrear la tarea.
