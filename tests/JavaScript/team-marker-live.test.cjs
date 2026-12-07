const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname, '../../public/fab-team-marker-live.js'), 'utf8');

function page() {
    const classes = () => {
        const values = new Set();
        return { contains: key => values.has(key), add: key => values.add(key), remove: key => values.delete(key), toggle(key, on) { on ? values.add(key) : values.delete(key); } };
    };
    const fields = [0, 1].map(side => ({dataset:{teamScore:String(side)},textContent:'0',classList:classes()}));
    const status = {textContent:'Llamado'};
    const rubber = {dataset:{teamAssignment:'one'},classList:classes(),querySelectorAll:()=>fields,querySelector:()=>status};
    const pending = {dataset:{teamAssignment:''},classList:classes(),querySelectorAll(){throw new Error('No debe tocar partidas sin envío');}};
    const aggregate = {textContent:'Llamado',classList:classes()};
    const match = {classList:classes(),querySelector(selector){return selector==='[data-team-encounter-status]' ? aggregate : selector==='.tc-rubber.is-live' && rubber.classList.contains('is-live') ? rubber : null;}};
    const root = {dataset:{teamLiveModality:'3'},querySelectorAll(selector){return selector==='[data-team-assignment]' ? [rubber,pending] : [match];}};
    const events = {}, hooks = {};
    vm.runInNewContext(source, {document:{querySelectorAll:()=>[root],addEventListener(){}},window:{addEventListener(name, handler){events[name]=handler;},Livewire:{hook(name, handler){hooks[name]=handler;}}}});
    return {fields,status,aggregate,rubber,refresh:()=>hooks.morphed(),update:(modalityId, scores)=>events['team-marker-live']({detail:{modalityId,scores}})};
}

test('actualiza sólo los puntos y el estado de la partida y conserva los datos al cambiar de pestaña', () => {
    const view = page();
    view.update(3,{one:{status:'in_progress',points:[35,22]}});
    assert.deepEqual(view.fields.map(node=>node.textContent),['35','22']);
    assert.equal(view.status.textContent,'En juego');
    assert.equal(view.aggregate.textContent,'En juego');
    assert.equal(view.rubber.classList.contains('is-live'),true);
    assert.equal(view.fields.every(node=>node.classList.contains('is-live')),true);
    view.fields[0].textContent='anterior';view.refresh();
    assert.equal(view.fields[0].textContent,'35');
    view.update(9,{one:{status:'in_progress',points:[99,99]}});
    assert.equal(view.fields[0].textContent,'35');
});

test('ignora puntajes inválidos y no pisa resultados ya confirmados', () => {
    const view = page();
    view.update(3,{one:{status:'in_progress',points:['35',22]}});
    assert.deepEqual(view.fields.map(node=>node.textContent),['0','0']);
    view.rubber.classList.add('is-completed');
    view.update(3,{one:{status:'in_progress',points:[35,22]}});
    assert.deepEqual(view.fields.map(node=>node.textContent),['0','0']);
});
