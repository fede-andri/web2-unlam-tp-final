# Monitor en tiempo real del administrador

Página exclusiva del rol **ADMIN** (`/admin/monitor`) que muestra en vivo el estado de la aplicación mientras hay jugadores conectados: quién está conectado y qué hace, las partidas en curso, el estado de las preguntas y la actividad reciente.

La página se actualiza sola con **AJAX**: cada 5 segundos pide `/admin/monitorDatos`, que responde un JSON con la foto actual, y redibuja los contadores, los diagramas de estados y las tablas sin recargar.

**Archivos involucrados**

| Capa | Archivo |
|---|---|
| Migración | `app/sql/migracion-monitor.sql` (agrega `usuarios.ultima_actividad` y `partidas.fecha_fin`) |
| Controlador | `app/controller/AdminController.php` → `monitor()`, `monitorDatos()` |
| Modelo | `app/model/MonitorModel.php` |
| Ventana de código | `app/service/MonitorCodigoService.php` → `AdminController::monitorCodigo()` |
| Registro de actividad | `index.php` → `Configuration::registrarActividad()` → `UsuarioModel::registrarActividad()` |
| Vista | `app/view/adminMonitorView.mustache`, `estilos/monitor.css` |
| JavaScript (AJAX) | `public/js/admin-monitor.js` |

**Diseño de la página (dos columnas)**
- **Columna 1 – estados:** resumen, los tres diagramas de estados con contadores en vivo, la lista de jugadores activos con su estado, la actividad reciente y las partidas en curso. Cuando un contador cambia, el estado destella, el número salta y aparece un "+1 / −1" que sube.
- **Columna 2 – código:** al hacer clic en cualquier estado (o en un jugador, o en el índice de la ventana) se pide por AJAX `/admin/monitorCodigo?estado=…` y se muestra qué hace ese estado, qué revisar si falla y el **código real** de las funciones que lo manejan, con archivo y líneas. El código se lee del archivo en el momento con `ReflectionMethod`, así siempre coincide con el repo. Solo se puede pedir el código de los estados de una lista cerrada. El link `/admin/monitor#estado=partidas.tiempo` abre directamente un estado.

**¿Cómo se sabe quién está conectado?** En cada pedido de un usuario logueado se guarda `usuarios.ultima_actividad = NOW()` (como mucho una escritura cada 15 s por sesión). Un usuario cuenta como **conectado** si tuvo actividad en los últimos 5 minutos (`MonitorModel::MINUTOS_CONECTADO`). Al cerrar sesión se borra la marca y pasa a desconectado en el acto.

---

## 1. Diagrama de casos de uso

```mermaid
flowchart LR
    admin(("👤 Administrador"))
    jugador(("👤 Jugador"))
    editor(("👤 Editor"))

    subgraph sistema["Sistema Preguntones"]
        direction TB
        UC1(["Monitorear la aplicación en tiempo real"])
        UC2(["Ver usuarios conectados y su estado"])
        UC3(["Ver partidas en curso"])
        UC4(["Ver estado de las preguntas"])
        UC5(["Ver actividad reciente"])
        UC6(["Pausar / reanudar la actualización"])
        UC10(["Ver el código de un estado"])
        UC0(["Iniciar sesión"])

        UC7(["Jugar partida"])
        UC8(["Reportar pregunta"])
        UC9(["Revisar pregunta reportada"])
    end

    admin --- UC1
    UC1 -. "«include»" .-> UC2
    UC1 -. "«include»" .-> UC3
    UC1 -. "«include»" .-> UC4
    UC1 -. "«include»" .-> UC5
    UC6 -. "«extend»" .-> UC1
    UC10 -. "«extend»" .-> UC1
    UC1 -. "«include»" .-> UC0

    jugador --- UC0
    jugador --- UC7
    jugador --- UC8
    editor --- UC9
```

| Caso de uso | Actor | Descripción |
|---|---|---|
| Monitorear la aplicación en tiempo real | Administrador | Abre `/admin/monitor`; la página consulta el estado cada 5 s. Requiere haber iniciado sesión con rol ADMIN. |
| Ver usuarios conectados y su estado | Administrador | Lista de conectados con rol, estado (en el lobby / jugando) y última actividad. |
| Ver partidas en curso | Administrador | Jugador, categoría, puntaje, duración y segundos que le quedan a la pregunta. |
| Ver estado de las preguntas | Administrador | Cantidad de preguntas activas, pendientes, reportadas y de baja. |
| Ver actividad reciente | Administrador | Últimos registros, partidas iniciadas/terminadas y reportes. |
| Pausar / reanudar | Administrador | Detiene las consultas; también se detienen solas con la pestaña oculta. |
| Ver el código de un estado | Administrador | Clic en un estado → comportamiento, qué revisar si falla y el código de las funciones que lo manejan. |
| Jugar / Reportar / Revisar | Jugador, Editor | No son parte del monitor: son los casos que **generan** los estados que el monitor muestra. |

**Flujo principal (Monitorear):**
1. El administrador entra a *Administración → Abrir monitor*.
2. El sistema verifica que el usuario tenga rol ADMIN.
3. El sistema muestra la página y pide el estado actual por AJAX.
4. Cada 5 s el sistema vuelve a pedir el estado y actualiza la pantalla.

**Flujos alternativos:**
- 2a. El usuario no es ADMIN → se lo redirige a su página de inicio.
- 4a. La sesión venció → el endpoint responde 401, la página muestra el aviso y deja de consultar.
- 4b. El servidor no responde → se muestra "Sin conexión" y se reintenta en el siguiente ciclo.

---

## 2. Diagrama de clases

```mermaid
classDiagram
    direction LR

    class Router {
        -config
        -appConfig
        +dispatch(controller, method)
        -autorizar(controller, method)
    }

    class Configuration {
        +getAdminController() AdminController
        +registrarActividad()
        -getMonitorModel() MonitorModel
        -getDatabase() MyDatabase
    }

    class AdminController {
        -render
        -usuarioModel : UsuarioModel
        -adminModel : AdminModel
        -monitorModel : MonitorModel
        +show()
        +monitor()
        +monitorDatos()
        +monitorCodigo()
        -requiereAdmin() array
        -exigirAdminJson()
        -responderJson(status, datos)
    }

    class MonitorModel {
        +MINUTOS_CONECTADO = 5
        +MAX_ACTIVIDAD = 15
        -database : MyDatabase
        +getConectados() array
        +contarJugadores() int
        +getPartidasEnCurso() array
        +contarPartidasPorEstado() array
        +contarPreguntasPorEstado() array
        +getActividadReciente() array
        +getHoraActual() string
    }

    class MonitorCodigoService {
        -catalogo() array
        +existe(estado) bool
        +indice() array
        +getEstado(estado) array
        -leerMetodo(clase, metodo) array
    }

    class UsuarioModel {
        +buscarPorId(id) array
        +registrarActividad(usuarioId)
        +marcarDesconectado(usuarioId)
    }

    class LoginController {
        +login()
        +logout()
    }

    class MyDatabase {
        +queryOne(sql, params)
        +queryAll(sql, params)
        +execute(sql, params)
    }

    class MustacheRender {
        +renderiza(vista, datos)
    }

    class AdminMonitorJS {
        <<JavaScript>>
        -url
        -intervalo
        -pausado
        +actualizar()
        -pintarDatos(datos)
        -pintarConectados(lista)
        -pintarEnCurso(lista)
        -pintarActividad(lista)
        +abrirCodigo(estado)
        -resaltar(codigo)
    }

    Router --> Configuration : pide controladores
    Configuration ..> AdminController : crea
    Configuration ..> UsuarioModel : registra actividad
    AdminController --> MonitorModel
    AdminController --> MonitorCodigoService
    AdminController --> UsuarioModel
    AdminController --> MustacheRender
    LoginController --> UsuarioModel : logout marca desconectado
    MonitorModel --> MyDatabase
    UsuarioModel --> MyDatabase
    AdminMonitorJS ..> AdminController : fetch /admin/monitorDatos (JSON)
```

**Tablas de la base que lee el monitor:** `usuarios` (`rol`, `ultima_actividad`, `fecha_creacion`), `partidas` (`estado`, `puntaje`, `pregunta_expira_en`, `motivo_fin`, `fecha`, `fecha_fin`), `partida_pregunta` (`acerto`), `preguntas` (`estado`), `categorias`, `reportes`.

---

## 3. Diagramas de secuencia

### 3.1 Monitorear en tiempo real (AJAX)

```mermaid
sequenceDiagram
    autonumber
    actor Admin as Administrador
    participant Nav as Navegador (admin-monitor.js)
    participant R as Router
    participant AC as AdminController
    participant MM as MonitorModel
    participant BD as MySQL

    Admin->>Nav: Abre /admin/monitor
    Nav->>R: GET /admin/monitor
    R->>R: autorizar() — rol ADMIN
    R->>AC: monitor()
    AC-->>Nav: HTML (diagramas y tablas vacías)

    loop cada 5 segundos (si no está en pausa y la pestaña está visible)
        Nav->>R: fetch GET /admin/monitorDatos
        R->>AC: monitorDatos()
        AC->>AC: verifica rol ADMIN
        alt sesión vencida o sin permiso
            AC-->>Nav: 401 {ok:false}
            Nav->>Admin: "Tu sesión venció" y deja de consultar
        else autorizado
            AC->>MM: getConectados()
            MM->>BD: SELECT usuarios con actividad reciente
            BD-->>MM: filas
            AC->>MM: contarJugadores(), getPartidasEnCurso(),<br/>contarPartidasPorEstado(), contarPreguntasPorEstado(),<br/>getActividadReciente()
            MM->>BD: SELECT ...
            BD-->>MM: filas
            MM-->>AC: arrays
            AC->>AC: arma el JSON (estado de cada usuario)
            AC-->>Nav: 200 {usuarios, conectados, partidas, en_curso, preguntas, actividad}
            Nav->>Nav: pintarDatos() / pintarConectados() / pintarEnCurso() / pintarActividad()
            Nav->>Admin: Pantalla actualizada sin recargar
        end
    end
```

### 3.2 Ver el código de un estado

```mermaid
sequenceDiagram
    autonumber
    actor Admin as Administrador
    participant Nav as Navegador (admin-monitor.js)
    participant AC as AdminController
    participant MCS as MonitorCodigoService
    participant FS as Archivos .php

    Admin->>Nav: Clic en un estado del diagrama
    alt ya se pidió antes
        Nav->>Nav: lo toma de la caché
    else primera vez
        Nav->>AC: fetch GET /admin/monitorCodigo?estado=partidas.tiempo
        AC->>AC: exigirAdminJson()
        AC->>MCS: existe(estado)
        alt no está en la lista cerrada
            AC-->>Nav: 404 {ok:false}
        else estado válido
            AC->>MCS: getEstado(estado)
            loop por cada función del estado
                MCS->>FS: ReflectionMethod → archivo y líneas
                FS-->>MCS: código fuente
            end
            MCS-->>AC: comportamiento, qué revisar, fragmentos
            AC-->>Nav: 200 {estado}
        end
    end
    Nav->>Nav: resaltar() y numerar líneas
    Nav->>Admin: Ventana de código (columna derecha)
```

### 3.3 Registro de la actividad de un jugador

```mermaid
sequenceDiagram
    autonumber
    actor J as Jugador
    participant I as index.php
    participant C as Configuration
    participant UM as UsuarioModel
    participant BD as MySQL
    participant LC as LoginController

    J->>I: Cualquier pedido (lobby, jugar, responder…)
    I->>C: registrarActividad()
    alt pasaron 15 s o más desde la última marca
        C->>UM: registrarActividad(usuarioId)
        UM->>BD: UPDATE usuarios SET ultima_actividad = NOW()
    else menos de 15 s
        C->>C: no escribe (evita cargar la base)
    end
    I->>I: Router::dispatch() sigue normalmente

    J->>LC: GET /login/logout
    LC->>UM: marcarDesconectado(usuarioId)
    UM->>BD: UPDATE usuarios SET ultima_actividad = NULL
    LC-->>J: Redirige al login
```

---

## 4. Diagramas de estados

Estos tres diagramas se dibujan **en la página del monitor**, y cada estado muestra en vivo cuántos usuarios, partidas o preguntas hay en él (el estado se resalta cuando tiene al menos uno).

### 4.1 Jugador

```mermaid
stateDiagram-v2
    [*] --> Desconectado
    Desconectado --> EnElLobby : inicia sesión
    EnElLobby --> Desconectado : cierra sesión / inactividad (+5 min)
    EnElLobby --> Jugando : inicia partida
    Jugando --> EnElLobby : termina partida
    Jugando --> Desconectado : inactividad (+5 min)

    EnElLobby : En el lobby
    note right of Jugando
        Conectado y con una partida EN_CURSO
        cuya pregunta todavía no venció
    end note
```

| Estado | Condición en la base |
|---|---|
| Desconectado | `ultima_actividad` nula o de hace más de 5 min |
| En el lobby | Conectado y sin partida en curso vigente |
| Jugando | Conectado y con partida `EN_CURSO` cuya pregunta no venció |

Los editores y administradores conectados se cuentan aparte ("staff").

### 4.2 Partida

```mermaid
stateDiagram-v2
    [*] --> EnCurso : elige categoría en la ruleta
    EnCurso --> EnCurso : respuesta correcta (+1 punto)

    state Terminada {
        RespuestaIncorrecta
        TiempoAgotado
        SinPreguntas
    }

    EnCurso --> RespuestaIncorrecta : responde mal
    EnCurso --> TiempoAgotado : se acaba el tiempo
    EnCurso --> SinPreguntas : no quedan preguntas
    Terminada --> [*]

    EnCurso : En curso
    RespuestaIncorrecta : Respuesta incorrecta
    TiempoAgotado : Tiempo agotado
    SinPreguntas : Sin preguntas
```

| Estado | Condición en la base |
|---|---|
| En curso | `estado = 'EN_CURSO'` y la pregunta no venció |
| Terminada · Tiempo agotado | `estado = 'TERMINADA'` y `motivo_fin = 'TIEMPO'` |
| Terminada · Respuesta incorrecta | `TERMINADA`, sin motivo de tiempo y con alguna respuesta `acerto = 0` |
| Terminada · Sin preguntas | `TERMINADA`, sin motivo de tiempo y sin respuestas incorrectas |

El monitor también muestra las partidas `EN_CURSO` con el **tiempo vencido sin cerrar** (el jugador cerró la pestaña); se cierran como *Tiempo agotado* la próxima vez que ese jugador entra.

### 4.3 Pregunta

```mermaid
stateDiagram-v2
    [*] --> Pendiente : sugerida por un jugador
    [*] --> Activa : creada por un editor
    Pendiente --> Activa : aprobada
    Activa --> Reportada : reporte de un jugador
    Reportada --> Activa : el editor la corrige
    Reportada --> Baja : el editor la da de baja
    Activa --> Baja : dada de baja
    Baja --> Activa : reactivada

    Baja : De baja
```

| Estado | Valor de `preguntas.estado` | ¿Aparece en el juego? |
|---|---|---|
| Pendiente | `PENDIENTE` | No |
| Activa | `ACTIVA` | Sí |
| Reportada | `REPORTADA` | No, hasta que un editor la revise |
| De baja | `BAJA` | No |

---

## Puesta en marcha

1. Ejecutar `app/sql/migracion-monitor.sql` **una sola vez** en cada base (local de cada integrante y la del hosting) **antes** de subir el código: `PartidaModel::terminarPartida()` ahora escribe `fecha_fin`.
2. Entrar con un usuario ADMIN → *Administración* → **Abrir monitor**.
