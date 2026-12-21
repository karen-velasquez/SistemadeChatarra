@php $bs = fn ($n) => number_format($n, 2, ',', '.'); @endphp

<div class="d-flex flex-wrap justify-content-between align-items-baseline mb-3 gap-2">
    <div>
        <h5 class="mb-0 fw-bold">{{ $linea }}</h5>
        <span class="text-muted small">
            Del {{ \Carbon\Carbon::parse($desde)->format('d/m/Y') }} al {{ \Carbon\Carbon::parse($hasta)->format('d/m/Y') }}
            · {{ $movimientos->count() }} {{ $movimientos->count() === 1 ? 'movimiento' : 'movimientos' }}
        </span>
    </div>
    <div class="fs-5 fw-bold">Bs {{ $bs($movimientos->sum('importe')) }}</div>
</div>

@if($movimientos->isEmpty())
    <div class="alert alert-light border text-center text-muted mb-0">Sin movimientos.</div>
@else
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Fecha</th>
                    <th>Empresa / Cuenta</th>
                    <th>Concepto</th>
                    <th>Código</th>
                    <th class="text-end">Monto original</th>
                    <th class="text-end">Monto Bs</th>
                </tr>
            </thead>
            <tbody>
                @foreach($movimientos as $m)
                    <tr>
                        <td class="text-nowrap">{{ $m->fecha->format('d/m/Y') }}</td>
                        <td class="small">
                            {{ $m->cuentaEmpresa->empresa->nombre ?? '—' }}<br>
                            @if($m->cuentaEmpresa)
                                @can('tesoreria.index')
                                    <a href="{{ route('tesoreria.cuenta', $m->cuentaEmpresa->uuid) }}" target="_blank" class="text-muted">
                                        {{ $m->cuentaEmpresa->nombre_cuenta }} <i class="bi bi-box-arrow-up-right"></i>
                                    </a>
                                @else
                                    <span class="text-muted">{{ $m->cuentaEmpresa->nombre_cuenta }}</span>
                                @endcan
                            @endif
                        </td>
                        <td class="small">{{ $m->concepto }}</td>
                        <td class="small"><code>{{ $m->codigo_seguimiento ?? '—' }}</code></td>
                        <td class="text-end small text-nowrap">{{ $m->moneda }} {{ $bs($m->monto) }}</td>
                        <td class="text-end text-nowrap {{ $m->importe < 0 ? 'text-danger' : '' }}">{{ $bs($m->importe) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
