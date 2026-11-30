
CREATE TABLE reportes (
                          id INT AUTO_INCREMENT PRIMARY KEY,
                          pregunta_id INT NOT NULL,
                          usuario_id INT NOT NULL,
                          motivo VARCHAR(500) NOT NULL,
                          fecha TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                          resuelto TINYINT(1) NOT NULL DEFAULT 0,
                          resuelto_por INT NULL,
                          fecha_resolucion TIMESTAMP NULL,
                          FOREIGN KEY (pregunta_id) REFERENCES preguntas(id) ON DELETE CASCADE,
                          FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
                          FOREIGN KEY (resuelto_por) REFERENCES usuarios(id) ON DELETE SET NULL
);