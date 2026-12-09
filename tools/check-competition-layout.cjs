/** Verificación geométrica de vistas exportadas por FAB_LAYOUT_EXPORT; usa un navegador aislado y no modifica sesiones del usuario. */
const fs = require('node:fs');
const path = require('node:path');
const {spawn} = require('node:child_process');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..');
const directory = path.resolve(process.argv[2] || 'storage/framework/testing');
const profile = path.join(directory, `layout-browser-${process.pid}`);
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
const executable = process.env.EDGE_BINARY || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const processHandle = spawn(executable, ['--headless', '--disable-gpu', '--no-first-run', '--remote-debugging-port=0', `--user-data-dir=${profile}`], {windowsHide: true, stdio: 'ignore'});

/** Abre un canal de inspección exclusivamente contra la instancia local de prueba creada por este comando. */
async function connect() {
    let port;
    for (let attempt = 0; attempt < 100; attempt++) {
        try { port = fs.readFileSync(path.join(profile, 'DevToolsActivePort'), 'utf8').split('\n')[0]; break; }
        catch { await delay(100); }
    }
    assert.ok(port, 'No se inició el navegador de prueba');
    const targets = await (await fetch(`http://localhost:${port}/json/list`)).json();
    const socket = new WebSocket(targets.find(target => target.type === 'page').webSocketDebuggerUrl);
    await new Promise(resolve => socket.addEventListener('open', resolve, {once: true}));
    let sequence = 0;
    const requests = new Map();
    socket.addEventListener('message', event => {
        const result = JSON.parse(event.data), request = requests.get(result.id);
        if (!request) return;
        requests.delete(result.id);
        result.error ? request.reject(result.error) : request.resolve(result.result);
    });
    return {socket, send: (method, params = {}) => new Promise((resolve, reject) => {
        requests.set(++sequence, {resolve, reject});
        socket.send(JSON.stringify({id: sequence, method, params}));
    })};
}

/** Mide contratos visuales: encabezado de una línea, resultado central común, contenido íntegro y controles separados. */
function measure() {
    const errors = [];
    const viewport = document.querySelector('[data-competition-fit]');
    const bounds = viewport.getBoundingClientRect();
    const center = rect => rect.x + rect.width / 2;
    const middle = rect => rect.y + rect.height / 2;
    for (const card of viewport.querySelectorAll('.tc-match')) {
        const header = card.querySelector('.tc-versus');
        const home = header.querySelector('.competition-home'), away = header.querySelector('.competition-away');
        const score = header.querySelector('.competition-center').getBoundingClientRect();
        for (const team of [home, away]) {
            const range = document.createRange(); range.selectNodeContents(team);
            if (range.getClientRects().length !== 1 || Math.abs(middle(team.getBoundingClientRect()) - middle(score)) > .75) errors.push('Equipo fuera de la línea del resultado');
        }
        for (const row of card.querySelectorAll('.tc-rubber')) {
            const points = row.querySelector('.competition-center');
            if (!points) continue;
            if (Math.abs(center(points.getBoundingClientRect()) - center(score)) > .75) errors.push('Resultado de partida fuera del eje central');
            const left = row.querySelector('.competition-home').getBoundingClientRect();
            const right = row.querySelector('.competition-away').getBoundingClientRect();
            const value = points.getBoundingClientRect();
            const footer = row.querySelector('.tc-rubber-foot').getBoundingClientRect();
            if (left.right > value.left + .75 || value.right > right.left + .75 || right.right > footer.left + .75) errors.push('Nombres, puntajes o controles superpuestos');
            const labelRange = document.createRange(); labelRange.selectNodeContents(row.querySelector('.tc-rubber-head>div'));
            if (labelRange.getBoundingClientRect().right > left.left + .75) errors.push('Tipo de partida superpuesto al jugador');
            const controls = [...row.querySelectorAll('.tc-actions button, .tc-actions a')].map(element => element.getBoundingClientRect()).filter(rect => rect.width && rect.height);
            for (let index = 1; index < controls.length; index++) if (controls[index - 1].right > controls[index].left + .75) errors.push('Controles de partida superpuestos');
        }
    }
    return {errors, width: bounds.width, height: bounds.height, screenHeight: innerHeight, cards: viewport.querySelectorAll('.tc-match').length};
}

/** Ejecuta la matriz completa sobre las plantillas reales de Organización y publicación, con distintos tamaños de pantalla. */
(async () => {
    const {send, socket} = await connect();
    try {
        await send('Page.enable');
        await send('Emulation.setEmulatedMedia', {features: [{name: 'prefers-color-scheme', value: 'dark'}]});
        for (const kind of ['public', 'organization']) {
            let html = fs.readFileSync(path.join(directory, `team-layout-${kind}.html`), 'utf8').replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, '');
            if (kind === 'organization') html = `<html class="dark"><head><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="file:///${path.join(root, 'public/css/filament/filament/app.css').replaceAll('\\', '/')}"><style>body{margin:0;background:#0f172a;color:#eef4ff;font:1rem system-ui}header{display:none}</style></head><body>${html}</body></html>`;
            html += `<script>${fs.readFileSync(path.join(root, 'public/fab-competition-bracket-fit.js'), 'utf8')}</script>`;
            const fixture = path.join(directory, `team-layout-${kind}-check.html`);
            fs.writeFileSync(fixture, html);
            for (const [width, height] of [[1886, 977], [1440, 900], [1024, 768], [390, 844]]) {
                await send('Emulation.setDeviceMetricsOverride', {width, height, deviceScaleFactor: 1, mobile: width < 600});
                await send('Page.navigate', {url: `file:///${fixture.replaceAll('\\', '/')}`});
                await delay(250);
                await send('Runtime.evaluate', {expression: 'document.querySelectorAll("[data-team-phase-panel]").forEach(e=>e.hidden=e.dataset.teamPhasePanel!=="knockout");window.FabCompetitionBracketFit.refresh()'});
                await delay(100);
                const response = await send('Runtime.evaluate', {expression: `(${measure.toString()})()`, returnByValue: true});
                const result = response.result.value;
                console.log(`${kind} ${width}×${height}: ${JSON.stringify(result)}`);
                assert.equal(result.cards, 3);
                assert.deepEqual(result.errors, []);
                assert.ok(result.height >= height * .9 && result.height <= height);
                await send('Runtime.evaluate', {expression: 'document.querySelector("[data-competition-fit]").scrollIntoView()'});
                fs.writeFileSync(path.join(directory, `team-layout-${kind}-${width}.png`), Buffer.from((await send('Page.captureScreenshot')).data, 'base64'));
            }
        }
    } finally { await send('Browser.close'); socket.close(); }
})().catch(error => { console.error(error); processHandle.kill(); process.exitCode = 1; });
