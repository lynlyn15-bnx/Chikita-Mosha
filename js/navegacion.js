const botonMenu = document.querySelector('.menu-boton');
const navegacion = document.querySelector('#navegacion');

if (botonMenu && navegacion) {
    function cerrarMenu() {
        navegacion.classList.remove('abierta');
        botonMenu.setAttribute('aria-expanded', 'false');
        botonMenu.querySelector('.solo-lectores').textContent = 'Abrir menú';
        navegacion.querySelectorAll('.nav-desplegable[open]').forEach((desplegable) => {
            desplegable.removeAttribute('open');
        });
    }

    botonMenu.addEventListener('click', () => {
        const menuAbierto = navegacion.classList.toggle('abierta');
        botonMenu.setAttribute('aria-expanded', String(menuAbierto));
        botonMenu.querySelector('.solo-lectores').textContent = menuAbierto
            ? 'Cerrar menú'
            : 'Abrir menú';
    });

    navegacion.querySelectorAll('a').forEach((enlace) => {
        enlace.addEventListener('click', cerrarMenu);
    });

    document.addEventListener('click', (evento) => {
        if (!navegacion.contains(evento.target) && !botonMenu.contains(evento.target)) {
            cerrarMenu();
        }
    });
    document.addEventListener('keydown', (evento) => {
        if (evento.key === 'Escape') {
            cerrarMenu();
        }
    });
}
