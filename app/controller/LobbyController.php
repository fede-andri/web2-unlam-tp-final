<?php

namespace app\controller;

use app\model\RankingModel;
use app\model\PartidaModel;

class LobbyController
{
    private $render;
    private $model;
    private $appConfig;
    private $rankingModel;

    public function __construct($render, $model, $appConfig, $rankingModel)
    {
        $this->render = $render;
        $this->model = $model;
        $this->appConfig = $appConfig;
        $this->rankingModel = $rankingModel;
    }

    public function show()
    {
        if (!isset($_SESSION['usuario_id'])) {
            header('Location:' . $this->appConfig['base_path_url'] . $this->appConfig['login_show_url']);
            exit();
        }

        $usuario = $_SESSION['usuario'];
        $usuarioIdActual = (int) $_SESSION['usuario_id'];

        if (($_SESSION['rol'] ?? '') === 'ADMIN') {
            header('Location:' . $this->appConfig['base_path_url'] . $this->appConfig['admin_show_url']);
            exit();
        }
        // Los editores no juegan: al iniciar sesión van directo a su panel
        if ($this->rankingModel->esEditor($usuarioIdActual)) {
            header('Location:' . $this->appConfig['base_path_url'] . '/editor/show');
            exit();
        }
//        $datos = $this->model->obtenerDatosLobby($usuarioIdActual);
        $basePath = $this->appConfig['base_path_url'];

        $xp = $this->model->getDatosExperiencia($usuarioIdActual);
        $nivel = $xp['nivel'];
//        $nivelRequerido = $datos['nivel_requerido_crear_pregunta'];
        $ranking = $this->rankingModel->getRanking(5);
        $estaEnTop = false;

        foreach ($ranking as $i => &$fila) {
            $fila['posicion'] = $i + 1;
            $fila['usuario_actual'] = ((int) $fila['id'] === $usuarioIdActual);
            $fila['puntaje'] = $this->formatearNumero($fila['puntaje_total']);
            $fila['url_perfil'] = $this->urlPerfil($fila['usuario']);

            if ($fila['usuario_actual']) {
                $estaEnTop = true;
            }
        }
        unset($fila);

        $miPosicion = null;
        if (!$estaEnTop) {
            $miPosicion = $this->rankingModel->getPosicionDeUsuario($usuarioIdActual);

            if ($miPosicion !== null) {
                $miPosicion['puntaje'] = $this->formatearNumero($miPosicion['puntaje_total']);
                $miPosicion['url_perfil'] = $this->urlPerfil($miPosicion['usuario']);
            }
        }

        $ultimasPartidas = $this->model->getUltimasPartidas($usuarioIdActual, 5);

        foreach ($ultimasPartidas as &$partida) {
            $partida['aciertos'] = (int) $partida['aciertos'];
            $partida['total'] = (int) $partida['total'];
            $partida['errores'] = (int) $partida['errores'];
            $partida['fecha'] = $partida['fecha'] ?? '—';

            $partida['victoria'] = $partida['motivo_fin'] === null
                && $partida['total'] > 0
                && $partida['errores'] === 0;

            $partida['tiempo_agotado'] = $partida['motivo_fin'] === 'TIEMPO';
            $partida['sin_detalle'] = $partida['total'] === 0;

            if ($partida['tiempo_agotado']) {
                $partida['resultado'] = 'Tiempo agotado';
            } elseif ($partida['sin_detalle']) {
                $partida['resultado'] = 'Finalizada';
            } elseif ($partida['victoria']) {
                $partida['resultado'] = 'Victoria';
            } else {
                $partida['resultado'] = 'Derrota';
            }

            $partida['resultado_clase'] = $partida['victoria']
                ? 'result-win'
                : 'result-loss';

            $partida['puntaje'] = $this->formatearNumero((int) $partida['puntaje']);

            unset($partida['motivo_fin'], $partida['errores']);
        }
        unset($partida);

        $estadisticas = $this->model->getEstadisticas($usuarioIdActual);
        $estadisticas['puntaje_total'] = $this->formatearNumero($estadisticas['puntaje_total']);
        $sinPartidas = ((int) $estadisticas['partidas_jugadas'] === 0);


        $this->render->renderiza('lobby', [
            'usuario' => $usuario,
            'nivel' => $nivel,
            'rango' => $xp['rango'],
            'rango_clase' => $xp['rango_clase'],
            'xp_actual' => $this->formatearNumero($xp['xp_actual']),
            'xp_siguiente_nivel' => $this->formatearNumero($xp['xp_necesaria']),
            'xp_porcentaje' => $xp['xp_porcentaje'],
            'estadisticas' => $estadisticas,
            'sin_partidas' => $sinPartidas,
            'categorias' => $this->model->getPrecisionPorCategoria($usuarioIdActual),
            'ultimas_partidas' => $ultimasPartidas,
            'ranking_etiqueta' => RankingModel::PERIODOS[RankingModel::PERIODO_POR_DEFECTO]['etiqueta'],
            'ranking' => $ranking,
            'mi_posicion' => $miPosicion,
            'dificultad_usuario' => $this->model->getDificultadDeUsuario($usuarioIdActual),
//            'crear_pregunta_bloqueada' => $nivel < $nivelRequerido,
//            'nivel_requerido_crear_pregunta' => $nivelRequerido,
//            'niveles_faltantes' => max($nivelRequerido - $nivel, 0),
//            'progreso_desbloqueo' => (int) min(round($nivel / $nivelRequerido * 100), 100),

            // Header
            'home_url' => $basePath . $this->appConfig['lobby_url'],
            'base_url' => $basePath,
            'ranking_show_url' => $basePath . $this->appConfig['ranking_show_url'],
            'logout_url' => $basePath . $this->appConfig['logout_url'],
            'mostrar_ranking' => true,
            'mostrar_logout' => true,
            'mostrar_perfil' => true,
            'perfil_url'     => $this->appConfig['base_path_url'] . $this->appConfig['perfil_url'],
            'sugerir_pregunta_url' => $basePath . $this->appConfig['sugerir_pregunta_url'],
        ]);
    }

    private function urlPerfil($usuario)
    {
        return $this->appConfig['base_path_url'] . '/perfil/ver?usuario=' . rawurlencode($usuario);
    }
    private function formatearNumero($numero)
    {
        return number_format($numero, 0, ',', '.');
    }
}
