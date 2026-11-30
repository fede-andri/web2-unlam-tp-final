-- MIGRACIÓN: reportes de preguntas inválidas hechos por los jugadores.
-- Ejecutar UNA sola vez.
USE preguntones_db;

CREATE TABLE IF NOT EXISTS reportes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pregunta_id INT NOT NULL,
    usuario_id INT NOT NULL,
    motivo VARCHAR(500) NOT NULL,
    fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- Revisión del editor: 0 = pendiente, 1 = resuelto
    resuelto TINYINT(1) NOT NULL DEFAULT 0,
    resuelto_por INT NULL,
    fecha_resolucion TIMESTAMP NULL,
    -- Un mismo usuario no puede reportar dos veces la misma pregunta
    UNIQUE KEY uk_reporte_pregunta_usuario (pregunta_id, usuario_id),
    FOREIGN KEY (pregunta_id) REFERENCES preguntas(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    FOREIGN KEY (resuelto_por) REFERENCES usuarios(id) ON DELETE SET NULL
    );

/*
-- Si la tabla "reportes" ya existía sin estas columnas, ejecutar esto en su lugar:
ALTER TABLE reportes
    MODIFY motivo VARCHAR(500) NOT NULL,
    ADD COLUMN resuelto TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN resuelto_por INT NULL,
    ADD COLUMN fecha_resolucion TIMESTAMP NULL,
    ADD CONSTRAINT fk_reportes_resuelto_por FOREIGN KEY (resuelto_por) REFERENCES usuarios(id) ON DELETE SET NULL;
