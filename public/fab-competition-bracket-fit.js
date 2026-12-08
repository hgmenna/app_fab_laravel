/** Ajusta cualquier llave al ancho y alto visibles, sin imponer dimensiones fijas a rondas o tarjetas. */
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
        const relativeMargin = parseFloat(getComputedStyle(document.documentElement).fontSize) * 4;
        const available = Math.max(screenHeight * .1, screenHeight - Math.max(0, rect.top) - relativeMargin);
        const signature = [rect.width, available, canvas.offsetHeight].join(':');
        if (measurements.get(viewport) === signature) return;

        // La anchura lógica crece inversamente a la escala: la llave sigue cubriendo el ancho visible completo.
        viewport.classList.add('is-fitted');
        let lower = 0;
        let upper = 1;
        let scale = 1;
        viewport.style.setProperty('--competition-scale', '1');
        if (canvas.offsetHeight > available) {
            for (let step = 0; step < 10; step++) {
                scale = (lower + upper) / 2;
                viewport.style.setProperty('--competition-scale', String(scale));
                if (canvas.offsetHeight * scale <= available) lower = scale;
                else upper = scale;
            }
            scale = lower || scale;
        }
        viewport.style.setProperty('--competition-scale', String(scale));
        const height = canvas.offsetHeight * scale;
        viewport.style.setProperty('--competition-fitted-height', `${height / window.innerHeight * 100}vh`);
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
