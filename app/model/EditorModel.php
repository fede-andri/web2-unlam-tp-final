<?php

namespace app\model;

class EditorModel
{
    const ESTADOS = ['ACTIVA', 'PENDIENTE', 'REPORTADA', 'BAJA'];
    const POR_PAGINA = 15;

    private $database;

    public function __construct($database)
    {
        $this->database = $database;
    }

    public function getCategorias()
    {
        return $this->database->queryAll("SELECT id, nombre FROM categorias ORDER BY nombre") ?: [];
    }

    // Cantidad de preguntas en cada estado (para las solapas del listado)
    public function contarPorEstado(): array
    {
        $filas = $this->database->queryAll(
            "SELECT estado, COUNT(*) AS cantidad FROM preguntas GROUP BY estado"
        ) ?: [];

        $conteo = array_fill_keys(self::ESTADOS, 0);
        foreach ($filas as $fila) {
            $conteo[$fila['estado']] = (int) $fila['cantidad'];
        }
        return $conteo;
    }

    // Arma el WHERE y sus parámetros a partir de los filtros del listado
    private function armarFiltro(array $filtros): array
    {
        $condiciones = [];
        $parametros = [];

        if (!empty($filtros['estado'])) {
            $condiciones[] = 'p.estado = ?';
            $parametros[] = $filtros['estado'];
        }
        if (!empty($filtros['categoria_id'])) {
            $condiciones[] = 'p.categoria_id = ?';
            $parametros[] = (int) $filtros['categoria_id'];
        }
        if (($filtros['q'] ?? '') !== '') {
            $condiciones[] = 'p.enunciado LIKE ?';
            $parametros[] = '%' . addcslashes($filtros['q'], '%_\\') . '%';
        }

        $where = $condiciones ? 'WHERE ' . implode(' AND ', $condiciones) : '';
        return [$where, $parametros];
    }

    public function contar(array $filtros): int
    {
        [$where, $parametros] = $this->armarFiltro($filtros);

        $fila = $this->database->queryOne(
            "SELECT COUNT(*) AS total FROM preguntas p $where",
            $parametros
        );
        return (int) ($fila['total'] ?? 0);
    }

    public function listar(array $filtros, int $pagina): array
    {
        [$where, $parametros] = $this->armarFiltro($filtros);

        $limite = self::POR_PAGINA;
        $desde = max($pagina - 1, 0) * $limite;

        return $this->database->queryAll(
            "SELECT p.id, p.enunciado, p.estado, c.nombre AS categoria, c.color,
                (SELECT COUNT(*) FROM reportes r
                    WHERE r.pregunta_id = p.id AND r.resuelto = 0) AS cantidad_reportes
             FROM preguntas p
             JOIN categorias c ON c.id = p.categoria_id
             $where
             ORDER BY p.id DESC
             LIMIT $limite OFFSET $desde",
            $parametros
        ) ?: [];
    }
    public function getReportesPendientesConMotivo(int $preguntaId)
    {
        return $this->database->queryAll(
            "SELECT u.usuario, r.motivo,
                DATE_FORMAT(r.fecha, '%d/%m/%Y %H:%i') AS fecha_reporte
         FROM reportes r
         JOIN usuarios u ON u.id = r.usuario_id
         WHERE r.pregunta_id = ? AND r.resuelto = 0
         ORDER BY r.fecha DESC, r.id DESC",
            [$preguntaId]
        ) ?: [];
    }

    public function marcarReportesResueltos(int $preguntaId, int $editorId)
    {
        $this->database->execute(
            "UPDATE reportes
         SET resuelto = 1, resuelto_por = ?, fecha_resolucion = NOW()
         WHERE pregunta_id = ? AND resuelto = 0",
            [$editorId, $preguntaId]
        );
    }

    // La pregunta con todas sus respuestas, o null si no existe
    public function getPregunta(int $id)
    {
        $pregunta = $this->database->queryOne(
            "SELECT id, categoria_id, enunciado, estado FROM preguntas WHERE id = ?",
            [$id]
        );

        if ($pregunta === null || $pregunta === false) {
            return null;
        }

        $pregunta['respuestas'] = $this->database->queryAll(
            "SELECT id, texto, es_correcta FROM respuestas WHERE pregunta_id = ? ORDER BY id",
            [$id]
        ) ?: [];

        return $pregunta;
    }

    // ¿Ya hay otra pregunta con el mismo enunciado? (la comparación no distingue mayúsculas)
    public function existeEnunciado(string $enunciado, int $excluirId = 0): bool
    {
        $fila = $this->database->queryOne(
            "SELECT id FROM preguntas WHERE enunciado = ? AND id <> ? LIMIT 1",
            [$enunciado, $excluirId]
        );
        return !empty($fila);
    }

    // ALTA
    public function crear(int $categoriaId, string $enunciado, string $estado, array $respuestas): int
    {
        $this->database->execute(
            "INSERT INTO preguntas (categoria_id, enunciado, estado) VALUES (?, ?, ?)",
            [$categoriaId, $enunciado, $estado]
        );
        $preguntaId = (int) $this->database->lastInsertId();

        foreach ($respuestas as $respuesta) {
            $this->database->execute(
                "INSERT INTO respuestas (pregunta_id, texto, es_correcta) VALUES (?, ?, ?)",
                [$preguntaId, $respuesta['texto'], $respuesta['es_correcta'] ? 1 : 0]
            );
        }

        return $preguntaId;
    }

    // MODIFICACIÓN
    public function actualizar(int $id, int $categoriaId, string $enunciado, string $estado, array $respuestas): void
    {
        $this->database->execute(
            "UPDATE preguntas SET categoria_id = ?, enunciado = ?, estado = ? WHERE id = ?",
            [$categoriaId, $enunciado, $estado, $id]
        );

        $this->sincronizarRespuestas($id, $respuestas);
    }

    // Las respuestas que ya existían se actualizan en el lugar (conservan su id, así el historial
    // de las partidas sigue apuntando a ellas), las nuevas se agregan y las quitadas se borran
    private function sincronizarRespuestas(int $preguntaId, array $respuestas): void
    {
        $filas = $this->database->queryAll(
            "SELECT id FROM respuestas WHERE pregunta_id = ?",
            [$preguntaId]
        ) ?: [];
        $existentes = array_map('intval', array_column($filas, 'id'));

        $conservadas = [];
        foreach ($respuestas as $respuesta) {
            $id = (int) ($respuesta['id'] ?? 0);
            $esCorrecta = $respuesta['es_correcta'] ? 1 : 0;

            if ($id > 0 && in_array($id, $existentes, true)) {
                $this->database->execute(
                    "UPDATE respuestas SET texto = ?, es_correcta = ? WHERE id = ? AND pregunta_id = ?",
                    [$respuesta['texto'], $esCorrecta, $id, $preguntaId]
                );
                $conservadas[] = $id;
            } else {
                $this->database->execute(
                    "INSERT INTO respuestas (pregunta_id, texto, es_correcta) VALUES (?, ?, ?)",
                    [$preguntaId, $respuesta['texto'], $esCorrecta]
                );
            }
        }

        foreach (array_diff($existentes, $conservadas) as $id) {
            $this->database->execute(
                "DELETE FROM respuestas WHERE id = ? AND pregunta_id = ?",
                [$id, $preguntaId]
            );
        }
    }

    // BAJA lógica y reactivación. No se borra la fila: las partidas ya jugadas la referencian.
    public function cambiarEstado(int $id, string $estado): void
    {
        $this->database->execute(
            "UPDATE preguntas SET estado = ? WHERE id = ?",
            [$estado, $id]
        );
    }

    // ---------------------------------------------------------------- REPORTES

    const REPORTES_POR_PAGINA = 20;

    // $soloPendientes: solo los reportes de preguntas que siguen en estado REPORTADA
    public function contarReportes(bool $soloPendientes): int
    {
        $where = $soloPendientes ? "WHERE p.estado = 'REPORTADA'" : '';

        $fila = $this->database->queryOne(
            "SELECT COUNT(*) AS total FROM reportes r JOIN preguntas p ON p.id = r.pregunta_id $where"
        );
        return (int) ($fila['total'] ?? 0);
    }

    public function listarReportes(bool $soloPendientes, int $pagina): array
    {
        $where = $soloPendientes ? "WHERE p.estado = 'REPORTADA'" : '';
        $limite = self::REPORTES_POR_PAGINA;
        $desde = max($pagina - 1, 0) * $limite;

        return $this->database->queryAll(
            "SELECT r.id, r.motivo, r.fecha,
                    p.id AS pregunta_id, p.enunciado, p.estado,
                    c.nombre AS categoria, c.color,
                    u.usuario AS usuario
             FROM reportes r
             JOIN preguntas p ON p.id = r.pregunta_id
             JOIN categorias c ON c.id = p.categoria_id
             JOIN usuarios u ON u.id = r.usuario_id
             $where
             ORDER BY r.fecha DESC, r.id DESC
             LIMIT $limite OFFSET $desde"
        ) ?: [];
    }

    // Reportes de una pregunta (para verlos al revisarla en el formulario)
    public function getReportesDePregunta(int $preguntaId): array
    {
        return $this->database->queryAll(
            "SELECT r.motivo, r.fecha, u.usuario AS usuario
             FROM reportes r
             JOIN usuarios u ON u.id = r.usuario_id
             WHERE r.pregunta_id = ?
             ORDER BY r.fecha DESC, r.id DESC",
            [$preguntaId]
        ) ?: [];
    }
}