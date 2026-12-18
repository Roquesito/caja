# Caja Tesorería BBVA — IESP "Joaquín Reátegui Medina"

Sistema de Caja y Tesorería institucional construido en **PHP 8.2+ nativo (arquitectura MVC)** y **MySQL 8+**, sin dependencias externas, diseñado para recaudar conceptos TUPA con **QR directo a la Cuenta Corriente del BBVA (0% comisiones)**.

## Funcionalidades Principales

- **Pago QR Cuenta Corriente BBVA (sin pasarela)**:
  - **EMVCo Dinámico**: a partir del payload base del QR oficial BBVA/Plin, inyecta automáticamente el monto exacto (`Tag 54`), la referencia del recibo (`Tag 62.05`) y recalcula el checksum `CRC-16/CCITT-FALSE` (`Tag 63`).
  - **EMVCo Estático** y **Transferencia Directa** (Cuenta Corriente RDR + CCI + Monto).
  - **Generador QR SVG 100% en PHP puro** (ISO/IEC 18004, nivel M, sin internet ni librerías externas).
  - **Control Anti-Fraude**: clave única `(method, operation_number, payment_date)` en MySQL (`UNIQUE KEY`) para bloquear comprobantes reutilizados.
  - **Pantalla Estudiante en Vivo (`/display`)**: sincronizada por Server-Sent Events (SSE) para mostrar el detalle y el QR BBVA en una tablet o segundo monitor.
- **Conciliación Bancaria BBVA (`/reconciliation`)**:
  - Importación de extractos CSV de BBVA Net Cash / Banca por Internet y cruce automático contra cobros QR BBVA.
- **Tesorería y Gestión Institucional**:
  - Catálogo de **Conceptos TUPA** (Admisión, Matrícula, Certificados, Titulación, Servicios — IGV 0% y sin descuento de stock para trámites).
  - Control de stock/Kardex exclusivamente para bienes físicos (ej. *Carpeta de Titulación*, *Carnet Institucional*).
  - **Padrón de Estudiantes**: DNI, código de estudiante, Programa de Estudios, Ciclo, Turno y abonos de cuotas pendientes (QR BBVA o efectivo).
  - Apertura de turno, movimientos de caja (ingresos, egresos, sangrías), Corte X y Corte Z (arqueo ciego).
  - **Recibo de Caja térmico (58mm/80mm)** con datos académicos, período lectivo y N° de operación BBVA.
  - Anulaciones con **PIN de supervisor**, reportes de recaudación exportables en CSV y bitácora de auditoría.

## Instalación Rápida

1. Configura tus credenciales de MySQL en `.env`.
2. Crea la base de datos y datos iniciales:
   ```bash
   php database/install.php
   ```
3. Inicia el servidor local:
   ```bash
   php -S localhost:8080 -t public
   ```
4. Accesos iniciales:
   - **Admin**: `admin` / `admin123` *(PIN supervisor: `1234`)*
   - **Supervisor**: `supervisor` / `super123` *(PIN supervisor: `4321`)*
   - **Cajero**: `cajero` / `cajero123`

## Pruebas Automatizadas

```bash
php tests/run_tests.php
```
