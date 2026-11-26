<?php
// Número temporal para pruebas escolares. NO cambiar durante las pruebas ni en la entrega escolar.
// Al entregar al negocio, sustituir SOLO el valor de esta constante por el número definitivo: 525530327808.
const WHATSAPP_NEGOCIO = '525563573149';

function enlace_whatsapp_publico($mensaje = '')
{
    if (preg_match('/^[0-9]{8,15}$/D', WHATSAPP_NEGOCIO) !== 1) {
        return '';
    }

    $enlace = 'https://wa.me/' . WHATSAPP_NEGOCIO;
    if (is_string($mensaje) && $mensaje !== '') {
        $enlace .= '?text=' . rawurlencode($mensaje);
    }

    return $enlace;
}
