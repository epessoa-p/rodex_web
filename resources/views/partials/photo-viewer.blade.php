{{--
    Visor de fotos de producto (modal). Cualquier elemento con
      data-photos='["url1","url2"]'  (fotos en tamaño completo)
      data-photo-index="0"           (opcional: cuál abrir)
      data-photo-title="Nombre"      (opcional)
    abre el visor al hacer clic: flechas, teclado (← → Esc), deslizar en el
    celular y miniaturas. Se incluye una vez por página.
--}}
@once
<div class="modal fade" id="photoViewer" tabindex="-1" aria-hidden="true" aria-labelledby="photoViewerTitle">
    <div class="modal-dialog modal-dialog-centered pv-dialog">
        <div class="modal-content border-0 bg-dark text-white">
            <div class="modal-header border-0 py-2">
                <h6 class="modal-title text-truncate" id="photoViewerTitle"></h6>
                <span class="small text-white-50 ms-2 me-auto" id="photoViewerCount"></span>
                <a href="#" class="btn btn-sm btn-outline-light me-2" id="photoViewerOpen" target="_blank" rel="noopener" title="Abrir en otra pestaña">
                    <i class="bi bi-box-arrow-up-right"></i>
                </a>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-0 position-relative text-center pv-stage">
                <img id="photoViewerImg" src="" alt="" class="pv-img">
                <button type="button" class="pv-nav pv-prev" id="photoViewerPrev" aria-label="Anterior"><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="pv-nav pv-next" id="photoViewerNext" aria-label="Siguiente"><i class="bi bi-chevron-right"></i></button>
            </div>
            <div class="d-flex gap-2 justify-content-center flex-wrap p-2" id="photoViewerThumbs"></div>
        </div>
    </div>
</div>

@push('styles')
<style>
    /* Tamaño FIJO (~60 % de la pantalla), igual para todas las fotos: las chicas se
       agrandan y las grandes se achican, siempre sin deformarse (object-fit: contain). */
    .pv-dialog { --bs-modal-width: 60vw; width: 60vw; max-width: 60vw; }
    .pv-stage { height: 60vh; display: flex; align-items: center; justify-content: center; background: #111; }
    .pv-img { width: 100%; height: 100%; object-fit: contain; user-select: none; }
    @media (max-width: 991.98px) { .pv-dialog { --bs-modal-width: 90vw; width: 90vw; max-width: 90vw; } }
    @media (max-width: 575.98px) { .pv-dialog { width: auto; max-width: none; margin: .5rem; } .pv-stage { height: 55vh; } }
    .pv-nav { position: absolute; top: 50%; transform: translateY(-50%); border: 0; width: 44px; height: 44px; border-radius: 50%;
              background: rgba(255,255,255,.15); color: #fff; font-size: 1.4rem; display: flex; align-items: center; justify-content: center; }
    .pv-nav:hover { background: rgba(255,255,255,.3); }
    .pv-prev { left: 12px; } .pv-next { right: 12px; }
    #photoViewerThumbs img { width: 54px; height: 54px; object-fit: cover; border-radius: 6px; opacity: .55; cursor: pointer; border: 2px solid transparent; }
    #photoViewerThumbs img.active { opacity: 1; border-color: #fff; }
    [data-photos] { cursor: zoom-in; }
</style>
@endpush

@push('scripts')
<script>
(function () {
    'use strict';
    const el = document.getElementById('photoViewer');
    if (!el) return;
    const img = document.getElementById('photoViewerImg'), count = document.getElementById('photoViewerCount'),
          title = document.getElementById('photoViewerTitle'), thumbs = document.getElementById('photoViewerThumbs'),
          open = document.getElementById('photoViewerOpen'),
          prev = document.getElementById('photoViewerPrev'), next = document.getElementById('photoViewerNext');
    let list = [], i = 0;

    function show(n) {
        i = (n + list.length) % list.length;
        img.src = list[i];
        open.href = list[i];
        count.textContent = list.length > 1 ? (i + 1) + ' / ' + list.length : '';
        thumbs.querySelectorAll('img').forEach((t, k) => t.classList.toggle('active', k === i));
    }

    document.addEventListener('click', function (e) {
        const src = e.target.closest('[data-photos]');
        if (!src) return;
        try { list = JSON.parse(src.dataset.photos || '[]'); } catch (err) { list = []; }
        if (!list.length) return;
        e.preventDefault();
        title.textContent = src.dataset.photoTitle || '';
        img.alt = src.dataset.photoTitle || '';
        const many = list.length > 1;
        prev.classList.toggle('d-none', !many);
        next.classList.toggle('d-none', !many);
        thumbs.classList.toggle('d-none', !many);
        thumbs.innerHTML = many ? list.map((u, k) => '<img src="' + u + '" data-k="' + k + '" alt="">').join('') : '';
        show(parseInt(src.dataset.photoIndex || '0', 10) || 0);
        bootstrap.Modal.getOrCreateInstance(el).show();
    });

    prev.addEventListener('click', () => show(i - 1));
    next.addEventListener('click', () => show(i + 1));
    thumbs.addEventListener('click', e => { const t = e.target.closest('[data-k]'); if (t) show(+t.dataset.k); });
    document.addEventListener('keydown', function (e) {
        if (!el.classList.contains('show') || list.length < 2) return;
        if (e.key === 'ArrowLeft') show(i - 1);
        if (e.key === 'ArrowRight') show(i + 1);
    });
    // Deslizar en el celular.
    let x0 = null;
    img.addEventListener('touchstart', e => { x0 = e.touches[0].clientX; }, { passive: true });
    img.addEventListener('touchend', function (e) {
        if (x0 === null || list.length < 2) return;
        const dx = e.changedTouches[0].clientX - x0;
        if (Math.abs(dx) > 40) show(i + (dx < 0 ? 1 : -1));
        x0 = null;
    });
    el.addEventListener('hidden.bs.modal', () => { img.src = ''; });
})();
</script>
@endpush
@endonce
