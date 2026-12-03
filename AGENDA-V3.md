# Agenda privada 3.0
- Vista del consultante: /agenda-privada/. Gestión separada visualmente en /agenda-privada/?view=admin. Ambas siguen protegidas por la clave de pruebas existente; no constituyen roles independientes de producción.
- Flujo: servicio, fecha, hora, Siguiente, perfil ficticio predefinido, consentimiento de simulación, confirmación y referencia. No se guardan nombres/correos/teléfonos reales ni se envían mensajes.
- Zona horaria: conversión de instantes mediante DateTimeZone; detección del navegador cuando la zona está en la lista, o selección manual. Fechas de calendario en Madrid, con aviso de cambio de día. La lógica de disponibilidad continúa en Madrid.
- Se conserva calendar-preview.json, el bloqueo exclusivo y el control de solapamiento. Las reservas previas sin perfil siguen siendo válidas.
- Pruebas: acceder; seleccionar una fecha y hora libre; Siguiente; confirmar perfil ficticio; comprobar referencia; visitar gestión; verificar que se conserva al recargar, cambiar de servicio, liberar el horario. Cambiar a Colombia y verificar la conversión; probar móvil.
- Pendiente: pruebas en Hostinger, integración de PayPal con órdenes persistentes y retenciones, calendario externo y Meet, emails, cancelaciones/reprogramación, privacidad, precios y seguridad independiente de gestión. Calendly y pagos públicos permanecen intactos.
