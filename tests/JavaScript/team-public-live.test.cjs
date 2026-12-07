const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname,'../../public/fab-team-public.js'),'utf8');
function page() {
    let time=0, responseStatus=200, calls=0;
    const intervals={}, events={}, dispatched=[];
    const slides=['a','b','c'].map(key=>({dataset:{teamSlide:key},hidden:false}));
    const root={dataset:{teamLiveUrl:'/live',rotationSeconds:'4'},innerHTML:'original',querySelectorAll(selector){return selector==='[data-team-slide]'?slides:[];}};
    const status={textContent:''};
    const document={hidden:false,getElementById(id){return id==='team-public-root'?root:status;},addEventListener(name,fn){events[name]=fn;},dispatchEvent(event){dispatched.push(event.type);}};
    vm.runInNewContext(source,{document,window:{addEventListener(name,fn){events[name]=fn;}},Date:{now:()=>time},AbortController,Event,
        setInterval(fn,ms){intervals[ms]=fn;},setTimeout(){return 1;},clearTimeout(){},
        fetch:async()=>{calls++;return {status:responseStatus,ok:responseStatus===200,json:async()=>({html:'actualizado',rotationSeconds:4})};}});
    return {root,status,slides,events,dispatched,document,refresh:()=>intervals[2000](),tick(ms){time+=ms;intervals[1000]();},setStatus(value){responseStatus=value;},calls:()=>calls};
}
test('actualiza automáticamente y conserva la pantalla de OBS entre consultas',async()=>{
    const view=page();
    assert.deepEqual(view.slides.map(slide=>slide.hidden),[false,true,true]);
    view.tick(4000);assert.deepEqual(view.slides.map(slide=>slide.hidden),[true,false,true]);
    await view.refresh();assert.equal(view.root.innerHTML,'actualizado');
    assert.deepEqual(view.slides.map(slide=>slide.hidden),[true,false,true]);
    assert.ok(view.dispatched.includes('team-public-updated'));
    const updates=view.dispatched.length;
    await view.refresh();
    assert.equal(view.dispatched.length,updates,'no reconstruye las pestañas si los datos no cambiaron');
    view.setStatus(500);await view.refresh();assert.equal(view.root.innerHTML,'actualizado');assert.equal(view.status.textContent,'Reconectando…');
});
test('respeta la visibilidad y retira una publicación deshabilitada',async()=>{
    const view=page();view.document.hidden=true;await view.refresh();assert.equal(view.calls(),0);
    view.document.hidden=false;view.setStatus(404);await view.refresh();assert.equal(view.root.textContent,'Esta vista ya no está publicada.');
    await view.refresh();assert.equal(view.calls(),1);
});
