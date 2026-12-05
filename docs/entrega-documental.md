# Cola de entrega documental

La entrega requiere aprobación operativa expresa, revisión humana por informe y tres permisos independientes. Preparar la configuración con la entrega desactivada:

- En la carpeta privada del dominio (0700), el archivo regular report-delivery-enabled.json (0600) admite el contenido `{"enabled":false}`.
- En el SMTP privado existente, el booleano report_delivery_enabled ausente o false bloquea los informes. Conservar todas las demás opciones. El transporte comprueba este indicador de nuevo antes de enviar.
- La invocación por CLI solo autoriza el transporte si TMI_REPORT_TRANSPORT_RELEASE vale exactamente 1. Para revisar el bloqueo, usar 0.

Propuesta de Cron cada cinco minutos, pendiente de aprobación y sin instalar:

```cron
*/5 * * * * TMI_REPORT_TRANSPORT_RELEASE=0 /usr/bin/php "$HOME/domains/tumagointerior.es/public_html/agenda-privada/index.php" --report-queue
```

En hPanel, introducir la frecuencia y el comando en sus campos separados. Al autorizar producción, los dos booleanos privados deben valer true y el valor en el comando debe ser 1. Para suspender, desactivar el indicador privado. Un envío ya aceptado por SMTP no se puede retirar. Ante attempted o uncertain, conciliar el resultado antes de cualquier intervención. La aceptación SMTP no confirma la recepción en el buzón.

Ejecutar `php tests/report-storage.php` para comprobar un PDF ficticio sin servicios externos y `php agenda-privada/check-offline.php` en una copia aislada para validar sincronización, aprobación, revocación y reclamación única.
