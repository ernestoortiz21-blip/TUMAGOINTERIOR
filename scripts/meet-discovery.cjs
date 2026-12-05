// The caller supplies a metadata-only Drive connection and a private registry.
async function discoverMeet(root, list, publish) {
  const valid = id => typeof id === 'string' && /^[A-Za-z0-9_-]{10,200}$/.test(id);
  if (!valid(root)) throw new Error('Carpeta raíz no válida');
  const pending = [root], visited = new Set();
  let total = 0;
  while (pending.length) {
    const folder = pending.pop();
    if (visited.has(folder)) continue;
    visited.add(folder);
    for (const kind of ['folder', 'document']) {
      let token;
      const seen = new Set();
      do {
        const page = await list(folder, kind, token);
        if (!Array.isArray(page.results)) throw new Error('Listado incompleto');
        const files = [];
        for (const f of page.results) {
          if (!valid(f.id) || !f.parent_ids?.includes(folder)) continue;
          if (kind === 'folder') pending.push(f.id);
          else if (/transcri(?:pt|p[cç]|pci)/iu.test(f.title))
            files.push({id:f.id,name:f.title,modifiedTime:f.updated_at});
        }
        if(files.length) total += (await publish(files)).discovered;
        token=page.next_page_token;
        if(token && seen.has(token))throw new Error('Página repetida');
        seen.add(token);
      } while (token);
    }
  }
  return {folders:visited.size, discovered:total};
}
if(typeof module!=='undefined') module.exports=discoverMeet;
