/* Google Picker UI draft. Load only on a dedicated authenticated page.
   Configuration is supplied by the server; never persist access tokens in browser storage. */
(() => {
  "use strict";
  const config = document.querySelector("#tmi-picker-config");
  const form = document.querySelector("#tmi-picker-form");
  if (!config || !form) return;
  const status = document.querySelector("#tmi-picker-status");
  let ready = false;
  const buttons = [...form.querySelectorAll("button[data-slot]")];
  const say = (message) => { if (status) status.textContent = message; };
  buttons.forEach(b => { b.disabled = true; });
  if (!window.gapi || !/^\d+$/.test(config.dataset.appId || "") || !config.dataset.apiKey || !config.dataset.token) {
    say("Configuración del selector pendiente."); return;
  }
  const token = config.dataset.token;
  config.removeAttribute("data-token");
  window.gapi.load("picker", {callback: () => {
    ready = true;
    buttons.forEach(b => { b.disabled = false; });
    say("Selecciona la carpeta y los seis documentos.");
  }, onerror: () => say("No se pudo cargar Google Picker.")});
  buttons.forEach(button => button.addEventListener("click", () => {
    if (!ready) return;
    const slot = button.dataset.slot;
    if (!["parent","01","02","03","04","06","07"].includes(slot)) return;
    const field = form.elements.namedItem("resource[" + slot + "]");
    if (!field) return;
    const folder = slot === "parent";
    const view = new google.picker.DocsView(folder ? google.picker.ViewId.FOLDERS : google.picker.ViewId.DOCS);
    view.setMode(google.picker.DocsViewMode.LIST);
    view.setIncludeFolders(folder);
    view.setSelectFolderEnabled(folder);
    view.setMimeTypes(folder ? "application/vnd.google-apps.folder" : "application/vnd.google-apps.document");
    new google.picker.PickerBuilder()
      .setAppId(config.dataset.appId)
      .setDeveloperKey(config.dataset.apiKey)
      .setOAuthToken(token)
      .setOrigin(window.location.origin)
      .addView(view)
      .setCallback(data => {
        if (data.action !== google.picker.Action.PICKED) return;
        const item = data.docs && data.docs[0];
        if (!item || !/^[A-Za-z0-9_-]{10,200}$/.test(item.id || "")) {
          say("Selección no válida."); return;
        }
        field.value = item.id;
        const label = form.querySelector('[data-label="' + slot + '"]');
        if (label) label.textContent = item.name || "Archivo seleccionado";
        say("Selección registrada en pantalla; falta validarla en el servidor.");
      }).build().setVisible(true);
  }));
})();
