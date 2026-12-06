# Cola de entrega documental

La entrega requiere aprobación operativa expresa, revisión humana por informe y tres permisos independientes. Preparar la configuración con la entrega desactivada:

- En la carpeta privada del dominio (0700), el archivo regular report-delivery-enabled.json (0600) debe empezar con `{"enabled":false}`. Configuraciones antiguas con solo `{"enabled":true}` siguen bloqueadas.
- En el SMTP privado existente, el booleano report_delivery_enabled ausente o false bloquea los informes. Conservar todas las demás opciones. El transporte comprueba este indicador de nuevo antes de enviar.
- La invocación por CLI solo autoriza el transporte si TMI_REPORT_TRANSPORT_RELEASE vale exactamente 1. Para revisar el bloqueo, usar 0.

Propuesta de Cron cada cinco minutos, pendiente de aprobación y sin instalar:

```cron
*/5 * * * * TMI_REPORT_TRANSPORT_RELEASE=0 /usr/bin/php "$HOME/domains/tumagointerior.es/public_html/agenda-privada/index.php" --report-queue
```

En hPanel, introducir la frecuencia y el comando en sus campos separados. Para habilitar el transporte se requieren los dos booleanos privados, el valor 1 en la invocación por CLI y una política de liberación válida. Para suspender, desactivar el indicador privado. Un envío ya aceptado por SMTP no se puede retirar. Ante attempted o uncertain, conciliar el resultado antes de cualquier intervención. La aceptación SMTP no confirma la recepción en el buzón.

Ejecutar `php tests/report-storage.php` para comprobar un PDF ficticio sin servicios externos y `php agenda-privada/check-offline.php` en una copia aislada para validar sincronización, aprobación, revocación y reclamación única.

## Activación segura, sin arrastrar entregas anteriores

1. Verificar el circuito de revisión en Gestión → Expedientes: devolver para corrección, sincronizar una versión nueva, aprobar el contenido y el PDF exactos y autorizar individualmente el envío. El modo de prueba no evita ninguna de esas comprobaciones.
2. Para la prueba programada, usar únicamente un expediente de control aislado que cumpla las validaciones del flujo y que tenga como consultante el buzón de pruebas autorizado. Confirmar expresamente los datos ficticios. Guardar la política privada desde el servidor, con `enabled: true`, `mode: "pilot"`, `approved_after` en segundos Unix, `reference` con el identificador de 24 caracteres y `recipient_sha256` como SHA-256 del correo exacto ya asociado a ese expediente. No incluir ninguna de estas referencias reales en GitHub. Establecer el corte **antes** de autorizar la entrega de esa versión en el panel. El piloto no procesa ningún otro expediente.
3. Verificar el resultado de la tarea de Hostinger y la llegada del PDF en el buzón de prueba. Deshabilitar el piloto al terminar. Si el resultado es incierto, no reintentar sin conciliar. No habilitar el envío general basándose solo en aceptación SMTP.
4. Después de validar y obtener autorización operativa, cambiar la política a `mode: "approved_only"`, con un corte nuevo, explícito y no futuro. No se envían aprobaciones anteriores al corte; deben revisarse deliberadamente. Sigue siendo necesario aprobar y autorizar cada PDF exacto y verificar el consentimiento y destinatario vigentes.

Este ajuste no habilita ningún servicio por defecto, no modifica reservas ni pagos, y no instala tareas en Hostinger. Se aplica al flujo comercial de Registros Akáshicos; la pantalla de sesiones externas de Meet no usa esta cola. La detección de sesiones y el procesamiento de documentos son etapas distintas.
