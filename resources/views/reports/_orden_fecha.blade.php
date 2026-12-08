<div class="col-lg-2">
    <label class="form-label fw-semibold">Orden por fecha</label>
    <select name="orden_fecha" class="form-select">
        <option value="desc" {{ request('orden_fecha', 'desc') == 'desc' ? 'selected' : '' }}>Más nuevas primero</option>
        <option value="asc" {{ request('orden_fecha') == 'asc' ? 'selected' : '' }}>Más antiguas primero</option>
    </select>
</div>
