# Agenda — restauración y migración controlada
Estado: procedimiento pendiente de ejecución. No autoriza producción.

## 1. Preparación
- Mantener payments_enabled=false y private_pilot=false durante las pruebas. No definir TMI_PUBLIC_CONTROLLER_APPROVED.
- Confirmar MFA en Hostinger, GitHub, Google y PayPal; rotar secretos que se hayan compartido. No guardar secretos en GitHub ni en capturas.
- Guardar el commit desplegado y comprobar que la web actual y Calendly funcionan.
- Confirmar que .tmi-reservas está fuera de public_html, con modo 700; archivos privados modo 600, sin enlaces simbólicos.

## 2. Copia de respaldo y restauración
- Usar las herramientas de copia de Hostinger y comprobar explícitamente si incluyen .tmi-reservas (no asumirlo).
- Exportar una copia cifrada de los registros y configuración privada a almacenamiento autorizado, fuera de public_html. Obtener copia consistente bajo bloqueo de aplicación o con todos los procesos de escritura detenidos; evitar copiar mientras el cron o una captura esté activa.
- Separar credenciales de las copias de datos cuando sea posible. Registrar fecha, versión, responsable, ubicación segura y plazo de conservación, sin secretos.
- Restaurar primero en un entorno aislado que no tenga acceso a credenciales reales, correo, Google ni PayPal. Usar datos ficticios para pruebas funcionales. No sobreescribir producción.
- Comprobar JSON, referencias únicas, importes, estados, permisos, integridad de contratos y recuperación de registros. No enviar correos, crear eventos ni capturar pagos al restaurar.
- Antes de una eventual restauración de producción, conciliar los movimientos posteriores a la copia con PayPal y Calendar; no borrar pagos ni repetir capturas.
- Solo marcar security_reviewed tras verificar restauración y controles, con evidencia fechada.

## 3. Migración desde Calendly
- Inventariar todas las citas futuras de Calendly, incluso las pendientes de reprogramación o cancelación; registrar referencias en almacenamiento privado, nunca GitHub.
- Confirmar que cada cita existente bloquea el calendario principal de Google; no importar duplicados ni emitir nuevos correos.
- Mantener citas existentes y sus enlaces de reunión. Gestionar modificaciones de reservas antiguas en el sistema de origen.
- Verificar flujo comercial y legal, política de datos, fiscalidad, entrega de confirmación y recordatorios, casos de expiración y pago incierto, y límites de abuso.
- Antes de cambiar enlaces, suspender nuevas reservas de Calendly y esperar que concluyan sus procesos de contratación pendientes. Reconciliar citas y comprobar disponibilidad de nuevo. Evitar dos agendas que permitan reservar el mismo horario.
- Habilitar la nueva agenda solo tras aprobación explícita, con configuración de producción y monitorización. Cambiar enlaces de inicio, páginas de servicios y botones móviles juntos.
- Si hay una incidencia: cerrar nuevas contrataciones del sistema nuevo, conservar acceso a recibos y conciliación de pagos pendientes; verificar que todas las nuevas citas bloquean Google antes de volver a Calendly. No restaurar un registro antiguo sobre pagos posteriores.
- Solo marcar migration_reviewed tras inventario y ensayo de reversión documentados.

## 4. Evidencia mínima
Fecha y responsable; commit; resultado de restauración aislada; resultado de preflight; prueba de disponibilidad con citas antiguas; ensayo de cierre/reapertura; incidencias pendientes. Mantener el lanzamiento bloqueado mientras falte evidencia.

## Actualización del alcance de migración
El titular informa de que no tiene citas en Calendly y solicita migración directa sin copia de Calendly. No se requiere exportación ni importación de citas antiguas. Antes del cambio, confirmar que no quedan procesos de contratación abiertos y suspender nuevas reservas de Calendly. Esta decisión no sustituye la verificación de seguridad y recuperación del nuevo sistema, que contiene configuración privada y registros de pagos de prueba. No se considera evidencia de restauración ni aprobación de los demás requisitos.

## 5. Conmutación de enlaces preparada
Los botones comerciales de inicio, Tarot, Registros y Umbral pasan por /reservas/?step=entry&service=... . Por defecto, la entrada redirige al destino anterior: Calendly para Tarot y Registros; WhatsApp para Umbral. No abre un cuadro incrustado. No se autoriza el lanzamiento por haber desplegado estos enlaces.

La configuración privada release-agenda.json puede contener website_booking_target: "legacy" (predeterminado). El cambio futuro a "commercial" exige además el desbloqueo explícito de código, public_enabled, todas las revisiones registradas, PayPal Live habilitado, fulfillment_enabled y el contrato aprobado. No activar estos indicadores como prueba ficticia. Si la entrada comercial está bloqueada, el gateway presenta mantenimiento y no deriva automáticamente a Calendly. Para volver al proveedor antiguo, verificar primero la disponibilidad y los pagos pendientes antes de cambiar el destino de forma expresa.

Comprobar después del despliegue (sin cobros): los tres enlaces de entrada, su redirección al proveedor anterior, las tres vistas previas y el panel release-check. La validación HTTP de CI no sustituye la comprobación en Hostinger.