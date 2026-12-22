# Módulo de Contabilidad — Preguntas pendientes

**Fecha:** 22/12/2026
**Contexto:** ya están en el sistema el Estado de Resultados (por periodo y mes a mes), la Clasificación de categorías, el Plan de Cuentas (PUCT), el registro de Patrimonio y el Balance General por empresa. Las respuestas a estas preguntas definen cómo se ajustan los números.

Las preguntas están ordenadas por impacto: las primeras son las que más cambian los resultados. Para cada una hay espacio para anotar la respuesta y la fecha.

---

## A. Para el dueño o el encargado de pagos

### Estado de Resultados

**1. Clasificación de las categorías de Gastos Extra** (pantalla *Contabilidad → Clasificación de categorías*)

Hoy todo lo que se registra en Gastos Extra se cuenta como gasto, aunque algunas categorías no lo son. Montos del respaldo de producción al 26/11/2026:

| Categoría | Monto | Pregunta |
|---|---|---|
| TRANSFERENCIA INTERNA | Bs 101.000 | ¿Era dinero que pasó a otra cuenta propia? Si es así, no es gasto. |
| POR IDENTIFICAR | Bs 60.500 | ¿Qué es? |
| DIVIDENDOS DANIEL | Bs 24.619 | Confirmar que es retiro del dueño (no es gasto). |
| DEVOLUCION ZAMIRA / DEVOLUCIÓN DE PRÉSTAMO CAROL | Bs 11.500 | Confirmar que es devolución de préstamos (no es gasto). |
| Sueldos, oficina, aduana, combustible, etc. | — | Confirmación rápida de cada una. |

> Respuesta:
>
> Fecha:

**2. IT y comisiones de la liquidación de contratos**

¿Se pagan con dinero que sale de una cuenta? ¿Con qué categoría se registran? ¿"PAGO DE IMPUESTOS 1" (Bs 35.000) corresponde al IT?

> Respuesta:
>
> Fecha:

**3. Regla del 87%**

Hoy, de cada cobro a clientes el 87% se cuenta como ingreso y el 13% como IVA. ¿Todas las ventas se facturan? ¿Los anticipos de clientes también llevan factura?

> Respuesta:
>
> Fecha:

**4. Anticipos de clientes**

Hoy cuentan como ingreso en la fecha en que se cobran, aunque la entrega sea después. ¿Les parece bien?

> Respuesta:
>
> Fecha:

### Balance General

**5. Capital de cada empresa**

Ninguna empresa tiene patrimonio registrado. Para cada una se necesita el capital (monto y fecha) y, si existen, los resultados de años anteriores. Se cargan en *Contabilidad → Patrimonio*.

| Empresa | Capital (Bs) | Fecha | Resultados de años anteriores (Bs) |
|---|---|---|---|
| GREGORIO DANIEL ZEBALLOS MUSTAFA | | | |
| MUSTAMET S.A. | | | |
| RECIVERAMET S.R.L. | | | |

**6. "PRESTAMO INTERNOS"**

En el sistema hay una empresa llamada "PRESTAMO INTERNOS" con tres cuentas: CYNTHIA CAROLINA RIOS VERA, ZAMIRA ZEBALLOS SUAREZ y AMJUR INVERSIONES S.A., con Bs 100.000 cada una. ¿Son préstamos que esas personas le deben a la empresa? ¿A cuál empresa?

> Respuesta:
>
> Fecha:

**7. Contratos sin empresa**

Los contratos con proveedores no indican a qué empresa pertenecen. Hoy se asignan a la empresa que les pagó o, si no hay pagos, a la que facturó sus entregas. Hay 20 contratos y fletes (Bs 416.502) sin pagos ni entregas, que no aparecen en ningún balance.

- ¿Vale como regla general que "el contrato es de la empresa que le paga al proveedor"?
- Para los 20 que no tienen pagos, ¿a qué empresa pertenece cada uno?

> Respuesta:
>
> Fecha:

**8. Deuda con proveedores**

¿Lo que se le debe a un proveedor se calcula por lo pactado en el contrato (como hoy) o solo por lo ya entregado?

> Respuesta:
>
> Fecha:

**9. Tipo de cambio de los contratos en reales**

Hay 13 contratos en reales (BRL) sin tipo de cambio guardado (4 de ellos son de la empresa GREGORIO DANIEL ZEBALLOS MUSTAFA). ¿Qué tipo de cambio se usa?

> Respuesta:
>
> Fecha:

**10. Créditos (Adquisiciones)** — puede esperar

Cuando se paga una cuota de un crédito, el saldo de ningún banco baja. ¿Desde qué cuenta se pagan las cuotas? (Hoy no hay adquisiciones registradas en producción.)

> Respuesta:
>
> Fecha:

---

## B. Para el contador

**11. Cuentas del PUCT usadas en el Balance**

| Concepto del sistema | Cuenta propuesta | ¿Aprobada? |
|---|---|---|
| Cuentas bancarias | 1.1.1.002 Bancos (una analítica por cuenta) | |
| Lo que deben los clientes | 1.1.2.001 Cuentas por cobrar | |
| Lo pagado de más a proveedores y transportistas | 1.1.2.011 Anticipos por cobrar | |
| Camiones y bienes comprados | 1.2.3.003 Vehículos | |
| Deuda con proveedores | 2.1.2.001 Cuentas por pagar | |
| Fletes por pagar | 2.1.2.001 Cuentas por pagar (¿o cuenta aparte?) | |
| Anticipos de clientes | 2.1.6.001 Ingresos diferidos | |
| Créditos por pagar | 2.1.1.001 / 2.2.1.001 Préstamos financieros por pagar | |
| Capital | 3.1.1.001 Capital | |
| Utilidad / pérdida del año | 3.1.4.001 / 3.1.4.002 | |
| Resultados de años anteriores | 3.1.3.001 Resultados acumulados | |

**12. IVA débito fiscal (13%)**

¿Cómo se registra el pago mensual del IVA? Con eso se puede mostrar como deuda fiscal (2.1.4.001) en el Balance; hoy queda dentro de la "diferencia por regularizar".

> Respuesta:
>
> Fecha:

**13. ¿Caja o devengado?**

Hoy un ingreso o gasto cuenta cuando entra o sale el dinero (caja). Por eso MUSTAMET S.A. sale con pérdida de Bs 1,56 millones: pagó chatarra que todavía no cobró (le deben Bs 1,33 millones). Con devengado, la venta cuenta al entregar. ¿Cuál prefieren?

> Respuesta:
>
> Fecha:

**14. Cobros cruzados entre empresas**

6 cobros (Bs 518.925) entraron a la cuenta bancaria de una empresa distinta de la que facturó. ¿Cómo se tratan?

> Respuesta:
>
> Fecha:

---

## C. Pendientes técnicos (equipo de desarrollo)

- [ ] Corregir el reporte **Deudas a proveedores**: suma los contratos en reales como si fueran bolivianos (642.637 reales).
- [ ] Cuando el contador apruebe las cuentas (pregunta 11), pasar la pantalla de Clasificación de categorías a **cuentas del PUCT**, para que el Estado de Resultados salga con los códigos 4 y 5.
- [ ] Según las respuestas 7 y 10, agregar la empresa a los contratos y a las adquisiciones, en vez de deducirla de los pagos.
