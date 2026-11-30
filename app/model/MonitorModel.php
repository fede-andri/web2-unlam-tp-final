<?php

namespace app\model;

// Consultas del monitor en tiempo real del administrador.
// Todos los tiempos se calculan en MySQL (NOW()) para no depender de la zona horaria de PHP.
class MonitorModel
{
    // Un usuario cuenta como conectado si hizo algún pedido en los últimos N minutos
    const MINUTOS_CONECTADO = 5;
    const MAX_ACTIVIDAD = 15;

    private $database;

    public function __construct($database)
    {
        $this->database = $database;
    }

    // Condición SQL de "conectado" para la tabla usuarios con alias u
    private function condicionConectado(): string
    {
        return "u.ultima_actividad IS NOT NULL
                AND u.ultima_actividad >= NOW() - INTERVAL " . self::MINUTOS_CONECTADO . " MINUTE";
    }

    // Partida en curso cuya pregunta todavía no venció (con 1 s de tolerancia, como el juego)
    private function condicionPartidaViva(string $alias): string
    {
        return "$alias.estado = 'EN_CURSO'
                AND ($alias.pregunta_expira_en IS NULL
                     OR NOW() <= $alias.pregunta_expira_en + INTERVAL 1 SECOND)";
    }

    // ---------------------------------------------------------------- USUARIOS

    // Usuarios conectados ahora, con el estado en que está cada uno
    public function getConectados(): array
    {
        return $this->database->queryAll(
            "SELECT u.id, u.usuario, u.rol,
                    TIMESTAMPDIFF(SECOND, u.ultima_actividad, NOW()) AS hace_segundos,
                    EXISTS (SELECT 1 FROM partidas pa
                             WHERE pa.usuario_id = u.id AND " . $this->condicionPartidaViva('pa') . ") AS jugando
             FROM usuarios u
             WHERE " . $this->condicionConectado() . "
             ORDER BY u.ultima_actividad DESC"
        ) ?: [];
    }

    public function contarJugadores(): int
    {
        $fila = $this->database->queryOne("SELECT COUNT(*) AS total FROM usuarios WHERE rol = 'JUGADOR'");
        return (int) ($fila['total'] ?? 0);
    }

    // ---------------------------------------------------------------- PARTIDAS

    // Partidas en curso con su jugador, categoría, puntaje y segundos que le quedan a la pregunta
    public function getPartidasEnCurso(): array
    {
        return $this->database->queryAll(
            "SELECT pa.id, u.usuario, pa.puntaje,
                    c.nombre AS categoria, c.color,
                    TIMESTAMPDIFF(SECOND, pa.fecha, NOW()) AS duracion_segundos,
                    CASE WHEN pa.pregunta_expira_en IS NULL THEN NULL
                         ELSE GREATEST(TIMESTAMPDIFF(SECOND, NOW(), pa.pregunta_expira_en), 0)
                    END AS restantes
             FROM partidas pa
             JOIN usuarios u ON u.id = pa.usuario_id
             LEFT JOIN categorias c ON c.id = pa.categoria_id
             WHERE pa.estado = 'EN_CURSO'
             ORDER BY pa.fecha DESC"
        ) ?: [];
    }

    // Cantidad de partidas en cada estado del diagrama de estados de Partida
    public function contarPartidasPorEstado(): array
    {
        $fila = $this->database->queryOne(
            "SELECT
                COALESCE(SUM(" . $this->condicionPartidaViva('pa') . "), 0) AS en_curso,
                COALESCE(SUM(pa.estado = 'EN_CURSO' AND NOT (" . $this->condicionPartidaViva('pa') . ")), 0) AS vencidas,
                COALESCE(SUM(pa.estado = 'TERMINADA' AND pa.motivo_fin = 'TIEMPO'), 0) AS tiempo,
                COALESCE(SUM(pa.estado = 'TERMINADA' AND COALESCE(pa.motivo_fin, '') <> 'TIEMPO'
                             AND EXISTS (SELECT 1 FROM partida_pregunta pp
                                          WHERE pp.partida_id = pa.id AND pp.acerto = 0)), 0) AS error,
                COALESCE(SUM(pa.estado = 'TERMINADA' AND COALESCE(pa.motivo_fin, '') <> 'TIEMPO'
                             AND NOT EXISTS (SELECT 1 FROM partida_pregunta pp
                                              WHERE pp.partida_id = pa.id AND pp.acerto = 0)), 0) AS sin_preguntas,
                COALESCE(SUM(DATE(pa.fecha) = CURDATE()), 0) AS hoy
             FROM partidas pa"
        );

        // PDO devuelve cada columna por nombre y por número: se dejan solo los nombres
        $conteo = [];
        foreach ($fila ?: [] as $clave => $valor) {
            if (is_string($clave)) {
                $conteo[$clave] = (int) $valor;
            }
        }
        return $conteo;
    }

    // Hora actual del servidor de base de datos (la misma referencia que usan los cálculos)
    public function getHoraActual(): string
    {
        $fila = $this->database->queryOne("SELECT DATE_FORMAT(NOW(), '%H:%i:%s') AS hora");
        return (string) ($fila['hora'] ?? '');
    }

    // ---------------------------------------------------------------- PREGUNTAS

    public function contarPreguntasPorEstado(): array
    {
        $conteo = ['ACTIVA' => 0, 'PENDIENTE' => 0, 'REPORTADA' => 0, 'BAJA' => 0];

        $filas = $this->database->queryAll(
            "SELECT estado, COUNT(*) AS cantidad FROM preguntas GROUP BY estado"
        ) ?: [];
        foreach ($filas as $fila) {
            $conteo[$fila['estado']] = (int) $fila['cantidad'];
        }

        return $conteo;
    }

    // ---------------------------------------------------------------- ACTIVIDAD RECIENTE

    // Últimos eventos de la app: registros, partidas iniciadas/terminadas y reportes
    public function getActividadReciente(): array
    {
        $limite = self::MAX_ACTIVIDAD;

        return $this->database->queryAll(
            "SELECT tipo, usuario, detalle,
                    DATE_FORMAT(fecha, '%H:%i:%s') AS hora,
                    TIMESTAMPDIFF(SECOND, fecha, NOW()) AS hace_segundos
             FROM (
                 SELECT 'registro' AS tipo, u.usuario, u.rol AS detalle, u.fecha_creacion AS fecha
                 FROM usuarios u
                 WHERE u.fecha_creacion IS NOT NULL

                 UNION ALL
                 SELECT 'partida_inicio', u.usuario, COALESCE(c.nombre, ''), pa.fecha
                 FROM partidas pa
                 JOIN usuarios u ON u.id = pa.usuario_id
                 LEFT JOIN categorias c ON c.id = pa.categoria_id

                 UNION ALL
                 SELECT 'partida_fin', u.usuario, CONCAT(pa.puntaje, ' punto(s)'), pa.fecha_fin
                 FROM partidas pa
                 JOIN usuarios u ON u.id = pa.usuario_id
                 WHERE pa.fecha_fin IS NOT NULL

                 UNION ALL
                 SELECT 'reporte', u.usuario, r.motivo, r.fecha
                 FROM reportes r
                 JOIN usuarios u ON u.id = r.usuario_id
             ) eventos
             ORDER BY fecha DESC
             LIMIT $limite"
        ) ?: [];
    }
}
