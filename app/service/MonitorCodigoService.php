<?php

namespace app\service;

// Ventana de código del monitor: para cada estado de los diagramas dice qué hace,
// qué revisar si falla, y devuelve el código REAL de las funciones que lo manejan.
// El código se lee del archivo en el momento con ReflectionMethod, así siempre coincide
// con lo que está en el repo (archivo y números de línea incluidos).
class MonitorCodigoService
{
    const PARTIDA_CTRL = 'app\controller\PartidaController';
    const PARTIDA_MODEL = 'app\model\PartidaModel';
    const MONITOR_MODEL = 'app\model\MonitorModel';
    const USUARIO_MODEL = 'app\model\UsuarioModel';
    const LOGIN_CTRL = 'app\controller\LoginController';
    const EDITOR_CTRL = 'app\controller\EditorController';
    const EDITOR_MODEL = 'app\model\EditorModel';
    const PREGUNTA_CTRL = 'app\controller\PreguntaController';
    const PREGUNTA_MODEL = 'app\model\PreguntaModel';
    const CONFIGURATION = 'app\Configuration';

    // Solo se puede pedir el código de estos estados (lista cerrada: nunca se lee un archivo arbitrario)
    private function catalogo(): array
    {
        return [
            // ------------------------------------------------------------ JUGADOR
            'usuarios.desconectado' => [
                'diagrama' => 'Jugador',
                'titulo' => 'Desconectado',
                'comportamiento' => 'El jugador no hizo ningún pedido en los últimos ' . \app\model\MonitorModel::MINUTOS_CONECTADO
                    . ' minutos, o cerró sesión. Al hacer logout se borra usuarios.ultima_actividad y deja de figurar como conectado en el acto.',
                'revisar' => [
                    'Si alguien que cerró sesión sigue apareciendo conectado: LoginController::logout() tiene que llamar a marcarDesconectado().',
                    'Si nadie aparece conectado: falta correr migracion-monitor.sql (columna ultima_actividad).',
                ],
                'fragmentos' => [
                    [self::MONITOR_MODEL, 'condicionConectado', 'Regla que decide si un usuario está conectado.'],
                    [self::LOGIN_CTRL, 'logout', 'Cierre de sesión.'],
                    [self::USUARIO_MODEL, 'marcarDesconectado', 'Borra la marca de actividad.'],
                ],
            ],
            'usuarios.lobby' => [
                'diagrama' => 'Jugador',
                'titulo' => 'En el lobby',
                'comportamiento' => 'Jugador conectado sin partida en curso vigente. Cada pedido que hace actualiza ultima_actividad (como mucho una vez cada 15 s).',
                'revisar' => [
                    'Si un jugador logueado no aparece: revisar que index.php llame a Configuration::registrarActividad().',
                    'Si aparece en el lobby estando en una partida: revisar condicionPartidaViva() (estado EN_CURSO y pregunta sin vencer).',
                ],
                'fragmentos' => [
                    [self::LOGIN_CTRL, 'login', 'Inicio de sesión: carga usuario_id y rol en la sesión.'],
                    [self::CONFIGURATION, 'registrarActividad', 'Se ejecuta en cada pedido desde index.php.'],
                    [self::USUARIO_MODEL, 'registrarActividad', 'Guarda la hora del último pedido.'],
                    [self::MONITOR_MODEL, 'getConectados', 'Consulta que arma la lista de conectados y si están jugando.'],
                ],
            ],
            'usuarios.jugando' => [
                'diagrama' => 'Jugador',
                'titulo' => 'Jugando',
                'comportamiento' => 'Jugador conectado con una partida EN_CURSO cuya pregunta todavía no venció. Entra al elegir categoría en la ruleta y sale cuando la partida termina.',
                'revisar' => [
                    'Si no pasa a "Jugando" al iniciar: revisar confirmarCategoria() y crearPartida().',
                    'Si queda "Jugando" para siempre: la partida no se está cerrando (ver terminarPartida()).',
                ],
                'fragmentos' => [
                    [self::PARTIDA_CTRL, 'confirmarCategoria', 'Crea la partida al elegir categoría.'],
                    [self::PARTIDA_MODEL, 'crearPartida', 'INSERT de la partida en estado EN_CURSO.'],
                    [self::MONITOR_MODEL, 'condicionPartidaViva', 'Condición SQL de "partida en curso vigente".'],
                ],
            ],

            // ------------------------------------------------------------ PARTIDA
            'partidas.en_curso' => [
                'diagrama' => 'Partida',
                'titulo' => 'En curso',
                'comportamiento' => 'La partida tiene una pregunta asignada con su temporizador. Cada respuesta correcta suma un punto y asigna la siguiente pregunta (transición "respuesta correcta").',
                'revisar' => [
                    'Si el puntaje no sube: revisar responder() → sumarPunto().',
                    'Si se repiten preguntas: revisar asignarSiguientePregunta() / elegirPregunta().',
                ],
                'fragmentos' => [
                    [self::PARTIDA_CTRL, 'responder', 'Recibe la respuesta y decide si sigue o termina.'],
                    [self::PARTIDA_MODEL, 'registrarRespuesta', 'Guarda la respuesta y devuelve si acertó.'],
                    [self::PARTIDA_MODEL, 'asignarSiguientePregunta', 'Elige la próxima pregunta y reinicia el temporizador.'],
                ],
            ],
            'partidas.vencidas' => [
                'diagrama' => 'Partida',
                'titulo' => 'En curso con el tiempo vencido',
                'comportamiento' => 'La partida sigue EN_CURSO pero su pregunta venció (por ejemplo, el jugador cerró la pestaña). Se cierra como "Tiempo agotado" la próxima vez que ese jugador hace un pedido al juego.',
                'revisar' => [
                    'Es normal que haya algunas. Si crecen sin parar, revisar que jugar() y responder() llamen a terminarPartidaPorTiempo().',
                ],
                'fragmentos' => [
                    [self::PARTIDA_CTRL, 'terminarPartidaPorTiempo', 'Cierra la partida si el tiempo venció.'],
                    [self::PARTIDA_MODEL, 'tiempoAgotado', 'Compara la hora actual con pregunta_expira_en.'],
                ],
            ],
            'partidas.error' => [
                'diagrama' => 'Partida',
                'titulo' => 'Terminada · Respuesta incorrecta',
                'comportamiento' => 'El jugador eligió una respuesta incorrecta: la respuesta queda con acerto = 0 y la partida pasa a TERMINADA con fecha_fin.',
                'revisar' => [
                    'Si una respuesta correcta termina la partida: revisar registrarRespuesta() (comparación con es_correcta).',
                ],
                'fragmentos' => [
                    [self::PARTIDA_CTRL, 'responder', 'Si no acertó, termina la partida.'],
                    [self::PARTIDA_MODEL, 'registrarRespuesta', 'Marca acerto = 0 o 1.'],
                    [self::PARTIDA_MODEL, 'terminarPartida', 'Pasa la partida a TERMINADA.'],
                ],
            ],
            'partidas.tiempo' => [
                'diagrama' => 'Partida',
                'titulo' => 'Terminada · Tiempo agotado',
                'comportamiento' => 'Se acabaron los segundos de la pregunta. El navegador avisa a /partida/tiempoAgotado y el servidor lo confirma con su propio reloj (1 s de tolerancia); queda motivo_fin = TIEMPO.',
                'revisar' => [
                    'Si corta antes de tiempo: revisar tiempoAgotado() y la zona horaria de MySQL.',
                ],
                'fragmentos' => [
                    [self::PARTIDA_CTRL, 'tiempoAgotado', 'Endpoint al que avisa el temporizador del navegador.'],
                    [self::PARTIDA_MODEL, 'tiempoAgotado', 'Verifica en la base si venció.'],
                    [self::PARTIDA_MODEL, 'terminarPorTiempo', 'Termina con motivo_fin = TIEMPO.'],
                ],
            ],
            'partidas.sin_preguntas' => [
                'diagrama' => 'Partida',
                'titulo' => 'Terminada · Sin preguntas',
                'comportamiento' => 'No quedaban preguntas para asignar (asignarSiguientePregunta devolvió false): el jugador respondió bien la última pregunta disponible de la categoría.',
                'revisar' => [
                    'Si pasa muy seguido: hay pocas preguntas ACTIVAS en esa categoría o elegirPregunta() filtra de más.',
                ],
                'fragmentos' => [
                    [self::PARTIDA_MODEL, 'asignarSiguientePregunta', 'Devuelve false si no hay pregunta para asignar.'],
                    [self::PARTIDA_MODEL, 'elegirPregunta', 'Consulta que elige la pregunta.'],
                    [self::PARTIDA_CTRL, 'responder', 'Si acierta y no hay otra pregunta, termina la partida.'],
                ],
            ],

            // ------------------------------------------------------------ PREGUNTA
            'preguntas.PENDIENTE' => [
                'diagrama' => 'Pregunta',
                'titulo' => 'Pendiente',
                'comportamiento' => 'Pregunta sugerida por un jugador. No aparece en el juego hasta que se apruebe (pase a ACTIVA).',
                'revisar' => [
                    'Si una sugerencia no aparece como pendiente: revisar sugerirPregunta() (INSERT con estado PENDIENTE).',
                ],
                'fragmentos' => [
                    [self::PREGUNTA_CTRL, 'guardar', 'Recibe el formulario de sugerencia.'],
                    [self::PREGUNTA_MODEL, 'sugerirPregunta', 'INSERT con estado PENDIENTE.'],
                ],
            ],
            'preguntas.ACTIVA' => [
                'diagrama' => 'Pregunta',
                'titulo' => 'Activa',
                'comportamiento' => 'Única que puede salir en las partidas. Llega así al crearla un editor, al aprobar una pendiente, al corregir una reportada o al reactivar una de baja.',
                'revisar' => [
                    'Si una pregunta activa no sale nunca: revisar elegirPregunta() (filtro por estado y categoría).',
                ],
                'fragmentos' => [
                    [self::EDITOR_CTRL, 'crear', 'Alta de una pregunta por el editor.'],
                    [self::EDITOR_CTRL, 'reactivar', 'Vuelve a ACTIVA una pregunta de baja.'],
                    [self::EDITOR_MODEL, 'cambiarEstado', 'UPDATE del estado.'],
                ],
            ],
            'preguntas.REPORTADA' => [
                'diagrama' => 'Pregunta',
                'titulo' => 'Reportada',
                'comportamiento' => 'Un jugador la reportó (AJAX) desde la pantalla de resultado, con la partida ya terminada: así reportar no sirve para saltearse una pregunta. Solo puede reportar preguntas de sus propias partidas terminadas, una vez cada una. La pregunta sale del juego y queda para que un editor la revise.',
                'revisar' => [
                    'Si reportar da error: falta la tabla reportes (migracion-reportes.sql).',
                    'Si deja reportar dos veces: revisar yaReportoPregunta() y la clave única uk_reporte_pregunta_usuario.',
                ],
                'fragmentos' => [
                    [self::PARTIDA_CTRL, 'reportar', 'Endpoint AJAX que responde JSON.'],
                    [self::PARTIDA_MODEL, 'preguntaDePartidaTerminada', 'Solo deja reportar preguntas de partidas terminadas del jugador.'],
                    [self::PARTIDA_MODEL, 'reportarPregunta', 'Guarda el reporte y marca la pregunta REPORTADA.'],
                    [self::PARTIDA_MODEL, 'yaReportoPregunta', 'Evita reportes duplicados.'],
                ],
            ],
            'preguntas.BAJA' => [
                'diagrama' => 'Pregunta',
                'titulo' => 'De baja',
                'comportamiento' => 'Baja lógica: la fila no se borra (las partidas jugadas la referencian) pero deja de salir en el juego. Se puede reactivar.',
                'revisar' => [
                    'Si dar de baja falla con "no se pudo verificar": es el token CSRF (validarCsrf()).',
                ],
                'fragmentos' => [
                    [self::EDITOR_CTRL, 'baja', 'Acción del botón "Dar de baja".'],
                    [self::EDITOR_CTRL, 'cambiarEstadoDesdePost', 'Valida y cambia el estado.'],
                    [self::EDITOR_MODEL, 'cambiarEstado', 'UPDATE del estado.'],
                ],
            ],
        ];
    }

    public function existe(string $estado): bool
    {
        return isset($this->catalogo()[$estado]);
    }

    // Lista corta para el índice de la ventana de código
    public function indice(): array
    {
        $indice = [];
        foreach ($this->catalogo() as $clave => $estado) {
            $indice[] = ['clave' => $clave, 'diagrama' => $estado['diagrama'], 'titulo' => $estado['titulo']];
        }
        return $indice;
    }

    public function getEstado(string $estado): array
    {
        $datos = $this->catalogo()[$estado];

        $fragmentos = [];
        foreach ($datos['fragmentos'] as [$clase, $metodo, $explicacion]) {
            $fragmentos[] = array_merge(
                ['explicacion' => $explicacion, 'funcion' => $this->nombreCorto($clase) . '::' . $metodo . '()'],
                $this->leerMetodo($clase, $metodo)
            );
        }

        return [
            'clave' => $estado,
            'diagrama' => $datos['diagrama'],
            'titulo' => $datos['titulo'],
            'comportamiento' => $datos['comportamiento'],
            'revisar' => $datos['revisar'],
            'fragmentos' => $fragmentos,
        ];
    }

    // Código fuente de un método, incluidos los comentarios que tiene justo arriba
    private function leerMetodo(string $clase, string $metodo): array
    {
        try {
            $reflexion = new \ReflectionMethod($clase, $metodo);
        } catch (\ReflectionException $e) {
            return ['error' => 'No se encontró ' . $this->nombreCorto($clase) . '::' . $metodo . '() en el código.'];
        }

        $lineas = file($reflexion->getFileName(), FILE_IGNORE_NEW_LINES);
        $desde = $reflexion->getStartLine();
        $hasta = $reflexion->getEndLine();

        // Sube mientras haya comentarios pegados a la función
        while ($desde > 1 && preg_match('#^\s*(//|\*|/\*)#', $lineas[$desde - 2])) {
            $desde--;
        }

        $raiz = str_replace('\\', '/', dirname(__DIR__, 2)) . '/';
        $archivo = str_replace([$raiz, '\\'], ['', '/'], str_replace('\\', '/', $reflexion->getFileName()));

        return [
            'archivo' => $archivo,
            'desde' => $desde,
            'hasta' => $hasta,
            'codigo' => implode("\n", array_slice($lineas, $desde - 1, $hasta - $desde + 1)),
        ];
    }

    private function nombreCorto(string $clase): string
    {
        $partes = explode('\\', $clase);
        return end($partes);
    }
}
