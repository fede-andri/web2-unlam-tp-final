-- MIGRACIÓN: monitor en tiempo real del administrador.
-- Ejecutar UNA sola vez.
USE preguntones_db;

-- Última vez que el usuario hizo un pedido a la app.
-- Se lo considera "conectado" si tuvo actividad en los últimos minutos.
ALTER TABLE usuarios
    ADD ultima_actividad DATETIME NULL;

-- Momento en que terminó la partida (para la actividad reciente)
ALTER TABLE partidas
    ADD fecha_fin DATETIME NULL;
