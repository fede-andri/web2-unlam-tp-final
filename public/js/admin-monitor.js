// Monitor en tiempo real del administrador.
// - Cada N segundos pide /admin/monitorDatos por AJAX (fetch) y redibuja la página sin recargarla.
// - Al hacer clic en un estado pide /admin/monitorCodigo (AJAX) y muestra el código que lo maneja.
(function () {
    'use strict';

    var raiz = document.getElementById('monitor');
    if (!raiz) {
        return;
    }

    var url = raiz.dataset.url;
    var urlCodigo = raiz.dataset.codigoUrl;
    var intervalo = parseInt(raiz.dataset.intervalo, 10) || 5000;

    var estado = document.getElementById('monitor-estado');
    var botonPausa = document.getElementById('monitor-pausa');

    var pausado = false;
    var temporizador = null;
    var pidiendo = false;
    var primeraCarga = true;

    var ultimosDatos = null;
    var estadoJugadores = {};      // usuario -> estado anterior (para animar cambios)
    var actividadVista = {};       // eventos ya mostrados (para animar los nuevos)
    var seleccionado = null;       // clave del estado abierto en la ventana de código
    var cacheCodigo = {};

    var TEXTO_ESTADO = { jugando: 'Jugando', lobby: 'En el lobby', staff: 'Navegando' };
    var CLAVE_ESTADO = { jugando: 'usuarios.jugando', lobby: 'usuarios.lobby' };
    var TEXTO_TIPO = { registro: 'Registro', partida_inicio: 'Partida', partida_fin: 'Fin', reporte: 'Reporte' };
    var SVG_NS = 'http://www.w3.org/2000/svg';

    // ============================================================ utilidades

    // Lee "partidas.en_curso" dentro del objeto de datos
    function valor(datos, ruta) {
        return ruta.split('.').reduce(function (obj, clave) {
            return obj == null ? undefined : obj[clave];
        }, datos);
    }

    function hace(segundos) {
        if (segundos < 60) return 'hace ' + segundos + ' s';
        if (segundos < 3600) return 'hace ' + Math.floor(segundos / 60) + ' min';
        if (segundos < 86400) return 'hace ' + Math.floor(segundos / 3600) + ' h';
        return 'hace ' + Math.floor(segundos / 86400) + ' d';
    }

    function duracion(segundos) {
        var m = Math.floor(segundos / 60);
        var s = segundos % 60;
        return m + ':' + (s < 10 ? '0' : '') + s;
    }

    // Crea un elemento con texto. Siempre textContent: nunca se interpreta HTML de los datos.
    function el(etiqueta, texto, clase) {
        var nodo = document.createElement(etiqueta);
        if (texto !== undefined && texto !== null) nodo.textContent = texto;
        if (clase) nodo.className = clase;
        return nodo;
    }

    function chip(texto, variante) {
        return el('span', texto, 'monitor-chip' + (variante ? ' monitor-chip--' + variante : ''));
    }

    function mostrarVacio(id, vacio) {
        document.getElementById(id).hidden = !vacio;
    }

    // Vuelve a disparar una animación CSS aunque la clase ya estuviera puesta
    function animar(nodo, clase) {
        nodo.classList.remove(clase);
        void (nodo.getBBox ? nodo.getBBox() : nodo.offsetWidth);
        nodo.classList.add(clase);
    }

    // ============================================================ contadores y diagramas

    function pintarDatos(datos) {
        document.querySelectorAll('[data-dato]').forEach(function (nodo) {
            var v = valor(datos, nodo.dataset.dato);
            var nuevo = v === undefined ? '–' : String(v);
            if (nodo.textContent !== nuevo) {
                var habia = nodo.textContent;
                nodo.textContent = nuevo;
                if (habia !== '–' && nodo.tagName === 'DD') animar(nodo, 'is-cambio');
            }
        });

        document.querySelectorAll('g[data-estado]').forEach(function (grupo) {
            var v = valor(datos, grupo.dataset.estado) || 0;
            var texto = grupo.querySelector('.estado-valor');
            var anterior = texto.textContent;

            texto.textContent = v;
            grupo.classList.toggle('is-activo', v > 0);

            if (anterior !== '–' && anterior !== String(v)) {
                animar(grupo, 'is-cambio');
                mostrarDelta(grupo, v - parseInt(anterior, 10));
            }
        });

        actualizarValorSeleccionado();
    }

    // "+1" / "−1" que sube desde la esquina del estado y se desvanece
    function mostrarDelta(grupo, diferencia) {
        if (!diferencia) return;

        var caja = grupo.querySelector('rect');
        var x = parseFloat(caja.getAttribute('x')) + parseFloat(caja.getAttribute('width')) - 8;
        var y = parseFloat(caja.getAttribute('y')) - 6;

        var delta = document.createElementNS(SVG_NS, 'text');
        delta.setAttribute('x', x);
        delta.setAttribute('y', y);
        delta.setAttribute('class', 'delta ' + (diferencia > 0 ? 'sube' : 'baja'));
        delta.textContent = (diferencia > 0 ? '+' : '−') + Math.abs(diferencia);
        grupo.appendChild(delta);

        delta.addEventListener('animationend', function () {
            delta.remove();
        });
    }

    // ============================================================ jugadores activos

    function pintarJugadores(conectados) {
        var lista = document.getElementById('lista-jugadores');
        var jugadores = conectados.filter(function (u) { return u.estado !== 'staff'; });
        var staff = conectados.filter(function (u) { return u.estado === 'staff'; });
        var nuevoEstado = {};

        lista.replaceChildren();

        jugadores.forEach(function (u) {
            var item = el('li', null, 'monitor-jugador');
            item.tabIndex = 0;
            item.setAttribute('role', 'button');
            item.dataset.codigo = CLAVE_ESTADO[u.estado];
            item.setAttribute('aria-label', u.usuario + ': ' + TEXTO_ESTADO[u.estado] + '. Ver código del estado');

            item.appendChild(el('span', u.usuario.charAt(0), 'monitor-avatar'));

            var nombre = el('span', u.usuario, 'monitor-jugador-nombre');
            nombre.appendChild(el('span', 'Última actividad ' + hace(u.hace_segundos), 'monitor-jugador-hace'));
            item.appendChild(nombre);

            item.appendChild(chip(TEXTO_ESTADO[u.estado] || u.estado, u.estado));

            // Animación si es nuevo o si cambió de estado desde la última consulta
            if (!primeraCarga && estadoJugadores[u.usuario] !== u.estado) {
                item.classList.add('is-cambio');
            }
            nuevoEstado[u.usuario] = u.estado;

            lista.appendChild(item);
        });

        estadoJugadores = nuevoEstado;
        mostrarVacio('vacio-jugadores', jugadores.length === 0);

        document.getElementById('lista-staff').textContent = staff.length
            ? '(' + staff.map(function (u) { return u.usuario + ' · ' + u.rol.toLowerCase(); }).join(', ') + ')'
            : '';
    }

    // ============================================================ partidas en curso

    function pintarEnCurso(partidas) {
        var cuerpo = document.getElementById('tabla-en-curso');
        cuerpo.replaceChildren();

        partidas.forEach(function (p) {
            var fila = document.createElement('tr');
            fila.appendChild(el('td', p.id, 'monitor-num'));
            fila.appendChild(el('td', p.usuario, 'player-name'));

            var celdaCategoria = el('td');
            var punto = el('span', null, 'monitor-punto');
            punto.style.backgroundColor = p.color;
            celdaCategoria.appendChild(punto);
            celdaCategoria.appendChild(document.createTextNode(p.categoria));
            fila.appendChild(celdaCategoria);

            fila.appendChild(el('td', p.puntaje, 'text-end monitor-num'));
            fila.appendChild(el('td', duracion(p.duracion_segundos), 'text-end monitor-num'));

            var celdaTiempo = el('td', null, 'text-end');
            if (p.restantes === null) {
                celdaTiempo.appendChild(chip('Sin iniciar'));
            } else if (p.restantes > 0) {
                celdaTiempo.appendChild(chip(p.restantes + ' s', 'jugando'));
            } else {
                celdaTiempo.appendChild(chip('Vencido', 'vencida'));
            }
            fila.appendChild(celdaTiempo);

            cuerpo.appendChild(fila);
        });

        mostrarVacio('vacio-en-curso', partidas.length === 0);
    }

    // ============================================================ actividad reciente

    function textoEvento(e) {
        switch (e.tipo) {
            case 'registro': return e.usuario + ' se registró como ' + String(e.detalle).toLowerCase();
            case 'partida_inicio': return e.usuario + ' empezó una partida' + (e.detalle ? ' de ' + e.detalle : '');
            case 'partida_fin': return e.usuario + ' terminó una partida con ' + e.detalle;
            case 'reporte': return e.usuario + ' reportó una pregunta: «' + e.detalle + '»';
            default: return e.usuario;
        }
    }

    function pintarActividad(actividad) {
        var lista = document.getElementById('lista-actividad');
        var vistos = {};
        lista.replaceChildren();

        actividad.forEach(function (e) {
            var clave = [e.tipo, e.usuario, e.detalle, e.hora].join('|');
            vistos[clave] = true;

            var item = document.createElement('li');
            if (!primeraCarga && !actividadVista[clave]) {
                item.className = 'is-nuevo';
            }
            item.appendChild(el('span', TEXTO_TIPO[e.tipo] || e.tipo, 'tipo tipo--' + e.tipo));
            item.appendChild(el('span', textoEvento(e), 'texto'));
            var hora = el('time', hace(e.hace_segundos), 'hora');
            hora.title = e.hora;
            item.appendChild(hora);
            lista.appendChild(item);
        });

        actividadVista = vistos;
        mostrarVacio('vacio-actividad', actividad.length === 0);
    }

    function mostrarEstado(texto, clase) {
        estado.textContent = texto;
        estado.className = 'monitor-estado' + (clase ? ' ' + clase : '');
    }

    // ============================================================ ventana de código

    var PALABRAS_CLAVE = 'public|private|protected|function|return|if|else|elseif|foreach|as|new|try|catch|throw|' +
        'null|true|false|const|static|self|array|int|string|bool|void|isset|empty|exit|while|for|switch|case|' +
        'break|default|use|class|and|or|not';

    var TOKENS = new RegExp(
        '(\\/\\/[^\\n]*|\\/\\*[\\s\\S]*?\\*\\/)' +                    // 1 comentario
        '|("(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\')' +         // 2 cadena
        '|(\\$[A-Za-z_]\\w*)' +                                       // 3 variable
        '|\\b(' + PALABRAS_CLAVE + ')\\b' +                           // 4 palabra clave
        '|\\b(\\d+)\\b' +                                             // 5 número
        '|([A-Za-z_]\\w*)(?=\\s*\\()',                               // 6 llamada a función
        'g'
    );
    var CLASES_TOKEN = [null, 'tk-comentario', 'tk-cadena', 'tk-variable', 'tk-clave', 'tk-numero', 'tk-funcion'];

    // Resaltado de sintaxis armando nodos (sin innerHTML, el código se muestra tal cual)
    function resaltar(codigo, destino) {
        var ultimo = 0;
        var m;
        TOKENS.lastIndex = 0;

        while ((m = TOKENS.exec(codigo)) !== null) {
            if (m.index > ultimo) {
                destino.appendChild(document.createTextNode(codigo.slice(ultimo, m.index)));
            }
            for (var i = 1; i < CLASES_TOKEN.length; i++) {
                if (m[i] !== undefined) {
                    destino.appendChild(el('span', m[0], CLASES_TOKEN[i]));
                    break;
                }
            }
            ultimo = TOKENS.lastIndex;
        }
        if (ultimo < codigo.length) {
            destino.appendChild(document.createTextNode(codigo.slice(ultimo)));
        }
    }

    function bloqueCodigo(fragmento) {
        var bloque = el('div', null, 'codigo-bloque');

        var numeros = [];
        var total = fragmento.codigo.split('\n').length;
        for (var n = 0; n < total; n++) numeros.push(fragmento.desde + n);

        bloque.appendChild(el('pre', numeros.join('\n'), 'codigo-lineas'));

        var pre = el('pre', null, 'codigo-fuente');
        var code = document.createElement('code');
        resaltar(fragmento.codigo, code);
        pre.appendChild(code);
        bloque.appendChild(pre);

        return bloque;
    }

    function pintarCodigo(info) {
        var contenido = document.getElementById('codigo-contenido');
        contenido.replaceChildren();

        contenido.appendChild(el('p', 'Diagrama de estados · ' + info.diagrama, 'codigo-diagrama'));
        contenido.appendChild(el('h3', info.titulo, 'codigo-titulo'));
        contenido.appendChild(el('p', info.comportamiento, 'codigo-comportamiento'));

        var revisar = el('div', null, 'codigo-revisar');
        revisar.appendChild(el('h4', 'Si algo falla en este estado, revisá'));
        var ul = document.createElement('ul');
        info.revisar.forEach(function (texto) { ul.appendChild(el('li', texto)); });
        revisar.appendChild(ul);
        contenido.appendChild(revisar);

        contenido.appendChild(el('h4', 'Código que maneja este estado (' + info.fragmentos.length + ')', 'monitor-subtitulo'));

        info.fragmentos.forEach(function (f, i) {
            var detalle = el('details', null, 'codigo-fragmento');
            detalle.open = i === 0;

            var resumen = document.createElement('summary');
            resumen.appendChild(el('span', f.funcion, 'codigo-funcion'));
            if (f.archivo) {
                resumen.appendChild(el('span', f.archivo + ' · líneas ' + f.desde + '–' + f.hasta, 'codigo-archivo'));
            }
            resumen.appendChild(el('span', f.explicacion, 'codigo-explicacion'));
            detalle.appendChild(resumen);

            detalle.appendChild(f.error ? el('p', f.error, 'codigo-error') : bloqueCodigo(f));
            contenido.appendChild(detalle);
        });

        contenido.scrollTop = 0;
    }

    function marcarSeleccion(clave) {
        document.querySelectorAll('g[data-estado]').forEach(function (g) {
            g.classList.toggle('is-seleccionado', g.dataset.estado === clave);
        });
        document.querySelectorAll('.monitor-indice-btn').forEach(function (b) {
            var activo = b.dataset.codigo === clave;
            b.classList.toggle('is-activo', activo);
            b.setAttribute('aria-pressed', String(activo));
        });
    }

    // Cantidad actual del estado elegido, en la cabecera de la ventana (se actualiza en vivo)
    function actualizarValorSeleccionado() {
        var nodo = document.getElementById('codigo-valor');
        if (!seleccionado || !ultimosDatos) {
            nodo.hidden = true;
            return;
        }
        var v = valor(ultimosDatos, seleccionado);
        nodo.hidden = v === undefined;
        nodo.textContent = 'Ahora: ' + v;
    }

    function abrirCodigo(clave) {
        if (!clave) return;

        seleccionado = clave;
        history.replaceState(null, '', '#estado=' + clave); // link directo a este estado
        marcarSeleccion(clave);
        actualizarValorSeleccionado();

        // En pantallas angostas la ventana queda abajo: se la trae a la vista
        if (window.matchMedia('(max-width: 1100px)').matches) {
            document.querySelector('.monitor-col-codigo').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        if (cacheCodigo[clave]) {
            pintarCodigo(cacheCodigo[clave]);
            return;
        }

        var contenido = document.getElementById('codigo-contenido');
        contenido.replaceChildren(el('p', 'Cargando código…', 'monitor-vacio'));

        fetch(urlCodigo + '?estado=' + encodeURIComponent(clave), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
            .then(function (r) {
                if (!r.ok) throw new Error('http');
                return r.json();
            })
            .then(function (datos) {
                cacheCodigo[clave] = datos.estado;
                if (seleccionado === clave) pintarCodigo(datos.estado);
            })
            .catch(function () {
                contenido.replaceChildren(el('p', 'No se pudo cargar el código de este estado.', 'codigo-error'));
            });
    }

    // Clic o teclado (Enter / Espacio) sobre un estado del diagrama, un jugador o un botón del índice
    function elementoConCodigo(objetivo) {
        var nodo = objetivo.closest('[data-estado], [data-codigo]');
        if (!nodo) return null;
        return nodo.dataset.codigo || nodo.dataset.estado;
    }

    raiz.addEventListener('click', function (e) {
        var clave = elementoConCodigo(e.target);
        if (clave) abrirCodigo(clave);
    });

    raiz.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        if (e.target.tagName === 'BUTTON') return; // el botón ya dispara click
        var clave = elementoConCodigo(e.target);
        if (clave) {
            e.preventDefault();
            abrirCodigo(clave);
        }
    });

    // ============================================================ AJAX periódico

    function actualizar() {
        if (pidiendo) return;
        pidiendo = true;

        fetch(url, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            cache: 'no-store'
        })
            .then(function (respuesta) {
                if (respuesta.status === 401) throw new Error('sesion');
                if (!respuesta.ok) throw new Error('http');
                return respuesta.json();
            })
            .then(function (datos) {
                datos.total_conectados = datos.conectados.length;
                datos.total_en_curso = datos.en_curso.length;
                ultimosDatos = datos;

                pintarDatos(datos);
                pintarJugadores(datos.conectados);
                pintarEnCurso(datos.en_curso);
                pintarActividad(datos.actividad);
                primeraCarga = false;

                mostrarEstado('Actualizado ' + datos.generado + ' · cada ' + (intervalo / 1000) + ' s');
            })
            .catch(function (error) {
                if (error.message === 'sesion') {
                    mostrarEstado('Tu sesión venció. Volvé a iniciar sesión.', 'is-error');
                    detener();
                    return;
                }
                mostrarEstado('Sin conexión con el servidor. Reintentando…', 'is-error');
            })
            .finally(function () {
                pidiendo = false;
                programar();
            });
    }

    function programar() {
        clearTimeout(temporizador);
        if (!pausado && !document.hidden) {
            temporizador = setTimeout(actualizar, intervalo);
        }
    }

    function detener() {
        pausado = true;
        clearTimeout(temporizador);
        botonPausa.disabled = true;
    }

    botonPausa.addEventListener('click', function () {
        pausado = !pausado;
        botonPausa.textContent = pausado ? 'Reanudar' : 'Pausar';
        botonPausa.setAttribute('aria-pressed', String(pausado));

        if (pausado) {
            clearTimeout(temporizador);
            mostrarEstado('En pausa', 'is-pausado');
        } else {
            actualizar();
        }
    });

    // Con la pestaña oculta no se consulta al servidor; al volver se actualiza en el acto
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden && !pausado) {
            actualizar();
        } else {
            clearTimeout(temporizador);
        }
    });

    actualizar();

    // /admin/monitor#estado=partidas.tiempo abre directamente el código de ese estado
    var enlace = /^#estado=([\w.]+)$/.exec(location.hash);
    if (enlace && document.querySelector('[data-codigo="' + enlace[1] + '"]')) {
        abrirCodigo(enlace[1]);
    }
})();
