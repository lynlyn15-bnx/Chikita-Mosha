document.addEventListener('DOMContentLoaded', function () {
    var asistente = document.querySelector('[data-asistente-moshi]');
    if (!asistente) {
        return;
    }

    var botonAbrir = asistente.querySelector('[data-moshi-abrir]');
    var panel = asistente.querySelector('[data-moshi-panel]');
    var botonCerrar = asistente.querySelector('[data-moshi-cerrar]');
    var formulario = asistente.querySelector('[data-moshi-formulario]');
    var campoMensaje = asistente.querySelector('[data-moshi-mensaje]');
    var conversacion = asistente.querySelector('[data-moshi-conversacion]');
    var enviando = false;

    function agregarTexto(clase, texto) {
        var elemento = document.createElement('p');
        elemento.className = clase;
        elemento.textContent = texto;
        conversacion.appendChild(elemento);
        conversacion.scrollTop = conversacion.scrollHeight;
        return elemento;
    }

    function agregarRespuesta(respuesta) {
        agregarTexto('moshi-mensaje moshi-mensaje-asistente', respuesta.message);

        if (Array.isArray(respuesta.products)) {
            respuesta.products.forEach(function (producto) {
                if (!producto || typeof producto.nombre !== 'string') {
                    return;
                }

                var ficha = document.createElement('article');
                ficha.className = 'moshi-producto';
                var nombre = document.createElement('strong');
                nombre.textContent = producto.nombre;
                var detalle = document.createElement('p');
                var precio = Number(producto.precio);
                var existencia = Number(producto.existencia);
                detalle.textContent = 'Precio: ' + (Number.isFinite(precio) ? '$' + precio.toFixed(2) : 'no disponible')
                    + ' · ' + (Number.isFinite(existencia)
                        ? 'Existencias: ' + Math.max(0, existencia)
                            + (existencia > 0 ? ' (Disponible)' : ' (Agotado)')
                        : 'Existencias no disponibles');
                var descripcion = typeof producto.descripcion === 'string'
                    ? producto.descripcion.trim()
                    : '';
                var enlace = document.createElement('a');
                enlace.href = 'catalogo.php?buscar=' + encodeURIComponent(producto.nombre);
                enlace.textContent = 'Ver en el catálogo';
                ficha.appendChild(nombre);
                if (descripcion !== '') {
                    var textoDescripcion = document.createElement('p');
                    textoDescripcion.textContent = descripcion;
                    ficha.appendChild(textoDescripcion);
                }
                ficha.appendChild(detalle);
                ficha.appendChild(enlace);
                conversacion.appendChild(ficha);
            });
        }

        if (Array.isArray(respuesta.links)) {
            respuesta.links.forEach(function (enlace) {
                if (!enlace || typeof enlace.label !== 'string' || typeof enlace.url !== 'string') {
                    return;
                }
                var destino;
                try {
                    destino = new URL(enlace.url, window.location.href);
                } catch (error) {
                    return;
                }
                var esMismoOrigen = destino.origin === window.location.origin;
                if (!esMismoOrigen && destino.protocol !== 'https:') {
                    return;
                }
                var ancla = document.createElement('a');
                ancla.className = 'moshi-enlace-respuesta';
                ancla.href = destino.href;
                if (!esMismoOrigen) {
                    ancla.target = '_blank';
                    ancla.rel = 'noopener noreferrer';
                }
                ancla.textContent = enlace.label;
                conversacion.appendChild(ancla);
            });
        }
        conversacion.scrollTop = conversacion.scrollHeight;
    }

    function cerrarPanel() {
        panel.hidden = true;
        botonAbrir.setAttribute('aria-expanded', 'false');
    }

    botonAbrir.addEventListener('click', function () {
        panel.hidden = !panel.hidden;
        botonAbrir.setAttribute('aria-expanded', panel.hidden ? 'false' : 'true');
        if (!panel.hidden) {
            campoMensaje.focus();
        }
    });

    botonCerrar.addEventListener('click', cerrarPanel);
    document.addEventListener('keydown', function (evento) {
        if (evento.key === 'Escape' && !panel.hidden) {
            cerrarPanel();
            botonAbrir.focus();
        }
    });

    formulario.addEventListener('submit', function (evento) {
        evento.preventDefault();
        if (enviando) {
            return;
        }

        var mensaje = campoMensaje.value.trim();
        if (!mensaje || mensaje.length > 500) {
            campoMensaje.focus();
            return;
        }

        agregarTexto('moshi-mensaje moshi-mensaje-cliente', mensaje);
        campoMensaje.value = '';
        enviando = true;
        var indicador = agregarTexto('moshi-mensaje moshi-mensaje-asistente', 'Estoy consultando la información...');

        var datos = new URLSearchParams();
        datos.set('message', mensaje);
        datos.set('csrf_token', asistente.dataset.csrf);

        fetch(asistente.dataset.endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
            },
            body: datos.toString()
        }).then(function (respuesta) {
            return respuesta.json().then(function (contenido) {
                if (!respuesta.ok) {
                    throw new Error(contenido && typeof contenido.message === 'string'
                        ? contenido.message
                        : 'No pude responder ahora. Inténtalo nuevamente.');
                }
                return contenido;
            });
        }).then(function (respuesta) {
            indicador.remove();
            agregarRespuesta(respuesta);
        }).catch(function (error) {
            indicador.textContent = error.message || 'No pude responder ahora. Inténtalo nuevamente.';
        }).finally(function () {
            enviando = false;
            campoMensaje.focus();
        });
    });
});
