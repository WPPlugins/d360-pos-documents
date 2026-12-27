# Changelog

## 1.0.0-beta.1
- Nace D360 POS Documents, que sustituye a Digitalizat360 POS Toolkit Lite y Pro sin perder datos.
- La ficha de clientes pasa a D360 POS Customers.

## 0.13.6
- Factura histórica consulta primero la API REST activa de VitePOS para buscar clientes, usando exactamente el origen de datos que alimenta la pantalla Clientes del TPV.
- Si VitePOS devuelve un cliente, Toolkit hidrata su ficha maestra por ID para recuperar empresa, CIF/NIF/DNI y demás datos antes de seleccionarlo.
- Se mantiene la búsqueda WordPress directa como fallback y se añade diagnóstico del origen cuando no hay coincidencias.

# Historial de cambios

## 0.13.4
- Factura histórica reutiliza primero el mismo motor de búsqueda de clientes que VitePOS (`POS_Customer::set_search_param`).
- La búsqueda replica los roles `customer` y `subscriber` del endpoint oficial de VitePOS, por lo que los clientes recién creados desde el TPV se localizan por el mismo criterio que en la pantalla Clientes de VitePOS.
- Mantiene la búsqueda WordPress/metadata de 0.13.3 como respaldo si VitePOS no está activo o no devuelve resultados.
- No modifica el alta/edición de VitePOS, Business Pricing, CIF/NIF/DNI opcional ni la emisión de facturas históricas.

## 0.13.3
- En Factura histórica, pulsar Intro dentro del buscador de cliente ya no envía el formulario ni dispara la validación de conceptos.
- Añade botón Buscar y selección automática cuando solo existe una coincidencia.
- Refuerza la búsqueda de clientes VitePOS con un segundo pase directo sobre usuarios/metadatos reales cuando la búsqueda indexada no devuelve coincidencias finales.
- Mantiene intactos el alta/edición de VitePOS, CIF/NIF/DNI opcional y Business Pricing.

## 0.13.2
- Corrige la búsqueda de clientes en Factura histórica para consultar directamente usuarios y metadatos reales de WordPress/VitePOS.
- Los clientes recién creados en VitePOS aparecen aunque todavía no tengan pedidos ni estén indexados en WooCommerce Analytics.
- La búsqueda admite nombre, apellidos, usuario, email, teléfono, empresa, CIF/NIF/DNI y dirección.
- No cambia el alta ni la edición de clientes en VitePOS.

## 0.12.6

- Oculta el nÃºmero interno de pedido en las facturas PDF y conserva el nÃºmero fiscal de factura.
- El arranque ya no depende del archivo de control de ediciones que algunos alojamientos bloquean al subir el plugin.

## 0.12.5

- El formulario de facturas históricas muestra una única fecha compartida para operación y factura.

## 0.12.4

- El buscador histórico reconoce más campos de CIF/NIF de WooCommerce y Business Pricing y los conserva en el pedido.

## 0.12.3

- Los informes muestran el número oficial de factura, separado del pedido interno.
- Vista previa/descarga segura del PDF y envío por email con el PDF adjunto.

## 0.12.2

- Precios manuales con IVA incluido y desglose automático de base e impuesto.
- Corrección del error de stock de Business Pricing en líneas manuales sin producto.

## 0.12.1

- Buscador de clientes existentes en la factura histórica.
- Autocompletado de datos de facturación y enlace del pedido al usuario WooCommerce seleccionado.

## 0.12.0

- Facturas históricas/manuales con líneas de producto libres, fecha de operación y fecha de expedición solicitada.
- Registro del momento real de introducción y del usuario responsable.
- Facturas rectificativas asociadas a reembolsos WooCommerce, con serie propia y emisión manual recomendada.
- Rutas de archivos y URLs normalizadas para instalaciones portables.

## 0.11.0

- Primera versión comercial estable de Digitalizat360 POS Toolkit Pro.
- Centro Documental Pro con búsqueda, filtros y acciones documentales.
- Email, WhatsApp, auditoría, diagnóstico e informes XLSX.
- Sustitución segura de la edición gratuita conservando configuración compatible.
- VERI*FACTU y TicketBAI permanecen inactivos y se identifican como funciones futuras.

## 0.13.0
- Nueva ficha maestra de cliente compartida por WooCommerce, VitePOS, Business Pricing y Factura histórica.
- CIF/NIF/DNI canónico y opcional (`billing_nif`), con compatibilidad de lectura de claves antiguas.
- VitePOS muestra Empresa/Razón social y CIF/NIF/DNI como campos opcionales sin modificar VitePOS.
- Business Pricing se gestiona desde la ficha del cliente cuando está activo.
- Factura histórica deja de duplicar datos del cliente: selecciona la ficha maestra y guarda un snapshot inmutable en el pedido.
- Se oculta el submenú redundante de clientes de Business Pricing; el motor y las asignaciones siguen intactos.
