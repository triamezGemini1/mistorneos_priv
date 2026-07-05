/**
 * Utilidades compartidas: búsqueda dinámica en inscripciones (cédula, ID, nombre, email, teléfono).
 */
(function (global) {
    'use strict';

    function consultaValida(raw) {
        raw = (raw || '').trim();
        if (raw.length < 1) {
            return false;
        }
        if (raw.indexOf('@') >= 0) {
            return raw.length >= 5;
        }
        var soloDig = raw.replace(/\D/g, '');
        var sinEsp = raw.replace(/\s/g, '');
        if (soloDig.length >= 4 && soloDig === sinEsp) {
            return true;
        }
        if (soloDig.length >= 7 && /^[0-9+\-().\s]+$/.test(raw)) {
            return true;
        }
        if (/[a-zA-Z\u00C0-\u024F]/.test(raw)) {
            return raw.length >= 3;
        }
        return raw.length >= 3;
    }

    function urlSearchPersona(base, torneoId, nacionalidad, consulta) {
        var b = (base || '').replace(/\/?$/, '/');
        var qs = 'torneo_id=' + encodeURIComponent(torneoId || 0)
            + '&nacionalidad=' + encodeURIComponent(nacionalidad || 'V')
            + '&busqueda=' + encodeURIComponent(consulta || '');
        if (/^[0-9]{1,6}$/.test((consulta || '').trim())) {
            qs += '&user_id=' + encodeURIComponent(consulta.trim());
        }
        return b + 'search_persona.php?' + qs;
    }

    function urlBuscarJugadorEquipo(base, torneoId, nacionalidad, consulta) {
        var b = (base || '').replace(/\/?$/, '/');
        return b + 'buscar_jugador_inscripcion.php?busqueda='
            + encodeURIComponent(consulta || '')
            + '&torneo_id=' + encodeURIComponent(torneoId || 0)
            + '&nacionalidad=' + encodeURIComponent(nacionalidad || 'V');
    }

    function urlSearchUsuarioSitio(base, consulta) {
        var b = (base || '').replace(/\/?$/, '/');
        var raw = (consulta || '').trim();
        if (/^[0-9]{1,8}$/.test(raw) && raw.length <= 6) {
            return b + 'search_usuario_inscripcion_sitio.php?user_id=' + encodeURIComponent(raw);
        }
        return b + 'search_usuario_inscripcion_sitio.php?busqueda=' + encodeURIComponent(raw);
    }

    global.BusquedaInscripcion = {
        consultaValida: consultaValida,
        urlSearchPersona: urlSearchPersona,
        urlBuscarJugadorEquipo: urlBuscarJugadorEquipo,
        urlSearchUsuarioSitio: urlSearchUsuarioSitio
    };
})(typeof window !== 'undefined' ? window : this);
