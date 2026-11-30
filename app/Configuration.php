<?php

namespace app;

use app\controller\AdminController;
use app\controller\EventoController;
use app\controller\HomeController;
use app\controller\LobbyController;
use app\controller\LoginController;
use app\controller\LugaresController;
use app\controller\PartidaController;
use app\controller\PerfilController;
use app\controller\PreguntaController;
use app\controller\RankingController;
use app\controller\RegistroController;
use app\controller\ReservaController;
use app\model\AdminModel;
use app\model\EquipoModel;
use app\model\EventoModel;
use app\model\LobbyModel;
use app\model\LoginModel;
use app\model\LugaresModel;
use app\model\MonitorModel;
use app\model\PartidaModel;
use app\model\PreguntaModel;
use app\model\RankingModel;
use app\model\ReservaModel;
use app\model\UsuarioModel;
use app\service\MailService;
use app\service\MonitorCodigoService;
use app\controller\EditorController;
use app\model\EditorModel;
use MustacheRender;
use MyDatabase;
use Redirect;
use Router;

require_once("helper/Autoloader.php");



class Configuration
{
    private $config;

    public function __construct()
    {
        $this->config = parse_ini_file("config/config.ini", true);
    }

    public function getLoginController()
    {
        return new LoginController(
          $this->getLoginModel(),
          $this->getRender(),
          $this->getAppConfig(),
          $this->getMailService(),
          $this->getUsuarioModel(),
      );
    }
    public function getRegistroController(){
        return new RegistroController(
            $this->getRender(),
            $this->getUsuarioModel(),
            $this->getMapConfig(),
            $this->getAppConfig(),
            $this->getMailService()
      );
    }

    public function getRankingController(){
        return new RankingController(
            $this->getRender(),
            $this->getRankingModel(),
            $this->getAppConfig()
        );
    }
    public function getLobbyController(){
        return new LobbyController(
            $this->getRender(),
            $this->getLobbyModel(),
            $this->getAppConfig(),
            $this->getRankingModel()
        );
    }

        public function getPartidaController(){
        return new PartidaController(
            $this->getRender(),
            $this->getPartidaModel(),
            $this->getAppConfig()
        );
    }

    public function getPerfilController(){
        return new PerfilController(
            $this->getRender(),        // para renderizar perfilView.mustache
            $this->getUsuarioModel(),  // para leer los datos del usuario (buscarPorId)
            $this->getAppConfig(),      // URLs (login, lobby, base_path_url)
            $this->getMapConfig()
        );
    }

    public function getPreguntaController()
    {
        return new PreguntaController(
            $this->getRender(),
            $this->getPreguntaModel(),
            $this->getAppConfig()
        );
    }

    public function getAdminController()
    {
        return new AdminController(
            $this->getRender(),
            $this->getUsuarioModel(),
            $this->getAppConfig(),
            $this->getAdminModel(),
            $this->getMonitorModel(),
            new MonitorCodigoService()
        );
    }

    private function getMonitorModel()
    {
        return new MonitorModel($this->getDatabase());
    }

    // Los privados
    private function getLoginModel()
    {
        return new LoginModel(
            $this->getDatabase()
        );
    }

    public function getUsuarioModel()
    {
        return new UsuarioModel(
            $this->getDatabase()
        );
    }

    private function getEquipoModel(){
        return new EquipoModel();
    }

    private function getLobbyModel(){
        return new LobbyModel( $this->getDatabase());
    }

    public function getMailService()
    {
        return new MailService(
            $this->getMailConfig()
        );
    }

    public function getAppConfig()
    {
        return [
            "base_url" => $this->config["app"]["base_url"],
            "base_path_url" => $this->config["app"]["base_path_url"],
            "login_show_url" => $this->config["app"]["login_show_url"],
            "login_url" => $this->config["app"]["login_url"],
            "logout_url" => $this->config["app"]["logout_url"],
            "registro_url" => $this->config["app"]["registro_url"],
            "registrar_url" => $this->config["app"]["registrar_url"],
            "validacion_url" => $this->config["app"]["validacion_url"],
            "home_url" => $this->config["app"]["home_url"],
            "ranking_show_url"=>$this->config["app"]["ranking_show_url"],
            "lobby_url" => $this->config["app"]["lobby_url"],
            "perfil_url" => $this->config["app"]["perfil_url"] ?? "/perfil/show",
            "sugerir_pregunta_url" => $this->config["app"]["sugerir_pregunta_url"] ?? "/pregunta/show",
            "guardar_pregunta_url" => $this->config["app"]["guardar_pregunta_url"] ?? "/pregunta/guardar",
            "olvide_password_url" => $this->config["app"]["olvide_password_url"],
            "enviar_recuperacion_url" => $this->config["app"]["enviar_recuperacion_url"],
            "restablecer_password_url" => $this->config["app"]["restablecer_password_url"],
            "guardar_password_url" => $this->config["app"]["guardar_password_url"],
            "admin_show_url" => $this->config["app"]["admin_show_url"],
            "metricas_url" => $this->config["app"]["metricas_url"],
            "estadisticas_url" => $this->config["app"]["estadisticas_url"],
            "gestion_url" => $this->config["app"]["gestion_url"],
            "actualizar_rol_usuario_url" => $this->config["app"]["actualizar_rol_usuario_url"],
        ];
    }

    private function getPreguntaModel()
    {
        return new PreguntaModel($this->getDatabase());
    }

    private function getRankingModel(){
        return new RankingModel(
            $this->getDatabase()
        );
    }

    private function getPartidaModel(){
        return new PartidaModel($this->getDatabase());
    }

    private function getAdminModel(){
        return new AdminModel($this->getDatabase());
    }

    private function getDatabase()
    {
        return new MyDatabase(
            $this->config["BD"]["db_host"],
            $this->config["BD"]["db_user"],
            $this->config["BD"]["db_pass"],
            $this->config["BD"]["db_name"]
        );
    }

    public function getMapConfig()
    {
        return [
            "tile_layer" => $this->config["map"]["tile_layer"],
            "reverse_geocode" => $this->config["map"]["reverse_geocode"],
            "default_lat" => $this->config["map"]["default_lat"],
            "default_lng" => $this->config["map"]["default_lng"],
            "default_zoom" => $this->config["map"]["default_zoom"]
        ];
    }

    public function getMailConfig()
    {
        return [
            "host" => $this->config["mail"]["host"],
            "port" => $this->config["mail"]["port"],
            "username" => $this->config["mail"]["username"],
            "password" => $this->config["mail"]["password"],
            "from_email" => $this->config["mail"]["from_email"],
            "from_name" => $this->config["mail"]["from_name"]
        ];
    }


    private function getRender()
    {
        $appConfig = $this->getAppConfig();

        return new MustacheRender([
            'base_url'      => $appConfig['base_path_url'],
            'base_path_url' => $appConfig['base_path_url'],
        ]);
    }

    // Marca la última actividad del usuario logueado (la usa el monitor del admin).
    // Se escribe como mucho cada 15 segundos por sesión para no cargar la base.
    public function registrarActividad()
    {
        if (!isset($_SESSION['usuario_id'])) {
            return;
        }

        $ahora = time();
        if (($ahora - ($_SESSION['actividad_registrada'] ?? 0)) < 15) {
            return;
        }

        try {
            $this->getUsuarioModel()->registrarActividad((int) $_SESSION['usuario_id']);
            $_SESSION['actividad_registrada'] = $ahora;
        } catch (\PDOException $e) {
            // Si falta correr migracion-monitor.sql, la app sigue funcionando igual
        }
    }

    public function getRouter()
    {
        return new Router($this, "lobby", "show", $this->getAppConfig());
    }

    public function getEditorController(){
        return new EditorController(
            $this->getRender(),
            $this->getEditorModel(),
            $this->getUsuarioModel(),
            $this->getAppConfig()
        );
    }

    private function getEditorModel(){
        return new EditorModel($this->getDatabase());
    }
}
