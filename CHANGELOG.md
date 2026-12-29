# Changelog - creditslipmanager

## 1.3.1 — 2026-12-29
- El buscador encuentra el pedido o el abono escribiendo el número como se ve en pantalla: 3, #3, 000003 o con el prefijo de los abonos.
- Al buscar un número sale solo ese pedido o abono, no todos los que lo contienen en la referencia o el email.

## 1.3.0 — 2026-12-29
**Se arregla**
- Al corregir un abono cambian a la vez la línea, los totales, el PDF y lo devuelto en el pedido. Antes cambiaba solo la línea y el abono quedaba descuadrado.
- Los precios se pueden escribir con coma (10,50). Antes se guardaba 10.
- Se aplica el impuesto que se cobró en el pedido, con recargo de equivalencia si lo hubo, y no el de hoy.
- «Abonar al precio actual» funciona al crear el abono. Al actualizar queda apagado: lo normal es abonar lo que se cobró.
- La pestaña de abonos del pedido se abre bien, también en PrestaShop anteriores a 1.7.7.
- Si algo falla, el mensaje dice qué ha pasado y no se cambia nada a medias.

**Novedades**
- Aviso de los abonos que descuadró la versión 1.2.0 y botón para repararlos.
- Listado con filtros, total pendiente de devolver, exportación a Excel y PDF en lote.
- Motivo, forma de devolución, estado (pendiente o pagado), fecha, referencia del pago y nota interna.
- Envío del abono en PDF al cliente por email.
- Enlace con la factura rectificativa de FacturaScripts, a mano o buscándola con la API del módulo fsfacturascripts.
- Enlace con la solicitud de josradesistimiento, que se puede cerrar al pagar el abono.
- Actualizaciones desde el servidor de josra.

**Cambia**
- Los abonos emitidos no se pueden modificar salvo que se active en los ajustes, y nunca si están pagados o tienen rectificativa.
- No se puede abonar más de lo que se cobró ni más unidades de las pedidas.
- Todo está en Módulos > Configurar: desaparece la entrada del menú lateral. El módulo pasa a estar en español.

## 1.2.0
- Listado y edición de abonos, actualización a precios actuales e historial de cambios.
