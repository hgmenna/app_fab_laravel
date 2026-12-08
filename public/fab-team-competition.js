/** Navegación de fases y zonas públicas; las páginas de Organización conservan su navegación administrada por Livewire. */
(() => {
    if (window.fabTeamCompetitionTabs) return;
    window.fabTeamCompetitionTabs = true;
    const selections = new Map();
    const storageKey = root => 'fab-team-tabs:' + root.dataset.teamCompetitionTabs;
    /** Recupera la selección persistida del contenedor identificado por root. */
    function state(root) {
        const key = storageKey(root);
        if (!selections.has(key)) {
            let saved = {};
            try { saved = JSON.parse(sessionStorage.getItem(key) || '{}') || {}; } catch (_) {}
            selections.set(key, { phase: saved.phase, zone: saved.zone });
        }
        return selections.get(key);
    }
    /** Aplica una selección válida al contenedor y actualiza paneles y atributos de accesibilidad. */
    function render(root) {
        const selected = state(root);
        const phases = [...root.querySelectorAll('[data-team-phase]')];
        const zones = [...root.querySelectorAll('[data-team-zone]')];
        if (!phases.some(button => button.dataset.teamPhase === selected.phase)) selected.phase = phases[0]?.dataset.teamPhase;
        if (!zones.some(button => button.dataset.teamZone === selected.zone)) selected.zone = zones[0]?.dataset.teamZone;
        for (const button of phases) {
            const active = button.dataset.teamPhase === selected.phase;
            button.setAttribute('aria-selected', String(active)); button.tabIndex = active ? 0 : -1;
        }
        for (const button of zones) {
            const active = button.dataset.teamZone === selected.zone;
            button.setAttribute('aria-selected', String(active)); button.tabIndex = active ? 0 : -1;
        }
        for (const panel of root.querySelectorAll('[data-team-phase-panel]')) panel.hidden = panel.dataset.teamPhasePanel !== selected.phase;
        for (const panel of root.querySelectorAll('[data-team-zone-panel]')) panel.hidden = panel.dataset.teamZonePanel !== selected.zone;
    }
    /** Activa la fase o zona del botón y conserva la selección para el próximo refresco de la publicación. */
    function activate(button) {
        const root = button.closest('[data-team-competition-tabs]');
        if (!root || root.dataset.teamNavigation === 'server') return;
        const selected = state(root);
        if (button.hasAttribute('data-team-phase')) selected.phase = button.dataset.teamPhase;
        else selected.zone = button.dataset.teamZone;
        render(root);
        try { sessionStorage.setItem(storageKey(root), JSON.stringify(selected)); } catch (_) {}
    }
    const initialize = () => document.querySelectorAll('[data-team-competition-tabs]').forEach(root => { if (root.dataset.teamNavigation !== 'server') render(root); });
    document.addEventListener('click', event => {
        const button = event.target.closest?.('[data-team-phase], [data-team-zone]');
        if (button) activate(button);
    });
    document.addEventListener('keydown', event => {
        if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
        const button = event.target.closest?.('[data-team-phase], [data-team-zone]');
        if (!button) return;
        if (button.closest('[data-team-competition-tabs]')?.dataset.teamNavigation === 'server') return;
        const buttons = [...button.closest('[role="tablist"]').querySelectorAll('[role="tab"]')];
        const index = buttons.indexOf(button);
        const next = event.key === 'Home' ? 0 : event.key === 'End' ? buttons.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : -1) + buttons.length) % buttons.length;
        event.preventDefault(); activate(buttons[next]); buttons[next].focus();
    });
    let hooked = false;
    /** Restaura la navegación pública después de cambios de documento, sin reemplazar el estado del servidor. */
    function hookLivewire() {
        if (hooked || !window.Livewire?.hook) return;
        hooked = true; window.Livewire.hook('morphed', initialize);
    }
    document.addEventListener('livewire:init', () => { hookLivewire(); initialize(); });
    document.addEventListener('livewire:navigated', initialize);
    document.addEventListener('team-public-updated', initialize);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
    else initialize();
    hookLivewire();
})();
