# Integración documental — configuración pendiente
Rama drive-expedientes. No habilita producción ni cobros.
1. Crear un cliente OAuth web separado en el proyecto Google Cloud existente, con redirección exacta https://tumagointerior.es/agenda-privada/?step=drive . No modificar el cliente Calendar.
2. Guardar su JSON como drive-oauth.json en el directorio privado .tmi-reservas, permisos 600. Nunca en GitHub ni public_html.
3. Tras revisión y despliegue autorizado, iniciar autorización desde el panel privado Google Drive. El token se guarda en drive-state.json, separado de Calendar.
4. El permiso drive.file no autoriza automáticamente archivos existentes por conocer sus IDs. Implementar selección explícita mediante Google Picker o un mecanismo equivalente soportado, y comprobar permisos, tipos y carpeta de destino. No ampliar a todo Drive por comodidad.
5. Validar acceso con datos ficticios. Mantener TMI_DRIVE_WORKER_APPROVED y TMI_DOCS_WORKER_APPROVED sin definir hasta revisar integridad, privacidad y recuperación de escrituras inciertas.
6. Las plantillas deben incorporar marcadores únicos compatibles con el módulo Docs, en copias de desarrollo. No modificar originales.
7. Pendiente: almacenamiento privado de selección, trabajador CLI, reconciliación, adaptación de plantillas, pruebas integrales y aprobación de proveedores. Los borradores de informes no se envían automáticamente.

## Picker (borrador conectado)
Habilitar Picker API en el mismo proyecto. Crear una clave de navegador restringida a Google Picker API y a los referentes HTTPS necesarios de la web y de docs.google.com según la documentación oficial. Guardar fuera de public_html, con modo 600, drive-picker.json con project_number (cadena numérica del proyecto) y browser_key (clave restringida). No guardar secretos en GitHub. Tras desplegar y autorizar Drive, abrir Google Drive > Seleccionar carpeta y plantillas; seleccionar las siete referencias, confirmar y guardar. Validar CSP y funcionamiento real antes de habilitar los trabajadores. No se ha comprobado todavía el acceso remoto ni la selección.
