<?php

namespace app\controller;

use app\model\EditorModel;

class EditorController
{
    const ROL_EDITOR = 'EDITOR';
    // Cada pregunta lleva exactamente 4 respuestas, una sola correcta
    const CANTIDAD_RESPUESTAS = 4;
    const ESTADOS_TEXTO = [
        'ACTIVA' => 'Activa',
        'PENDIENTE' => 'Pendiente',
        'REPORTADA' => 'Reportada',
        'BAJA' => 'De baja',
    ];

    private $render;
    private $model;
    private $usuarioModel;
    private $appConfig;

    public function __construct($render, $model, $usuarioModel, $appConfig)
    {
        $this->render = $render;
        $this->model = $model;
        $this->usuarioModel = $usuarioModel;
        $this->appConfig = $appConfig;
    }

    // ---------------------------------------------------------------- LISTADO

    // GET /editor  (o /editor/show)
    public function show()
    {
        $this->requiereEditor();

        $estado = $this->estadoValido($_GET['estado'] ?? '');
        $categoriaId = (int) ($_GET['categoria'] ?? 0);
        $busqueda = trim((string) ($_GET['q'] ?? ''));
        $pagina = max(1, (int) ($_GET['pagina'] ?? 1));

        $filtros = ['estado' => $estado, 'categoria_id' => $categoriaId, 'q' => $busqueda];

        $total = $this->model->contar($filtros);
        $paginas = max(1, (int) ceil($total / EditorModel::POR_PAGINA));
        $pagina = min($pagina, $paginas);

        $base = $this->appConfig['base_path_url'];

        $preguntas = [];
        foreach ($this->model->listar($filtros, $pagina) as $fila) {
            $preguntas[] = [
                'id' => (int) $fila['id'],
                'enunciado' => mb_strimwidth($fila['enunciado'], 0, 110, '…'),
                'enunciado_completo' => $fila['enunciado'],
                'categoria' => $fila['categoria'],
                'color' => $this->colorValido($fila['color']),
                'estado_texto' => self::ESTADOS_TEXTO[$fila['estado']] ?? $fila['estado'],
                'estado_clase' => strtolower($fila['estado']),
                'editar_url' => $base . '/editor/editar?id=' . (int) $fila['id'],
                'cantidad_reportes' => (int) $fila['cantidad_reportes'],
                'puede_baja' => $fila['estado'] !== 'BAJA',
                'puede_reactivar' => $fila['estado'] === 'BAJA',
            ];
        }

        // Solapas por estado, con la cantidad de preguntas de cada una
        $conteo = $this->model->contarPorEstado();
        $solapas = [[
            'texto' => 'Todas',
            'cantidad' => array_sum($conteo),
            'url' => $this->urlListado(['categoria' => $categoriaId, 'q' => $busqueda]),
            'activa' => $estado === '',
        ]];
        foreach (self::ESTADOS_TEXTO as $clave => $texto) {
            $solapas[] = [
                'texto' => $texto === 'Activa' ? 'Activas' : ($texto === 'De baja' ? 'De baja' : $texto . 's'),
                'cantidad' => $conteo[$clave] ?? 0,
                'url' => $this->urlListado(['estado' => $clave, 'categoria' => $categoriaId, 'q' => $busqueda]),
                'activa' => $estado === $clave,
            ];
        }

        $categorias = [];
        foreach ($this->model->getCategorias() as $categoria) {
            $categorias[] = [
                'id' => (int) $categoria['id'],
                'nombre' => $categoria['nombre'],
                'seleccionada' => (int) $categoria['id'] === $categoriaId,
            ];
        }

        $filtrosUrl = ['estado' => $estado, 'categoria' => $categoriaId, 'q' => $busqueda];

        $this->render->renderiza('editorListado', array_merge($this->datosHeader(), [
            'preguntas' => $preguntas,
            'hay_preguntas' => count($preguntas) > 0,
            'total' => $total,
            'solapas' => $solapas,
            'categorias' => $categorias,
            'estado_filtro' => $estado,
            'busqueda' => $busqueda,
            'hay_filtros' => ($estado !== '' || $categoriaId > 0 || $busqueda !== ''),
            'limpiar_url' => $this->urlListado(),

            'hay_paginas' => $paginas > 1,
            'pagina' => $pagina,
            'paginas' => $paginas,
            'anterior_url' => $pagina > 1 ? $this->urlListado($filtrosUrl + ['pagina' => $pagina - 1]) : null,
            'siguiente_url' => $pagina < $paginas ? $this->urlListado($filtrosUrl + ['pagina' => $pagina + 1]) : null,

            'listado_url' => $this->urlListado(),
            'nueva_url' => $base . '/editor/nueva',
            'reportes_url' => $base . '/editor/reportes',
            'baja_url' => $base . '/editor/baja',
            'reactivar_url' => $base . '/editor/reactivar',
            'csrf' => $this->tokenCsrf(),
            'ok' => $this->mensajeOk($_GET['ok'] ?? ''),
            'error' => $this->mensajeError($_GET['error'] ?? ''),
        ]));
    }

    // ---------------------------------------------------------------- REPORTES

    // GET /editor/reportes  (?todos=1 incluye los de preguntas ya revisadas)
    public function reportes()
    {
        $this->requiereEditor();

        $base = $this->appConfig['base_path_url'];
        $soloPendientes = empty($_GET['todos']);
        $pagina = max(1, (int) ($_GET['pagina'] ?? 1));

        $total = $this->model->contarReportes($soloPendientes);
        $paginas = max(1, (int) ceil($total / EditorModel::REPORTES_POR_PAGINA));
        $pagina = min($pagina, $paginas);

        $reportes = [];
        foreach ($this->model->listarReportes($soloPendientes, $pagina) as $fila) {
            $reportes[] = [
                'fecha' => date('d/m/Y H:i', strtotime($fila['fecha'])),
                'usuario' => $fila['usuario'],
                'motivo' => $fila['motivo'],
                'pregunta_id' => (int) $fila['pregunta_id'],
                'enunciado' => mb_strimwidth($fila['enunciado'], 0, 90, '…'),
                'enunciado_completo' => $fila['enunciado'],
                'categoria' => $fila['categoria'],
                'color' => $this->colorValido($fila['color']),
                'estado_texto' => self::ESTADOS_TEXTO[$fila['estado']] ?? $fila['estado'],
                'estado_clase' => strtolower($fila['estado']),
                'revisar_url' => $base . '/editor/editar?id=' . (int) $fila['pregunta_id'],
            ];
        }

        $urlPagina = function (int $numero) use ($base, $soloPendientes) {
            $parametros = array_filter(['todos' => $soloPendientes ? 0 : 1, 'pagina' => $numero > 1 ? $numero : 0]);
            return $base . '/editor/reportes' . ($parametros ? '?' . http_build_query($parametros) : '');
        };

        $this->render->renderiza('editorReportes', array_merge($this->datosHeader(), [
            'reportes' => $reportes,
            'hay_reportes' => count($reportes) > 0,
            'total' => $total,
            'solo_pendientes' => $soloPendientes,
            'pendientes_url' => $base . '/editor/reportes',
            'todos_url' => $base . '/editor/reportes?todos=1',
            'listado_url' => $this->urlListado(),

            'hay_paginas' => $paginas > 1,
            'pagina' => $pagina,
            'paginas' => $paginas,
            'anterior_url' => $pagina > 1 ? $urlPagina($pagina - 1) : null,
            'siguiente_url' => $pagina < $paginas ? $urlPagina($pagina + 1) : null,
        ]));
    }

    // ---------------------------------------------------------------- ALTA

    // GET /editor/nueva
    public function nueva()
    {
        $this->requiereEditor();

        $this->mostrarFormulario([
            'categoria_id' => 0,
            'enunciado' => '',
            'estado' => 'ACTIVA',
            'respuestas' => [],
        ], 0, null);
    }

    // POST /editor/crear
    public function crear()
    {
        $this->requiereEditor();
        $this->exigirPost();
        $this->validarCsrf();

        $datos = $this->leerFormulario();
        $error = $this->validar($datos, 0);

        if ($error !== null) {
            $this->mostrarFormulario($datos, 0, $error);
            return;
        }

        $this->model->crear(
            $datos['categoria_id'],
            $datos['enunciado'],
            $datos['estado'],
            $this->respuestasCompletas($datos['respuestas'])
        );

        $this->redirigir('/editor/show?ok=creada');
    }

    // ---------------------------------------------------------------- MODIFICACIÓN

    // GET /editor/editar?id=N
    public function editar()
    {
        $this->requiereEditor();

        $pregunta = $this->model->getPregunta((int) ($_GET['id'] ?? 0));
        if ($pregunta === null) {
            $this->redirigir('/editor/show?error=no_encontrada');
        }

        $respuestas = [];
        foreach ($pregunta['respuestas'] as $respuesta) {
            $respuestas[] = [
                'id' => (int) $respuesta['id'],
                'texto' => $respuesta['texto'],
                'es_correcta' => (int) $respuesta['es_correcta'] === 1,
            ];
        }

        $this->mostrarFormulario([
            'categoria_id' => (int) $pregunta['categoria_id'],
            'enunciado' => $pregunta['enunciado'],
            'estado' => $pregunta['estado'],
            'respuestas' => $respuestas,
        ], (int) $pregunta['id'], null);
    }

    // POST /editor/actualizar
    public function actualizar()
    {
        $editorId = $this->requiereEditor();
        $this->exigirPost();
        $this->validarCsrf();

        $id = (int) ($_POST['id'] ?? 0);
        $preguntaActual = $this->model->getPregunta($id);
        if ($preguntaActual === null) {
            $this->redirigir('/editor/show?error=no_encontrada');
        }

        $datos = $this->leerFormulario();
        $error = $this->validar($datos, $id);

        if ($error !== null) {
            $this->mostrarFormulario($datos, $id, $error);
            return;
        }

        $this->model->actualizar(
            $id,
            $datos['categoria_id'],
            $datos['enunciado'],
            $datos['estado'],
            $this->respuestasCompletas($datos['respuestas'])
        );

        // Si salio de REPORTADA, los reportes pendientes quedan resueltos
        if ($preguntaActual['estado'] === 'REPORTADA' && $datos['estado'] !== 'REPORTADA') {
            $this->model->marcarReportesResueltos($id, $editorId);
        }

        $this->redirigir('/editor/show?ok=actualizada');
    }

    // ---------------------------------------------------------------- BAJA

    // POST /editor/baja
    public function baja()
    {
        $this->cambiarEstadoDesdePost('BAJA', 'baja');
    }

    // POST /editor/reactivar
    public function reactivar()
    {
        $this->cambiarEstadoDesdePost('ACTIVA', 'reactivada');
    }

    private function cambiarEstadoDesdePost(string $estado, string $mensaje)
    {
        $editorId = $this->requiereEditor();
        $this->exigirPost();
        $this->validarCsrf();

        $idPregunta = (int) ($_POST['id'] ?? 0);
        $pregunta = $this->model->getPregunta($idPregunta);
        if ($pregunta === null) {
            $this->redirigir('/editor/show?error=no_encontrada');
        }

        $this->model->cambiarEstado($idPregunta, $estado);
        if ($pregunta['estado'] === 'REPORTADA' && $estado !== 'REPORTADA') {
            $this->model->marcarReportesResueltos($idPregunta, $editorId);
        }
        $this->redirigir('/editor/show?ok=' . $mensaje);
    }

    // ---------------------------------------------------------------- FORMULARIO

    private function leerFormulario(): array
    {
        $enviadas = (isset($_POST['respuestas']) && is_array($_POST['respuestas'])) ? $_POST['respuestas'] : [];
        $correcta = isset($_POST['correcta']) ? (int) $_POST['correcta'] : -1;
        $cantidad = min(max(self::CANTIDAD_RESPUESTAS, count($enviadas)), 12);

        $respuestas = [];
        for ($i = 0; $i < $cantidad; $i++) {
            $fila = (isset($enviadas[$i]) && is_array($enviadas[$i])) ? $enviadas[$i] : [];
            $respuestas[] = [
                'id' => (int) ($fila['id'] ?? 0),
                'texto' => trim((string) ($fila['texto'] ?? '')),
                'es_correcta' => $i === $correcta,
            ];
        }

        return [
            'categoria_id' => (int) ($_POST['categoria_id'] ?? 0),
            'enunciado' => trim((string) ($_POST['enunciado'] ?? '')),
            'estado' => strtoupper(trim((string) ($_POST['estado'] ?? 'ACTIVA'))),
            'respuestas' => $respuestas,
        ];
    }

    private function respuestasCompletas(array $respuestas): array
    {
        return array_values(array_filter($respuestas, function ($respuesta) {
            return $respuesta['texto'] !== '';
        }));
    }

    // Devuelve el mensaje de error, o null si todo está bien
    private function validar(array $datos, int $preguntaId)
    {
        if (!$this->categoriaExiste($datos['categoria_id'])) {
            return 'Elegí una categoría válida.';
        }
        if ($datos['enunciado'] === '') {
            return 'Escribí el enunciado de la pregunta.';
        }
        if (mb_strlen($datos['enunciado']) > 500) {
            return 'El enunciado no puede superar los 500 caracteres.';
        }
        if (!in_array($datos['estado'], EditorModel::ESTADOS, true)) {
            return 'El estado elegido no es válido.';
        }
        if ($this->model->existeEnunciado($datos['enunciado'], $preguntaId)) {
            return 'Ya existe una pregunta con ese enunciado.';
        }

        $completas = $this->respuestasCompletas($datos['respuestas']);
        if (count($completas) < self::CANTIDAD_RESPUESTAS) {
            return 'Cada pregunta lleva ' . self::CANTIDAD_RESPUESTAS . ' respuestas: completá las que faltan.';
        }
        if (count($completas) > self::CANTIDAD_RESPUESTAS) {
            return 'Cada pregunta lleva exactamente ' . self::CANTIDAD_RESPUESTAS . ' respuestas: dejá vacías las que sobran.';
        }

        $vistos = [];
        $correctas = 0;
        foreach ($completas as $respuesta) {
            if (mb_strlen($respuesta['texto']) > 255) {
                return 'Cada respuesta puede tener hasta 255 caracteres.';
            }
            $clave = mb_strtolower($respuesta['texto']);
            if (in_array($clave, $vistos, true)) {
                return 'Hay respuestas repetidas.';
            }
            $vistos[] = $clave;

            if ($respuesta['es_correcta']) {
                $correctas++;
            }
        }

        if ($correctas !== 1) {
            return 'Marcá cuál es la respuesta correcta (tiene que tener texto).';
        }

        return null;
    }

    private function categoriaExiste(int $categoriaId): bool
    {
        foreach ($this->model->getCategorias() as $categoria) {
            if ((int) $categoria['id'] === $categoriaId) {
                return true;
            }
        }
        return false;
    }

    // Muestra el formulario de alta ($preguntaId = 0) o de modificación
    private function mostrarFormulario(array $datos, int $preguntaId, $error)
    {
        $base = $this->appConfig['base_path_url'];
        $esEdicion = $preguntaId > 0;

        $categorias = [];
        foreach ($this->model->getCategorias() as $categoria) {
            $categorias[] = [
                'id' => (int) $categoria['id'],
                'nombre' => $categoria['nombre'],
                'seleccionada' => (int) $categoria['id'] === (int) $datos['categoria_id'],
            ];
        }

        $estados = [];
        foreach (self::ESTADOS_TEXTO as $clave => $texto) {
            $estados[] = [
                'valor' => $clave,
                'texto' => $texto,
                'seleccionado' => $clave === $datos['estado'],
            ];
        }

        // Siempre se muestran las 4 filas obligatorias. Una pregunta vieja con más respuestas
        // muestra además las que sobran, para que el editor las vacíe.
        $filas = max(self::CANTIDAD_RESPUESTAS, count($datos['respuestas']));
        $respuestas = [];
        for ($i = 0; $i < $filas; $i++) {
            $respuesta = $datos['respuestas'][$i] ?? ['id' => 0, 'texto' => '', 'es_correcta' => false];
            $respuestas[] = [
                'indice' => $i,
                'letra' => chr(65 + $i),
                'id' => (int) $respuesta['id'],
                'texto' => $respuesta['texto'],
                'es_correcta' => (bool) $respuesta['es_correcta'],
                'obligatoria' => $i < self::CANTIDAD_RESPUESTAS,
                'sobrante' => $i >= self::CANTIDAD_RESPUESTAS,
            ];
        }

        // Motivos de los reportes que todavia no se revisaron (columna lateral del formulario)
        $reportes = $esEdicion ? $this->model->getReportesPendientesConMotivo($preguntaId) : [];

        $this->render->renderiza('editorFormulario', array_merge($this->datosHeader(), [
            'reportes' => $reportes,
            'hay_reportes' => count($reportes) > 0,
            'cantidad_reportes' => count($reportes),
            'sin_reportes_registrados' => $esEdicion && $datos['estado'] === 'REPORTADA' && count($reportes) === 0,
            'titulo' => $esEdicion ? 'Modificar pregunta' : 'Nueva pregunta',
            'texto_boton' => $esEdicion ? 'Guardar cambios' : 'Crear pregunta',
            'es_edicion' => $esEdicion,
            'pregunta_id' => $preguntaId,
            'accion_url' => $base . ($esEdicion ? '/editor/actualizar' : '/editor/crear'),
            'cancelar_url' => $this->urlListado(),
            'enunciado' => $datos['enunciado'],
            'categorias' => $categorias,
            'estados' => $estados,
            'respuestas' => $respuestas,
            'csrf' => $this->tokenCsrf(),
            'error' => $error,
        ]));
    }

    // ---------------------------------------------------------------- SEGURIDAD

    // Solo entra quien tiene rol EDITOR. El rol se lee de la base en cada pedido
    // (no de la sesión), así un cambio de rol se aplica de inmediato.
    private function requiereEditor(): int
    {
        if (!isset($_SESSION['usuario_id'])) {
            $this->redirigir($this->appConfig['login_show_url']);
        }

        $usuarioId = (int) $_SESSION['usuario_id'];
        $usuario = $this->usuarioModel->buscarPorId($usuarioId);

        if (!$usuario || strtoupper((string) ($usuario['rol'] ?? '')) !== self::ROL_EDITOR) {
            $this->redirigir($this->appConfig['lobby_url']);
        }

        return $usuarioId;
    }

    private function exigirPost()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirigir('/editor/show');
        }
    }

    // Token anti-CSRF: evita que otro sitio dispare altas, bajas o cambios en nombre del editor
    private function tokenCsrf(): string
    {
        if (empty($_SESSION['csrf_editor'])) {
            $_SESSION['csrf_editor'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_editor'];
    }

    private function validarCsrf()
    {
        $enviado = (string) ($_POST['csrf'] ?? '');
        $esperado = (string) ($_SESSION['csrf_editor'] ?? '');

        if ($esperado === '' || !hash_equals($esperado, $enviado)) {
            $this->redirigir('/editor/show?error=csrf');
        }
    }

    // ---------------------------------------------------------------- AUXILIARES

    private function estadoValido($estado): string
    {
        $estado = strtoupper(trim((string) $estado));
        return in_array($estado, EditorModel::ESTADOS, true) ? $estado : '';
    }

    private function urlListado(array $parametros = []): string
    {
        $parametros = array_filter($parametros, function ($valor) {
            return $valor !== '' && $valor !== 0 && $valor !== '0' && $valor !== null;
        });
        $consulta = http_build_query($parametros);

        return $this->appConfig['base_path_url'] . '/editor/show' . ($consulta !== '' ? '?' . $consulta : '');
    }

    private function mensajeOk($codigo)
    {
        $mensajes = [
            'creada' => 'La pregunta se creó correctamente.',
            'actualizada' => 'La pregunta se modificó correctamente.',
            'baja' => 'La pregunta se dio de baja: ya no aparece en el juego.',
            'reactivada' => 'La pregunta se reactivó y vuelve a aparecer en el juego.',
        ];
        return $mensajes[$codigo] ?? null;
    }

    private function mensajeError($codigo)
    {
        $mensajes = [
            'no_encontrada' => 'No se encontró la pregunta.',
            'csrf' => 'La operación no se pudo verificar. Probá de nuevo.',
        ];
        return $mensajes[$codigo] ?? null;
    }

    private function colorValido($color): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', (string) $color) ? $color : '#62d4b8';
    }

    private function redirigir(string $ruta)
    {
        header('Location: ' . $this->appConfig['base_path_url'] . $ruta);
        exit();
    }

    private function datosHeader(): array
    {
        $base = $this->appConfig['base_path_url'];

        return [
            'home_url' => $base . '/editor/show',
            'base_url' => $base,
            'base_path_url' => $base,
            'ranking_show_url' => $base . $this->appConfig['ranking_show_url'],
            'logout_url' => $base . $this->appConfig['logout_url'],
            'mostrar_ranking' => false,
            'mostrar_logout' => true,
            'mostrar_perfil' => true,
            'perfil_url' => $base . $this->appConfig['perfil_url'],
            'mostrar_editor' => true,
            'editor_url' => $base . '/editor/show',
        ];
    }
}