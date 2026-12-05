const assert=require('node:assert/strict');
const discover=require('../scripts/meet-discovery.cjs');
(async()=>{
 const root='root-folder-fixture',sub='sub-folder-fixture', ids=new Set();
 const list=async(folder,kind,page)=>{
   if(kind==='folder' && folder===root)return {results:[{id:sub,parent_ids:[root]}]};
   if(kind==='document' && folder===sub && !page)return {results:[],next_page_token:'next'};
   if(kind==='document' && folder===sub)return {results:[{id:'doc-fixture-001',parent_ids:[sub],title:'Estudio del viernes - Transcripción',updated_at:'2026-12-05T19:00:00Z'}]};
   return {results:[]};
 };
 const save=async files=>{const before=ids.size;files.forEach(f=>ids.add(f.id));return {discovered:ids.size-before};};
 assert.deepEqual(await discover(root,list,save),{folders:2,discovered:1});
 assert.deepEqual(await discover(root,list,save),{folders:2,discovered:0});
 console.log('Recursión, paginación y segunda pasada correctas');
})().catch(e=>{console.error(e);process.exitCode=1;});
