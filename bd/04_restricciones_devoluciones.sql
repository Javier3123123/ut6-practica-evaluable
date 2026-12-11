-- =====================================================================
-- UT6 · Práctica «Securiza tu CRUD» · PASO 4: restricciones de devoluciones
-- Importa este fichero DESPUÉS de 02 y 03 (phpMyAdmin → ut6_seguridad → Importar),
-- con root: ut6_app no tiene permiso ALTER (privilegios mínimos, E9).
-- Para volver al principio: importa 02, 03 y 04 (el 03 recrea la tabla sin restricciones).
--
-- Por qué en la BD además de en PHP: la validación del servidor se puede olvidar en
-- una página nueva, o dos peticiones simultáneas pueden pasarla a la vez. La base de
-- datos es la última barrera y no depende de quién escriba en ella.
--
-- Errores que provoca y cómo los traduce solucion/seguridad.php (traducir_error_bd):
--   chk_devoluciones_cantidad        → 422 «Las unidades deben ser al menos 1.»
--   chk_devoluciones_estado          → 422 «Estado de la devolución no permitido.»
--   chk_devoluciones_motivo          → 422 «El motivo debe tener entre 10 y 300 caracteres.»
--   uq_devoluciones_linea_pendiente  → 409 «Ya tienes una solicitud pendiente para este producto…»
-- =====================================================================

SET NAMES utf8mb4;

-- 1) Unidades positivas: no se puede devolver 0 ni -3.
ALTER TABLE devoluciones
  ADD CONSTRAINT chk_devoluciones_cantidad CHECK (cantidad > 0);

-- 2) Solo los cuatro estados del ciclo de vida (lista blanca en la BD).
ALTER TABLE devoluciones
  ADD CONSTRAINT chk_devoluciones_estado
  CHECK (estado IN ('pendiente', 'aprobada', 'rechazada', 'cancelada'));

-- 3) Motivo de 10 a 300 caracteres (CHAR_LENGTH cuenta caracteres, no bytes).
ALTER TABLE devoluciones
  ADD CONSTRAINT chk_devoluciones_motivo CHECK (CHAR_LENGTH(motivo) BETWEEN 10 AND 300);

-- 4) Una sola solicitud PENDIENTE por línea de pedido.
--    Un UNIQUE (linea_id) impediría volver a pedir tras una rechazada o cancelada.
--    Truco: columna generada que vale linea_id solo si está pendiente y NULL en otro caso.
--    UNIQUE admite varios NULL, así que solo choca si hay dos pendientes de la misma línea.
ALTER TABLE devoluciones
  ADD COLUMN linea_pendiente INT UNSIGNED
    AS (IF(estado = 'pendiente', linea_id, NULL)) STORED;

ALTER TABLE devoluciones
  ADD CONSTRAINT uq_devoluciones_linea_pendiente UNIQUE (linea_pendiente);

-- Nota: el doble reembolso también lo frena la BD: movimientos.referencia es UNIQUE
-- (bd/02) y solucion/devolucion_resolver.php usa la referencia fija «devolucion-<id>».
