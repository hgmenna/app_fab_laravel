/** Refresca una publicación de consulta y conserva pestañas, secciones abiertas y rotación de transmisión. */
(() => {
    const root = document.getElementById('team-public-root');
    if (!root) return;
    const status = document.getElementById('team-public-status');
    let busy = false, stopped = false, selectedSlide = null, rotatedAt = Date.now(), lastHtml = null;
    let rotationSeconds = Number(root.dataset.rotationSeconds || 8);
    /** Muestra la diapositiva seleccionada; advance solicita avanzar una posición en la transmisión. */
    function showSlides(advance = false) {
        const slides = [...root.querySelectorAll('[data-team-slide]')];
        if (!slides.length) return;
        let index = slides.findIndex(slide => slide.dataset.teamSlide === selectedSlide);
        if (index < 0) index = 0;
        else if (advance) index = (index + 1) % slides.length;
        selectedSlide = slides[index].dataset.teamSlide;
        slides.forEach((slide, i) => slide.hidden = i !== index);
    }
    /** Lee el fragmento publicado, limita las consultas simultáneas y conserva el último contenido ante una desconexión. */
    async function refresh() {
        if (busy || stopped || document.hidden) return;
        busy = true;
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 7000);
        try {
            const response = await fetch(root.dataset.teamLiveUrl, {headers:{Accept:'application/json'},cache:'no-store',signal:controller.signal});
            if (response.status === 404 || response.status === 403) {
                root.textContent = 'Esta vista ya no está publicada.'; stopped = true; return;
            }
            if (!response.ok) throw new Error('Sin conexión');
            const data = await response.json();
            if (typeof data.html !== 'string') throw new Error('Datos inválidos');
            if (data.html !== lastHtml) {
                const open = [...root.querySelectorAll('details[open]')].map(item => item.getAttribute('wire:key')).filter(Boolean);
                root.innerHTML = data.html;
                lastHtml = data.html;
                root.querySelectorAll('details').forEach(item => {if(open.includes(item.getAttribute('wire:key'))) item.open = true;});
                document.dispatchEvent(new Event('team-public-updated'));
            }
            rotationSeconds = Number(data.rotationSeconds || 8);
            showSlides();
            if(status) status.textContent = data.markerUnavailable ? 'Actualización del marcador demorada. Reintentando automáticamente…' : '';
        } catch (_) { if(status) status.textContent = 'Reconectando…'; }
        finally {clearTimeout(timeout);busy=false;}
    }
    showSlides();
    setInterval(refresh, 2000);
    setInterval(() => {if(Date.now()-rotatedAt >= rotationSeconds*1000){showSlides(true);rotatedAt=Date.now();}}, 1000);
    document.addEventListener('visibilitychange', () => {if(!document.hidden) void refresh();});
    window.addEventListener('focus', () => void refresh());
    window.addEventListener('online', () => void refresh());
})();
