CREATE TABLE IF NOT EXISTS reportes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pregunta_id INT NOT NULL,
    usuario_id INT NOT NULL,
    motivo VARCHAR(500) NOT NULL,
    fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resuelto TINYINT(1) NOT NULL DEFAULT 0,
    resuelto_por INT NULL,
    fecha_resolucion TIMESTAMP NULL,
    FOREIGN KEY (resuelto_por) REFERENCES usuarios(id) ON DELETE SET NULL,
    -- Un mismo usuario no puede reportar dos veces la misma pregunta
    UNIQUE KEY uk_reporte_pregunta_usuario (pregunta_id, usuario_id),
    FOREIGN KEY (pregunta_id) REFERENCES preguntas(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
    );