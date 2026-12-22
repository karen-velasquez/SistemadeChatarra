<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

// Menú lateral (mismo esquema que el del SISTEMA ERP): una sola definición de la que
// salen el menú, el panel flotante del menú contraído y el buscador de pantallas (Ctrl+K).
//   can:    permiso requerido (o varios: basta uno). Sin can, lo ve todo usuario autenticado.
//   activo: rutas que marcan la opción como la pantalla actual (por defecto, su propia ruta).
//   children: subgrupos a cualquier nivel. Un grupo sin opciones visibles no se muestra.
//   color:  color propio de cada módulo (ícono, resaltado de la pantalla actual y línea de sus
//           subgrupos), para reconocer de un vistazo en qué sección se está.
class MenuLateral
{
    private static function definicion(): array
    {
        return [
            ['nombre' => 'Dashboard', 'icono' => 'bi-house', 'color' => '#eab308', 'route' => 'home'],
            [
                'nombre' => 'Contratos', 'icono' => 'bi-file-earmark-text', 'color' => '#38bdf8',
                'children' => [
                    ['nombre' => 'Ver Contratos', 'route' => 'contratos.index', 'can' => 'contratos.index', 'activo' => ['contratos.index', 'contratos.camiones']],
                    ['nombre' => 'Liquidación de Envíos', 'route' => 'contratos.liquidacion', 'can' => 'contratos.liquidacion'],
                    ['nombre' => 'Lotes de Entrega', 'route' => 'lotes_entrega.index', 'can' => 'contratos.index'],
                ],
            ],
            [
                'nombre' => 'Proveedores', 'icono' => 'bi-box-seam', 'color' => '#f59e0b',
                'children' => [
                    ['nombre' => 'Lista de Proveedores', 'route' => 'proveedores.index', 'can' => 'proveedores.index',
                        'activo' => ['proveedores.index', 'proveedores.create', 'proveedores.edit', 'proveedores.ficha', 'proveedores.consulta']],
                    ['nombre' => 'Pagos a proveedores', 'route' => 'pagos.proveedores.index', 'can' => 'pagos_proveedores.index'],
                    ['nombre' => 'Pago Masivo', 'route' => 'pagos.proveedores.pago_masivo', 'can' => 'pagos_proveedores.create'],
                ],
            ],
            [
                'nombre' => 'Transporte', 'icono' => 'bi-truck', 'color' => '#10b981',
                'children' => [
                    ['nombre' => 'Camiones', 'route' => 'camiones.index', 'can' => 'camiones.index'],
                    ['nombre' => 'Unidades Propias', 'route' => 'unidades.index', 'can' => 'unidades.index', 'activo' => ['unidades.*']],
                    ['nombre' => 'Seguimiento de Cargas', 'route' => 'seguimiento.index', 'can' => 'seguimiento.index'],
                    ['nombre' => 'Historial Pagos', 'route' => 'pagos.camiones.index', 'can' => 'pagos_camiones.index'],
                    ['nombre' => 'Pago Masivo de Fletes', 'route' => 'pagos.camiones.pago_masivo', 'can' => 'pagos_camiones.create'],
                ],
            ],
            [
                'nombre' => 'Clientes', 'icono' => 'bi-people', 'color' => '#a855f7',
                'children' => [
                    ['nombre' => 'Lista de Clientes', 'route' => 'clientes.index', 'can' => 'clientes.index',
                        'activo' => ['clientes.index', 'clientes.create', 'clientes.edit', 'clientes.ficha', 'clientes.consulta']],
                    ['nombre' => 'Cobros a Clientes', 'route' => 'pagos.clientes.index', 'can' => 'pagos_clientes.index'],
                ],
            ],
            [
                'nombre' => 'Tesorería', 'icono' => 'bi-wallet2', 'color' => '#ef4444',
                'children' => [
                    ['nombre' => 'Movimientos', 'route' => 'tesoreria.index', 'can' => 'tesoreria.index', 'activo' => ['tesoreria.*']],
                    ['nombre' => 'Préstamos Internos', 'route' => 'prestamos_internos.index', 'can' => 'prestamos_internos.index', 'activo' => ['prestamos_internos.*']],
                    ['nombre' => 'Lotes de Pago', 'route' => 'lotes_pago.index', 'can' => 'lotes_pago.index', 'activo' => ['lotes_pago.*']],
                    ['nombre' => 'Créditos y Adquisiciones', 'route' => 'adquisiciones.index', 'can' => 'adquisiciones.index', 'activo' => ['adquisiciones.*']],
                ],
            ],
            [
                'nombre' => 'Empresas y Bancos', 'icono' => 'bi-building', 'color' => '#14b8a6',
                'children' => [
                    ['nombre' => 'Empresas y Cuentas', 'route' => 'empresas.index', 'can' => 'empresas.index', 'activo' => ['empresas.*']],
                    ['nombre' => 'Bancos y Cuentas', 'route' => 'bancos.index', 'can' => 'bancos.index', 'activo' => ['bancos.*']],
                ],
            ],
            ['nombre' => 'Empleados', 'icono' => 'bi-person-badge', 'color' => '#f97316', 'route' => 'empleados.index', 'can' => 'empleados.index'],
            ['nombre' => 'Gastos Extra', 'icono' => 'bi-cash-stack', 'color' => '#6366f1', 'route' => 'gastos_extras.index', 'can' => 'gastos_extras.index'],
            ['nombre' => 'Impresión Masiva', 'icono' => 'bi-printer', 'color' => '#d946ef', 'route' => 'impresion_masiva.index', 'can' => 'impresion_masiva.index'],
            [
                'nombre' => 'Contabilidad', 'icono' => 'bi-journal-text', 'color' => '#84cc16',
                'children' => [
                    [
                        'nombre' => 'Estados financieros',
                        'children' => [
                            ['nombre' => 'Estado de Resultados', 'route' => 'contabilidad.estado_resultados', 'can' => 'contabilidad.index',
                                'activo' => ['contabilidad.estado_resultados', 'contabilidad.mensual']],
                            ['nombre' => 'Balance General', 'route' => 'contabilidad.balance', 'can' => 'contabilidad.index'],
                        ],
                    ],
                    [
                        'nombre' => 'Configuración contable',
                        'children' => [
                            ['nombre' => 'Plan de Cuentas', 'route' => 'contabilidad.plan_cuentas', 'can' => 'contabilidad.index'],
                            ['nombre' => 'Patrimonio', 'route' => 'contabilidad.patrimonio.index', 'can' => 'contabilidad.patrimonio', 'activo' => ['contabilidad.patrimonio.*']],
                            ['nombre' => 'Clasificación de categorías', 'route' => 'contabilidad.clasificacion', 'can' => 'contabilidad.clasificar', 'activo' => ['contabilidad.clasificacion*']],
                        ],
                    ],
                ],
            ],
            [
                'nombre' => 'Reportes', 'icono' => 'bi-bar-chart', 'color' => '#3b82f6',
                'children' => [
                    ['nombre' => 'Reportes', 'route' => 'newReports.index', 'can' => 'reportes.index'],
                    [
                        'nombre' => 'Reglas',
                        'children' => [
                            ['nombre' => 'Reglas de Comisión 1', 'route' => 'reglas_comision.index', 'can' => 'reglas_comision.index'],
                            ['nombre' => 'Reglas de Comisión 2', 'route' => 'reglas_comision2.index', 'can' => 'reglas_comision2.index'],
                            ['nombre' => 'Reglas de IT', 'route' => 'reglas_it.index', 'can' => 'reglas_it.index'],
                            ['nombre' => 'Reglas de Costo Adicional', 'route' => 'reglas_costo_adicional.index', 'can' => 'reglas_costo_adicional.index'],
                        ],
                    ],
                ],
            ],
            ['nombre' => 'Parámetros', 'icono' => 'bi-sliders', 'color' => '#06b6d4', 'route' => 'parametros.index', 'can' => 'parametros.index'],
            [
                'nombre' => 'Administración', 'icono' => 'bi-gear', 'color' => '#9ca3af',
                'children' => [
                    ['nombre' => 'Permisos', 'route' => 'permisos.index', 'can' => 'permisos.index', 'activo' => ['permisos.*']],
                    ['nombre' => 'Roles', 'route' => 'roles.index', 'can' => 'roles.index', 'activo' => ['roles.*']],
                    ['nombre' => 'Usuarios', 'route' => 'users.index', 'can' => 'users.index', 'activo' => ['users.*']],
                ],
            ],
        ];
    }

    // Módulos que el usuario puede ver, con 'url' y 'activo' (bool) resueltos.
    public static function modulos(): array
    {
        return self::preparar(self::definicion());
    }

    // Todas las pantallas visibles, para el buscador: [nombre, url, ruta (grupos que la contienen)].
    public static function pantallas(array $items, array $ruta = []): array
    {
        $pantallas = [];
        foreach ($items as $item) {
            if (isset($item['children'])) {
                array_push($pantallas, ...self::pantallas($item['children'], [...$ruta, $item['nombre']]));
            } else {
                $pantallas[] = ['nombre' => $item['nombre'], 'url' => $item['url'], 'ruta' => $ruta];
            }
        }
        return $pantallas;
    }

    private static function preparar(array $items): array
    {
        $usuario = auth()->user();
        $visibles = [];

        foreach ($items as $item) {
            if (isset($item['can']) && !$usuario?->canAny((array) $item['can'])) {
                continue;
            }

            if (isset($item['children'])) {
                $item['children'] = self::preparar($item['children']);
                if (!$item['children']) {
                    continue;
                }
                $item['activo'] = collect($item['children'])->contains('activo', true);
            } else {
                // Una ruta que no exista (p. ej. un módulo aún sin subir) no rompe todo el menú.
                if (!Route::has($item['route'])) {
                    continue;
                }
                $item['url']    = route($item['route']);
                $item['activo'] = request()->routeIs(...($item['activo'] ?? [$item['route']]));
            }

            $visibles[] = $item;
        }

        return $visibles;
    }
}
