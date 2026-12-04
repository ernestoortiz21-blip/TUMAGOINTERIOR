# Integración documental — configuración pendiente
Rama drive-expedientes. No habilita producción ni cobros.
1. Crear un cliente OAuth web separado en el proyecto Google Cloud existente, con redirección exacta https://tumagointerior.es/agenda-privada/?step=drive . No modificar el cliente Calendar.
2. Guardar su JSON como drive-oauth.json en el directorio privado .tmi-reservas, permisos 600. Nunca en GitHub ni public_html.
3. Tras revisión y despliegue autorizado, iniciar autorización desde el panel privado Google Drive. El token se guarda en drive-state.json, separado de Calendar.
4. El permiso drive.file no autoriza automáticamente archivos existentes por conocer sus IDs. Implementar selección explícita mediante Google Picker o un mecanismo equivalente soportado, y comprobar permisos, tipos y carpeta de destino. No ampliar a todo Drive por comodidad.
5. Validar acceso con datos ficticios. Mantener TMI_DRIVE_WORKER_APPROVED y TMI_DOCS_WORKER_APPROVED sin definir hasta revisar integridad, privacidad y recuperación de escrituras inciertas.
6. Las plantillas deben incorporar marcadores únicos compatibles con el módulo Docs, en copias de desarrollo. No modificar originales.
7. Pendiente: almacenamiento privado de selección, trabajador CLI, reconciliación, adaptación de plantillas, pruebas integrales y aprobación de proveedores. Los borradores de informes no se envían automáticamente.
