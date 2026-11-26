document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.formulario-eliminar-carrito').forEach(function (formulario) {
        var iniciar = formulario.querySelector('[data-iniciar-confirmacion]');
        var confirmacion = formulario.querySelector('[data-confirmacion-eliminar]');
        var cancelar = formulario.querySelector('[data-cancelar-eliminacion]');
        var confirmar = formulario.querySelector('[data-confirmar-eliminacion]');

        if (!iniciar || !confirmacion || !cancelar || !confirmar) {
            return;
        }

        iniciar.addEventListener('click', function () {
            iniciar.hidden = true;
            confirmacion.hidden = false;
            cancelar.focus();
        });

        cancelar.addEventListener('click', function () {
            confirmacion.hidden = true;
            iniciar.hidden = false;
            iniciar.focus();
        });

        formulario.addEventListener('submit', function () {
            confirmar.disabled = true;
            cancelar.disabled = true;
        });
    });
});
