const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname, '../../public/fab-team-competition.js'), 'utf8');

function browser(saved = new Map()) {
    const handlers = {}, hooks = {};
    const root = { dataset: {teamCompetitionTabs:'competition-1'}, querySelectorAll(selector) {return lists[selector] || [];} };
    function button(kind, value) {
        return {dataset:{[kind]:value}, attributes:{}, setAttribute(key,value){this.attributes[key]=value;}, hasAttribute(name){return name === (kind==='teamPhase'?'data-team-phase':'data-team-zone');},
            closest(selector){return selector==='[data-team-competition-tabs]' ? root : selector==='[role="tablist"]' ? {querySelectorAll(){return kind==='teamPhase'?phases:zones;}} : this;}, focus(){this.focused=true;}};
    }
    const phases = ['zones','knockout'].map(value=>button('teamPhase',value));
    const zones = ['a','b','c'].map(value=>button('teamZone',value));
    const panels = ['zones','knockout'].map(value=>({dataset:{teamPhasePanel:value}}));
    const zonePanels = ['a','b','c'].map(value=>({dataset:{teamZonePanel:value}}));
    const lists = {'[data-team-phase]':phases,'[data-team-zone]':zones,'[data-team-phase-panel]':panels,'[data-team-zone-panel]':zonePanels};
    const document = {readyState:'complete', querySelectorAll(){return [root];}, addEventListener(event,callback){handlers[event]=callback;}};
    const window = {Livewire:{hook(event,callback){hooks[event]=callback;}}};
    vm.runInNewContext(source,{window,document,sessionStorage:{getItem:key=>saved.get(key),setItem:(key,value)=>saved.set(key,value)}});
    return {root,phases,zones,panels,zonePanels,saved,click:button=>handlers.click({target:button}),refresh:()=>hooks.morphed(),key:(button,key)=>handlers.keydown({target:button,key,preventDefault(){}})};
}

test('separa fases y muestra sólo la zona elegida, conservando la selección al refrescar y recargar',()=>{
    const view=browser();
    assert.deepEqual(view.panels.map(panel=>panel.hidden),[false,true]);
    assert.deepEqual(view.zonePanels.map(panel=>panel.hidden),[false,true,true]);
    view.click(view.zones[1]);
    assert.deepEqual(view.zonePanels.map(panel=>panel.hidden),[true,false,true]);
    view.click(view.phases[1]);
    assert.deepEqual(view.panels.map(panel=>panel.hidden),[true,false]);
    view.panels[0].hidden=false;view.refresh();
    assert.equal(view.panels[0].hidden,true);
    const reloaded=browser(view.saved);
    assert.deepEqual(reloaded.panels.map(panel=>panel.hidden),[true,false]);
    reloaded.click(reloaded.phases[0]);
    assert.deepEqual(reloaded.zonePanels.map(panel=>panel.hidden),[true,false,true]);
});

test('permite cambiar de zona con teclado y recupera una selección válida si se retira una zona',()=>{
    const view=browser();
    view.key(view.zones[0],'ArrowRight');
    assert.equal(view.zones[1].attributes['aria-selected'],'true');
    assert.equal(view.zones[1].focused,true);
    view.key(view.zones[1],'End');
    assert.equal(view.zones[2].attributes['aria-selected'],'true');
    view.zones.pop();view.zonePanels.pop();view.refresh();
    assert.deepEqual(view.zonePanels.map(panel=>panel.hidden),[false,true]);
});

test('la navegación pública no modifica las pestañas administradas por Livewire',()=>{
    const view=browser();
    view.root.dataset.teamNavigation='server';
    view.panels[0].hidden=true;view.panels[1].hidden=false;
    view.click(view.phases[0]);view.refresh();
    assert.deepEqual(view.panels.map(panel=>panel.hidden),[true,false]);
});
