const campoImagenBanner = document.querySelector('#banner_imagen');
const vistaPreviaBanner = document.querySelector('#previa-banner-imagen');
const avisoVistaPreviaBanner = document.querySelector('#previa-banner-vacia');
const selectorDestinoBanner = document.querySelector('#destino_tipo');

if (selectorDestinoBanner) {
    const camposDestinoBanner = document.querySelectorAll('[data-destino-grupo]');
    const actualizarCamposDestino = () => {
        camposDestinoBanner.forEach((campo) => {
            campo.hidden = campo.dataset.destinoGrupo !== selectorDestinoBanner.value;
        });
    };

    selectorDestinoBanner.addEventListener('change', actualizarCamposDestino);
    actualizarCamposDestino();
}

if (campoImagenBanner && vistaPreviaBanner && avisoVistaPreviaBanner) {
    let urlVistaPrevia = '';

    campoImagenBanner.addEventListener('change', () => {
        if (urlVistaPrevia !== '') {
            URL.revokeObjectURL(urlVistaPrevia);
            urlVistaPrevia = '';
        }

        const archivo = campoImagenBanner.files && campoImagenBanner.files[0];
        if (!archivo) {
            const imagenActual = vistaPreviaBanner.dataset.imagenActual;
            vistaPreviaBanner.hidden = imagenActual === '';
            avisoVistaPreviaBanner.hidden = imagenActual !== '';
            if (imagenActual !== '') {
                vistaPreviaBanner.src = imagenActual;
            } else {
                vistaPreviaBanner.removeAttribute('src');
            }
            return;
        }

        urlVistaPrevia = URL.createObjectURL(archivo);
        vistaPreviaBanner.src = urlVistaPrevia;
        vistaPreviaBanner.hidden = false;
        avisoVistaPreviaBanner.hidden = true;
    });

    window.addEventListener('pagehide', () => {
        if (urlVistaPrevia !== '') {
            URL.revokeObjectURL(urlVistaPrevia);
        }
    });
}
