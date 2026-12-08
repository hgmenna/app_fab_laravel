/** Presentación incremental de puntajes: consume eventos de Livewire sin guardar resultados desde el navegador. */
(() => {
    if (window.fabTeamMarkerLive) return;
    window.fabTeamMarkerLive = true;
    const latest = new Map();
    /** Aplica la última lectura a partidas vigentes y conserva los controles y la navegación del documento. */
    function render() {
        document.querySelectorAll('[data-team-live-modality]').forEach(root => {
            const scores = latest.get(String(root.dataset.teamLiveModality));
            if (!scores) return;
            root.querySelectorAll('[data-team-assignment]').forEach(rubber => {
                if (rubber.classList.contains('is-completed')) return;
                const score = scores[rubber.dataset.teamAssignment];
                if (!score || !Array.isArray(score.points) || score.points.length !== 2 || !score.points.every(Number.isInteger)) return;
                const live = score.status === 'in_progress';
                rubber.querySelectorAll('[data-team-score]').forEach(node => { node.textContent = String(score.points[Number(node.dataset.teamScore)]); node.classList.toggle('is-live', live); node.classList.remove('is-set-winner'); });
                rubber.classList.toggle('is-live', live);
                rubber.classList.toggle('is-called', !live);
                const status = rubber.querySelector('[data-team-status]');
                if (status) status.textContent = live ? 'En juego' : 'Llamado';
            });
            root.querySelectorAll('.tc-match').forEach(match => {
                const status = match.querySelector('[data-team-encounter-status]');
                if (!status || match.classList.contains('is-completed')) return;
                if (match.querySelector('.tc-rubber.is-live')) {
                    status.textContent = 'En juego'; status.classList.remove('called'); status.classList.add('live');
                } else if (match.querySelector('.tc-rubber.is-called')) {
                    status.textContent = 'Llamado'; status.classList.remove('live'); status.classList.add('called');
                }
            });
        });
    }
    // El identificador de modalidad separa las lecturas de las competencias presentes en el documento.
    window.addEventListener('team-marker-live', event => {
        if (!event.detail || typeof event.detail.scores !== 'object' || event.detail.scores === null) return;
        latest.set(String(event.detail.modalityId), event.detail.scores);
        render();
    });
    let hooked = false;
    /** Reaplica los datos temporales después de actualizar el HTML de Livewire, sin duplicar suscripciones. */
    function hook() {
        if (hooked || !window.Livewire?.hook) return;
        hooked = true;
        window.Livewire.hook('morphed', render);
    }
    document.addEventListener('livewire:init', hook);
    document.addEventListener('livewire:navigated', () => { hook(); render(); });
    hook();
})();
