const botonesFiltro = document.querySelectorAll('[data-filtro]');
const tarjetasProducto = document.querySelectorAll('.tarjeta-producto');
const formularioBusqueda = document.querySelector('#buscador');
const campoBusqueda = document.querySelector('#buscar-productos');
let categoriaSeleccionada = 'todos';

function normalizarTexto(texto) {
    return texto
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLocaleLowerCase('es');
}

function actualizarProductos() {
    const busqueda = normalizarTexto(campoBusqueda.value.trim());

    tarjetasProducto.forEach((tarjeta) => {
        const coincideCategoria = categoriaSeleccionada === 'todos'
            || tarjeta.dataset.categoria === categoriaSeleccionada;
        const coincideBusqueda = normalizarTexto(tarjeta.querySelector('h3').textContent).includes(busqueda);
        tarjeta.classList.toggle('oculto', !coincideCategoria || !coincideBusqueda);
    });

    botonesFiltro.forEach((boton) => {
        const seleccionado = boton.dataset.filtro === categoriaSeleccionada;
        boton.classList.toggle('activo', seleccionado);
        boton.setAttribute('aria-pressed', seleccionado);
    });
}

botonesFiltro.forEach((boton) => {
    boton.addEventListener('click', () => {
        categoriaSeleccionada = boton.dataset.filtro;
        if (categoriaSeleccionada === 'todos') {
            campoBusqueda.value = '';
        }
        actualizarProductos();
    });
});

campoBusqueda.addEventListener('input', actualizarProductos);
formularioBusqueda.addEventListener('submit', (evento) => {
    evento.preventDefault();
    document.querySelector('#productos').scrollIntoView({ behavior: 'smooth' });
});

const carrusel = document.querySelector('[data-carrusel]');
if (carrusel) {
    const diapositivas = Array.from(carrusel.querySelectorAll('[data-diapositiva]'));
    const indicadores = Array.from(carrusel.querySelectorAll('[data-carrusel-ir]'));
    const botonAnterior = carrusel.querySelector('[data-carrusel-anterior]');
    const botonSiguiente = carrusel.querySelector('[data-carrusel-siguiente]');
    const movimientoReducido = window.matchMedia('(prefers-reduced-motion: reduce)');
    let diapositivaActual = 0;
    let temporizador = null;
    let punteroDentro = false;
    let focoDentro = false;
    let pausaManual = false;

    function mostrarDiapositiva(indice) {
        if (diapositivas.length === 0) {
            return;
        }
        diapositivaActual = (indice + diapositivas.length) % diapositivas.length;
        diapositivas.forEach((diapositiva, posicion) => {
            const activa = posicion === diapositivaActual;
            diapositiva.hidden = false;
            diapositiva.classList.toggle('activa', activa);
            diapositiva.setAttribute('aria-hidden', activa ? 'false' : 'true');
            diapositiva.inert = !activa;
        });
        indicadores.forEach((indicador, posicion) => {
            indicador.setAttribute('aria-current', posicion === diapositivaActual ? 'true' : 'false');
        });
    }

    function detenerTemporizador() {
        if (temporizador !== null) {
            window.clearInterval(temporizador);
            temporizador = null;
        }
    }

    function iniciarTemporizador() {
        detenerTemporizador();
        if (diapositivas.length < 2 || movimientoReducido.matches || pausaManual || punteroDentro || focoDentro) {
            return;
        }
        temporizador = window.setInterval(() => {
            mostrarDiapositiva(diapositivaActual + 1);
        }, 6000);
    }

    function pausarPorInteraccion() {
        pausaManual = true;
        detenerTemporizador();
    }

    if (botonAnterior) {
        botonAnterior.addEventListener('click', () => {
            pausarPorInteraccion();
            mostrarDiapositiva(diapositivaActual - 1);
        });
    }
    if (botonSiguiente) {
        botonSiguiente.addEventListener('click', () => {
            pausarPorInteraccion();
            mostrarDiapositiva(diapositivaActual + 1);
        });
    }
    indicadores.forEach((indicador) => {
        indicador.addEventListener('click', () => {
            pausarPorInteraccion();
            mostrarDiapositiva(Number(indicador.dataset.carruselIr));
        });
    });
    carrusel.addEventListener('mouseenter', () => {
        punteroDentro = true;
        detenerTemporizador();
    });
    carrusel.addEventListener('mouseleave', () => {
        punteroDentro = false;
        iniciarTemporizador();
    });
    carrusel.addEventListener('focusin', () => {
        focoDentro = true;
        detenerTemporizador();
    });
    carrusel.addEventListener('focusout', (evento) => {
        if (!carrusel.contains(evento.relatedTarget)) {
            focoDentro = false;
            iniciarTemporizador();
        }
    });
    movimientoReducido.addEventListener('change', iniciarTemporizador);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            detenerTemporizador();
        } else {
            iniciarTemporizador();
        }
    });

    mostrarDiapositiva(0);
    iniciarTemporizador();
}
