/** Distribuye cualquier llave en una pantalla completa, independientemente de su posición en el documento. */
(() => {
    if (window.FabCompetitionBracketFit) return;
    const measurements = new WeakMap();
    let pending = false;

    /** Busca la mayor escala legible que conserva todas las rondas dentro del espacio disponible. */
    function fit(viewport) {
        const canvas = viewport.querySelector('[data-competition-canvas]');
        const rect = viewport.getBoundingClientRect();
        if (!canvas || !rect.width || viewport.closest('[hidden]')) return;
        const screenHeight = window.visualViewport?.height || window.innerHeight;
        const rootFont = parseFloat(getComputedStyle(document.documentElement).fontSize);
        const relativeMargin = rootFont * 4;
        // Sólo se reserva el marco propio de la grilla; encabezados, pestañas y pie de página no reducen su pantalla.
        const available = Math.max(screenHeight * .5, screenHeight - relativeMargin);
        const signature = [rect.width, available, canvas.offsetHeight].join(':');
        if (measurements.get(viewport) === signature) return;

        // La anchura lógica crece inversamente a la escala: la llave sigue cubriendo el ancho visible completo.
        viewport.classList.add('is-fitted', 'is-measuring');
        let lower = 0;
        const rounds = Math.max(1, parseInt(getComputedStyle(canvas.firstElementChild).getPropertyValue('--competition-rounds'), 10) || 1);
        // El formato aporta su anchura lógica mínima en unidades relativas; también se respeta cuando la pantalla es estrecha.
        const minimumInline = parseFloat(getComputedStyle(canvas.firstElementChild).getPropertyValue('--competition-round-min-em')) || 20;
        let upper = rect.width / (rootFont * rounds * minimumInline);
        let scale = upper;
        viewport.style.setProperty('--competition-scale', String(scale));
        if (canvas.offsetHeight * scale > available) {
            for (let step = 0; step < 10; step++) {
                scale = (lower + upper) / 2;
                viewport.style.setProperty('--competition-scale', String(scale));
                if (canvas.offsetHeight * scale <= available) lower = scale;
                else upper = scale;
            }
            scale = lower || scale;
        }
        viewport.style.setProperty('--competition-scale', String(scale));
        // Las rondas ocupan toda la altura asignada aunque haya pocos partidos; la final permanece centrada.
        viewport.style.setProperty('--competition-fitted-height', `${available / window.innerHeight * 100}vh`);
        viewport.classList.remove('is-measuring');
        measurements.set(viewport, [rect.width, available, canvas.offsetHeight].join(':'));
    }

    /** Agrupa cambios de pestañas, resultados y tamaño de pantalla en una única actualización visual. */
    function refresh() {
        if (pending) return;
        pending = true;
        requestAnimationFrame(() => {
            pending = false;
            document.querySelectorAll('[data-competition-fit]').forEach(fit);
        });
    }

    /** Observa únicamente cambios de contenido o visibilidad; los estilos calculados no realimentan el observador. */
    function start() {
        new MutationObserver(refresh).observe(document.body, {subtree: true, childList: true, attributes: true, attributeFilter: ['hidden', 'class']});
        window.addEventListener('resize', refresh);
        window.visualViewport?.addEventListener('resize', refresh);
        document.addEventListener('livewire:navigated', refresh);
        document.fonts?.ready.then(refresh);
        refresh();
    }
    window.FabCompetitionBracketFit = {refresh};
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once: true});
    else start();
})();
