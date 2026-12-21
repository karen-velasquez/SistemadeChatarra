{{-- Modal compartido: cualquier enlace con class="js-detalle" y data-url abre aquí los movimientos de esa línea. --}}
<div class="modal fade" id="modalDetalleContable" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-list-ul me-1"></i>Detalle de movimientos</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="detalleContableCuerpo"></div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('click', function (e) {
    const enlace = e.target.closest('.js-detalle');
    if (!enlace) return;
    e.preventDefault();

    const cuerpo = document.getElementById('detalleContableCuerpo');
    cuerpo.innerHTML = '<div class="text-center py-5"><span class="spinner-border text-primary"></span></div>';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalDetalleContable')).show();

    fetch(enlace.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => {
            if (r.status === 419 || r.redirected) throw new Error('sesion_expirada');
            if (!r.ok) throw new Error('error');
            return r.text();
        })
        .then(html => { cuerpo.innerHTML = html; })
        .catch(err => {
            cuerpo.innerHTML = err.message === 'sesion_expirada'
                ? '<div class="alert alert-warning mb-0">Tu sesión expiró. Recarga la página e inicia sesión de nuevo.</div>'
                : '<div class="alert alert-danger mb-0">No se pudo cargar el detalle. Intente de nuevo.</div>';
        });
});
</script>
@endpush
