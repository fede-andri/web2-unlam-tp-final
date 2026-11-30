<?php

class Router
{
    private $config;
    private $defaultController;
    private $defaultMethod;

    private $appConfig;

    public function __construct($config, $defaultController, $defaultMethod, $appConfig)
    {
        $this->config            = $config;
        $this->defaultController = $defaultController;
        $this->defaultMethod     = $defaultMethod;
        $this->appConfig         = $appConfig;
    }

    public function dispatch($controllerName, $method)
    {
        $this->autorizar(
            $controllerName,
            $method
        );

        $controller = $this->getController($controllerName);

        $method = $this->getMethod(
            $controller,
            $method
        );

        $controller->{$method}();
    }

    private function getController($controllerName)
    {
        $factoryMethod = $this->getFactoryMethodName($controllerName);

        if (!method_exists($this->config, $factoryMethod)) {
            $factoryMethod = $this->getFactoryMethodName($this->defaultController);
        }

        return $this->config->{$factoryMethod}();
    }

    private function getFactoryMethodName($controllerName)
    {
        return "get" . ucfirst($controllerName) . "Controller";
    }

    private function getMethod($controller, $method)
    {
        return method_exists($controller, $method) ? $method : $this->defaultMethod;
    }

    private function autorizar($controller, $method){
        $controllersPublicos = [
            'home',
            'login',
            'registro'
        ];

        if (in_array($controller, $controllersPublicos)) {
            return;
        }

        $metodosPublicos = [
            'perfil' => [
                'ver'
            ]
        ];

        $roles = [
            'admin' => ['ADMIN'],
            'editor' => ['EDITOR'],
            'lobby' => ['JUGADOR'],
            'partida' => ['JUGADOR']
        ];

        if (isset($metodosPublicos[$controller]) && in_array($method, $metodosPublicos[$controller])) {
            return;
        }
        if (!isset($_SESSION['usuario_id'])) {
            header('Location: ' . $this->appConfig['base_path_url'] . $this->appConfig["login_show_url"]);
            exit();
        }

        if (isset($roles[$controller])) {
            $rolUsuario = $_SESSION['rol'] ?? '';
            if (!in_array($rolUsuario, $roles[$controller])) {
                header('Location: ' . $this->appConfig['base_path_url'] . $this->paginaDeInicio($rolUsuario));
                exit();
            }
        }
    }

    private function paginaDeInicio($rol)
    {
        switch ($rol) {
            case 'ADMIN':
                return $this->appConfig['admin_show_url'];
            case 'EDITOR':
                return '/editor/show';
            case 'JUGADOR':
                return $this->appConfig['lobby_url'];
            default:
                return $this->appConfig['logout_url'];
        }
    }

}
