/*
 * «Tu ubicación» en los mapas. Cuando el visitante llega a un mapa, el navegador le
 * pregunta si quiere compartir su ubicación (como en Descubrí Montevideo+). Si acepta, se
 * marca en el mapa; si no, el mapa queda igual. Este módulo no guarda ni envía la ubicación.
 *
 * También define window.Itinerarios.avisar(nombre, datos): un evento del documento,
 * «itinerarios:<nombre>», para que otro módulo pueda medir el uso sin tocar este código.
 * La lista de eventos está en el README.
 */
(function () {
    'use strict';

    var CLAVE = 'itinerarios_ubicacion'; // se pregunta una sola vez por sesión del navegador
    var posicion = null;

    function avisar(nombre, datos) {
        document.dispatchEvent(new CustomEvent('itinerarios:' + nombre, {detail: datos || {}}));
    }

    function marcar(mapa, texto, limites) {
        var punto = [posicion.lat, posicion.lng];
        L.marker(punto, {
            title: texto,
            alt: texto,
            zIndexOffset: 1000,
            icon: L.divIcon({className: 'itinerarios-yo', html: '<span></span>', iconSize: [22, 22]})
        }).bindPopup(texto).addTo(mapa);
        // Solo se acerca si está entre los lugares: a quien planifica desde lejos no se lo saca del mapa
        if (limites && limites.isValid() && limites.pad(0.1).contains(punto)) {
            mapa.flyTo(punto, 13, {animate: !window.matchMedia('(prefers-reduced-motion: reduce)').matches});
        }
    }

    function yaPreguntado() {
        try {
            return sessionStorage.getItem(CLAVE) === '1';
        } catch (e) {
            return false;
        }
    }

    function pedir(mapa, texto, limites) {
        if (!navigator.geolocation || !window.isSecureContext) {
            return;
        }
        if (posicion) {
            marcar(mapa, texto, limites);
            return;
        }
        var permiso = navigator.permissions && navigator.permissions.query
            ? navigator.permissions.query({name: 'geolocation'}).then(function (p) { return p.state; }, function () { return 'prompt'; })
            : Promise.resolve('prompt');
        permiso.then(function (estado) {
            if (estado === 'denied' || (estado === 'prompt' && yaPreguntado())) {
                return;
            }
            try {
                sessionStorage.setItem(CLAVE, '1');
            } catch (e) {
                // sin almacenamiento: se vuelve a preguntar en la próxima página
            }
            avisar('ubicacion-pedida', {elemento: mapa.getContainer()});
            navigator.geolocation.getCurrentPosition(function (p) {
                posicion = {lat: p.coords.latitude, lng: p.coords.longitude};
                avisar('ubicacion', {estado: 'permitida', lat: posicion.lat, lng: posicion.lng});
                if (mapa.getContainer().isConnected && mapa._loaded) {
                    marcar(mapa, texto, limites);
                }
            }, function (error) {
                // Solo cuenta como «no» la respuesta del visitante, no una falla del GPS
                if (error.code === error.PERMISSION_DENIED) {
                    avisar('ubicacion', {estado: 'denegada'});
                }
            }, {enableHighAccuracy: false, timeout: 10000, maximumAge: 60000});
        });
    }

    /** Pregunta cuando el mapa está a la vista, no apenas carga la página. */
    function alVer(mapa, texto, limites) {
        if (!window.IntersectionObserver) {
            pedir(mapa, texto, limites);
            return;
        }
        var vigia = new IntersectionObserver(function (entradas) {
            if (entradas.some(function (e) { return e.isIntersecting; })) {
                vigia.disconnect();
                pedir(mapa, texto, limites);
            }
        }, {threshold: 0.4});
        vigia.observe(mapa.getContainer());
    }

    window.Itinerarios = {avisar: avisar, ubicacionAlVer: alVer};
})();
