// Reporte de preguntas desde la pantalla de resultado (la partida ya terminó).
// El formulario del modal se envía por AJAX (fetch) a /partida/reportar, que responde JSON;
// la confirmación se muestra sin recargar y la pregunta queda marcada como reportada.
(function () {
    'use strict';

    var modal = document.getElementById('modalReportar');
    var form = document.getElementById('form-reportar');
    if (!modal || !form) {
        return;
    }

    var campoPregunta = document.getElementById('reporte-pregunta-id');
    var numero = document.getElementById('reporte-numero');
    var mensaje = document.getElementById('reporte-mensaje');
    var campos = document.getElementById('reporte-campos');
    var botonEnviar = document.getElementById('reporte-enviar');
    var botonCancelar = document.getElementById('reporte-cancelar');

    var modalBootstrap = new bootstrap.Modal(modal);
    var botonOrigen = null; // botón "Reportar" de la fila que abrió el modal

    function mostrarMensaje(tipo, texto) {
        mensaje.className = 'alert alert-' + tipo + ' mb-3';
        mensaje.textContent = texto;
    }

    function reiniciar() {
        mensaje.className = 'alert d-none mb-3';
        mensaje.textContent = '';
        campos.classList.remove('d-none');
        botonEnviar.classList.remove('d-none');
        botonEnviar.disabled = false;
        botonEnviar.textContent = 'Confirmar reporte';
        botonCancelar.textContent = 'Cancelar';
    }

    // La fila de la pregunta pasa a "✓ Reportada" (ya no se puede volver a reportar)
    function marcarReportada(boton) {
        var marca = document.createElement('span');
        marca.className = 'game-result-reportada';
        marca.textContent = '✓ Reportada';
        boton.replaceWith(marca);
    }

    document.querySelectorAll('.btn-reportar[data-pregunta-id]').forEach(function (boton) {
        boton.addEventListener('click', function () {
            botonOrigen = boton;
            campoPregunta.value = boton.dataset.preguntaId;
            numero.textContent = boton.dataset.numero;
            reiniciar();
            modalBootstrap.show();
        });
    });

    form.addEventListener('submit', function (evento) {
        evento.preventDefault();

        botonEnviar.disabled = true;
        botonEnviar.textContent = 'Enviando…';

        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            credentials: 'same-origin'
        })
            .then(function (respuesta) {
                return respuesta.json();
            })
            .then(function (datos) {
                campos.classList.add('d-none');
                botonEnviar.classList.add('d-none');
                botonCancelar.textContent = 'Cerrar';

                if (datos.ok) {
                    mostrarMensaje('success', datos.mensaje);
                    marcarReportada(botonOrigen);
                    return;
                }

                // Ya la había reportado: también se marca, para no ofrecer el botón de nuevo
                if (datos.duplicado) {
                    mostrarMensaje('warning', datos.mensaje);
                    marcarReportada(botonOrigen);
                    return;
                }

                mostrarMensaje('danger', datos.mensaje || 'No se pudo enviar el reporte.');
            })
            .catch(function () {
                mostrarMensaje('danger', 'No se pudo enviar el reporte. Revisá tu conexión y probá de nuevo.');
                botonEnviar.disabled = false;
                botonEnviar.textContent = 'Confirmar reporte';
            });
    });
})();
