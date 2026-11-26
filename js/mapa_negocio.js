document.addEventListener('DOMContentLoaded', function () {
    var contenedorMapa = document.querySelector('[data-mapa-negocio]');
    if (!contenedorMapa || typeof window.L === 'undefined') {
        return;
    }

    var latitud = Number(contenedorMapa.dataset.latitud);
    var longitud = Number(contenedorMapa.dataset.longitud);
    if (!Number.isFinite(latitud) || !Number.isFinite(longitud)
        || latitud < -90 || latitud > 90 || longitud < -180 || longitud > 180
    ) {
        contenedorMapa.textContent = 'La ubicación del mapa no está configurada correctamente.';
        return;
    }

    var mapa = window.L.map(contenedorMapa, {
        scrollWheelZoom: false
    }).setView([latitud, longitud], 16);

    window.L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
    }).addTo(mapa);

    window.L.marker([latitud, longitud])
        .addTo(mapa)
        .bindPopup('Chikita Mosha');
});
