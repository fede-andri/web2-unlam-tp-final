<?php

namespace app\controller;

use Request;

class AdminController
{
    private $render;
    private $usuarioModel;
    private $appConfig;
    //private $preguntaModel;
    private $adminModel;
    private $monitorModel;
    private $monitorCodigo;

    public function __construct(
        $render,
        $usuarioModel,
        $appConfig,
        //$preguntaModel = null
        $adminModel,
        $monitorModel,
        $monitorCodigo
    )
    {
        $this->monitorCodigo = $monitorCodigo;
        $this->render = $render;
        $this->usuarioModel = $usuarioModel;
        $this->appConfig = $appConfig;
        $this->adminModel = $adminModel;
        $this->monitorModel = $monitorModel;
        //$this->preguntaModel = $preguntaModel;
    }

    public function show()
    {
        $this->requiereAdmin();

        //$cantidadPendientes = $this->preguntaModel ? $this->preguntaModel->contarPreguntasPendientes() : 0;

        $this->render->renderiza(
            'admin',
            $this->datosAdminBase()
        );
    }

    // ---------------------------------------------------------------- MONITOR EN TIEMPO REAL

    // GET /admin/monitor : la página. Los datos los trae por AJAX desde monitorDatos().
    public function monitor()
    {
        $this->requiereAdmin();

        $this->render->renderiza('adminMonitor', array_merge($this->datosAdminBase(), [
            'monitor_datos_url' => $this->appConfig['base_path_url'] . '/admin/monitorDatos',
            'monitor_codigo_url' => $this->appConfig['base_path_url'] . '/admin/monitorCodigo',
            'indice_codigo' => $this->monitorCodigo->indice(),
            'intervalo_ms' => 5000,
            'minutos_conectado' => \app\model\MonitorModel::MINUTOS_CONECTADO,
        ]));
    }

    // GET /admin/monitorCodigo?estado=partidas.tiempo : qué hace un estado y el código que lo maneja (AJAX)
    public function monitorCodigo()
    {
        $this->exigirAdminJson();

        $estado = (string) ($_GET['estado'] ?? '');
        if (!$this->monitorCodigo->existe($estado)) {
            $this->responderJson(404, ['ok' => false, 'mensaje' => 'Estado desconocido.']);
        }

        $this->responderJson(200, ['ok' => true, 'estado' => $this->monitorCodigo->getEstado($estado)]);
    }

    // Para los endpoints AJAX: en vez de redirigir, responde 401 en JSON
    private function exigirAdminJson()
    {
        $usuario = isset($_SESSION['usuario_id']) ? $this->usuarioModel->buscarPorId($_SESSION['usuario_id']) : null;
        if (!$usuario || $usuario['rol'] !== 'ADMIN') {
            $this->responderJson(401, ['ok' => false, 'mensaje' => 'Sesión vencida o sin permisos de administrador.']);
        }
    }

    // GET /admin/monitorDatos : foto del estado de la app en JSON (AJAX)
    public function monitorDatos()
    {
        $this->exigirAdminJson();

        $conectados = [];
        $usuarios = ['desconectado' => 0, 'lobby' => 0, 'jugando' => 0, 'staff' => 0];

        foreach ($this->monitorModel->getConectados() as $fila) {
            $esJugador = $fila['rol'] === 'JUGADOR';
            $estado = !$esJugador ? 'staff' : ((int) $fila['jugando'] === 1 ? 'jugando' : 'lobby');
            $usuarios[$estado]++;

            $conectados[] = [
                'usuario' => $fila['usuario'],
                'rol' => $fila['rol'],
                'estado' => $estado,
                'hace_segundos' => (int) $fila['hace_segundos'],
            ];
        }
        $usuarios['desconectado'] = max(0, $this->monitorModel->contarJugadores() - $usuarios['lobby'] - $usuarios['jugando']);

        $enCurso = [];
        foreach ($this->monitorModel->getPartidasEnCurso() as $fila) {
            $enCurso[] = [
                'id' => (int) $fila['id'],
                'usuario' => $fila['usuario'],
                'categoria' => $fila['categoria'] ?? 'Sin categoría',
                'color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) $fila['color']) ? $fila['color'] : '#62d4b8',
                'puntaje' => (int) $fila['puntaje'],
                'duracion_segundos' => (int) $fila['duracion_segundos'],
                'restantes' => $fila['restantes'] === null ? null : (int) $fila['restantes'],
            ];
        }

        $actividad = [];
        foreach ($this->monitorModel->getActividadReciente() as $fila) {
            $actividad[] = [
                'tipo' => $fila['tipo'],
                'usuario' => $fila['usuario'],
                'detalle' => $fila['detalle'],
                'hora' => $fila['hora'],
                'hace_segundos' => (int) $fila['hace_segundos'],
            ];
        }

        $this->responderJson(200, [
            'ok' => true,
            'generado' => $this->monitorModel->getHoraActual(),
            'usuarios' => $usuarios,
            'conectados' => $conectados,
            'partidas' => $this->monitorModel->contarPartidasPorEstado(),
            'en_curso' => $enCurso,
            'preguntas' => $this->monitorModel->contarPreguntasPorEstado(),
            'actividad' => $actividad,
        ]);
    }

    private function responderJson(int $status, array $datos)
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($datos);
        exit();
    }

    public function metricas()
    {
        $periodo = $_GET['periodo'] ?? 'anio';
        $this->render->renderiza(
            'adminMetricas',
            [
                'jugadores' => $this->adminModel->contarJugadores(),
                'partidas' => $this->adminModel->contarPartidas($periodo),
                'preguntas_creadas' => $this->adminModel->contarPreguntasCreadas($periodo),
                'usuarios_nuevos' => $this->adminModel->contarUsuariosNuevosHoy($periodo),
                'base_url' => $this->appConfig['base_path_url'],
                'mostrar_logout' => true,
                'logout_url' => $this->appConfig['base_path_url'] . $this->appConfig['logout_url'],
                'admin_url' => $this->appConfig['base_path_url'] . $this->appConfig['admin_show_url'],
                'es_dia'     => $periodo === 'dia',
                'es_semana'  => $periodo === 'semana',
                'es_mes'     => $periodo === 'mes',
                'es_anio'    => $periodo === 'anio'
            ]
        );
    }

    public function estadisticas()
    {
        $periodo = $_GET['periodo'] ?? 'anio';
        $this->render->renderiza('adminEstadisticas',
            array_merge(
                $this->obtenerDatosEstadisticas($periodo),
                [
                    'es_dia'     => $periodo === 'dia',
                    'es_semana'  => $periodo === 'semana',
                    'es_mes'     => $periodo === 'mes',
                    'es_anio'    => $periodo === 'anio',
                ]
            )
        );
    }

    public function gestion()
    {
        $usuarios = $this->adminModel->obtenerUsuarios();

        $this->render->renderiza(
            'adminGestion',
            [
                'usuarios' => $usuarios,
                'admin_url' => $this->appConfig['base_path_url'] . $this->appConfig['admin_show_url'],
                'actualizar_rol_usuario_url' => $this->appConfig['base_path_url'] . $this->appConfig['actualizar_rol_usuario_url'],
                'rol_actualizado' => isset($_GET['rol_actualizado']),
            ]
        );
    }

    public function actualizarRol(){
        $id = $_GET['id'] ?? null;
        $rol = $_GET['rol'] ?? null;

        if (!$id || !$rol) {
            header('Location:' . $this->appConfig['base_path_url'] . $this->appConfig['gestion_url']);
            exit();
        }

        $rolesPermitidos = [
            'ADMIN',
            'EDITOR',
            'JUGADOR'
        ];

        if (!in_array($rol, $rolesPermitidos)) {
            header('Location:' . $this->appConfig['base_path_url'] . $this->appConfig['gestion_url']);
            exit();
        }
        $this->adminModel->actualizarRolUsuario($id, $rol);
        header('Location:' . $this->appConfig['base_path_url'] . $this->appConfig['gestion_url'] . "?rol_actualizado=ok");
        exit();
    }

    private function prepararGrafico(
        array $datos,
        string $campoLabel
    )
    {
        return [
            'labels' => $this->obtenerLabels($datos, $campoLabel),
            'datos' => $this->obtenerValores($datos)
        ];
    }

    private function obtenerLabels(array $datos, string $campo)
    {
        return json_encode(
            array_column(
                $datos,
                $campo
            )
        );
    }

    private function obtenerValores(array $datos)
    {
        return json_encode(
            array_column(
                $datos,
                'total'
            )
        );
    }

    //Va a Editor
//    public function sugerencias()
//    {
//        $this->requiereAdmin();
//
//        $preguntas = $this->preguntaModel ? $this->preguntaModel->getPreguntasPendientes() : [];
//        $base = $this->appConfig['base_path_url'];
//        $success = Request::get('success');
//        $error = Request::get('error');
//
//        $this->render->renderiza(
//            'adminSugerencias',
//            array_merge($this->datosAdminBase(), [
//                'preguntas' => $preguntas,
//                'hay_preguntas' => count($preguntas) > 0,
//                'aprobar_url' => $base . '/admin/aprobarSugerencia',
//                'rechazar_url' => $base . '/admin/rechazarSugerencia',
//                'success' => $success ? urldecode($success) : null,
//                'error' => $error ? urldecode($error) : null,
//            ])
//        );
//    }

//    public function aprobarSugerencia()
//    {
//        $this->procesarEstadoSugerencia('ACTIVA', 'La pregunta sugerida fue aprobada y ya está activa en el juego.');
//    }
//
//    public function rechazarSugerencia()
//    {
//        $this->procesarEstadoSugerencia('BAJA', 'La pregunta sugerida fue rechazada y dada de baja.');
//    }
//
//    private function procesarEstadoSugerencia(string $estado, string $mensajeOk): void
//    {
//        $this->requiereAdmin();
//
//        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
//            $this->redirigir('/admin/sugerencias');
//        }
//
//        $preguntaId = (int) Request::post('pregunta_id', 0);
//        if ($preguntaId <= 0 || !$this->preguntaModel) {
//            $this->redirigir('/admin/sugerencias?error=' . urlencode('Pregunta inválida.'));
//        }
//
//        $this->preguntaModel->cambiarEstadoPregunta($preguntaId, $estado);
//        $this->redirigir('/admin/sugerencias?success=' . urlencode($mensajeOk));
//    }

    private function requiereAdmin(): array
    {
        if (!isset($_SESSION['usuario_id'])) {
            $this->redirigir($this->appConfig['login_show_url']);
        }

        $usuario = $this->usuarioModel->buscarPorId($_SESSION['usuario_id']);
        if (!$usuario || $usuario['rol'] !== 'ADMIN') {
            $this->redirigir($this->appConfig['lobby_url']);
        }

        return $usuario;
    }

    private function datosAdminBase(): array
    {
        $base = $this->appConfig['base_path_url'];

        return [
            'base_url' => $base,
            'home_url' => $base . $this->appConfig['admin_show_url'],
            'mostrar_logout' => true,
            'logout_url' => $base . $this->appConfig['logout_url'],
            'es_admin' => true,
            'admin_url' => $base . $this->appConfig['admin_show_url'],
            //'sugerencias_url' => $base . '/admin/sugerencias',
            'metricas_url' => $this->appConfig['base_path_url']. $this->appConfig['metricas_url'],
            'estadisticas_url' => $this->appConfig['base_path_url']. $this->appConfig['estadisticas_url'],
            'gestion_url' => $this->appConfig['base_path_url'] . $this->appConfig['gestion_url'] ,
            'monitor_url' => $base . '/admin/monitor',
        ];
    }

    public function obtenerDatosEstadisticas($periodo): array
    {
        $sexos = $this->adminModel->obtenerUsuariosPorSexo($periodo);
        $paises = $this->adminModel->obtenerUsuariosPorPais($periodo);
        $edades = $this->adminModel->obtenerUsuariosPorEdad($periodo);
        $aciertos = $this->adminModel->obtenerAciertosPorRango($periodo);
        $graficoSexo = $this->prepararGrafico($sexos, 'sexo');
        $graficoEdad = $this->prepararGrafico($edades, 'rango');
        $graficoPais = $this->prepararGrafico($paises, 'pais');
        $graficoAciertos = $this->prepararGrafico($aciertos, 'rango');
        return [
            'paises' => $paises,
            'sexos' => $sexos,
            'edades' => $edades,
            'aciertos' => $aciertos,
            'sexos_labels_json' => $graficoSexo['labels'],
            'sexos_datos_json' => $graficoSexo['datos'],
            'edades_labels_json' => $graficoEdad['labels'],
            'edades_datos_json' => $graficoEdad['datos'],
            'paises_labels_json' => $graficoPais['labels'],
            'paises_datos_json' => $graficoPais['datos'],
            'aciertos_labels_json' => $graficoAciertos['labels'],
            'aciertos_datos_json' => $graficoAciertos['datos'],
            'hay_datos_sexo' => $this->tieneDatos($sexos),
            'hay_datos_edad' => $this->tieneDatos($edades),
            'hay_datos_pais' => $this->tieneDatos($paises),
            'hay_datos_aciertos' => $this->tieneDatos($aciertos),
            'admin_url' => $this->appConfig['base_path_url'] . $this->appConfig['admin_show_url'],
            'base_url' => $this->appConfig['base_path_url']
        ];
    }

    public function tieneDatos($datos): bool
    {
        return array_sum(array_column($datos, 'total')) > 0;
    }

    private function redirigir(string $ruta): void
    {
        header('Location: ' . $this->appConfig['base_path_url'] . $ruta);
        exit();
    }
}
