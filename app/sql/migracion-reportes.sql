-- MIGRACIÓN: reportes de preguntas inválidas hechos por los jugadores.
-- Ejecutar UNA sola vez.
USE preguntones_db;

CREATE TABLE IF NOT EXISTS reportes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pregunta_id INT NOT NULL,
    usuario_id INT NOT NULL,
    motivo VARCHAR(255) NOT NULL,
    fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- Un mismo usuario no puede reportar dos veces la misma pregunta
    UNIQUE KEY uk_reporte_pregunta_usuario (pregunta_id, usuario_id),
    FOREIGN KEY (pregunta_id) REFERENCES preguntas(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
);

/*
-- Si la tabla "reportes" ya existía sin fecha ni restricción de duplicados, ejecutar esto en su lugar:
ALTER TABLE reportes
    ADD fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ADD UNIQUE KEY uk_reporte_pregunta_usuario (pregunta_id, usuario_id);
*/
