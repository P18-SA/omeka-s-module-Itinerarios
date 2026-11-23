/*
 * Mapa de un itinerario con Leaflet (el que trae el módulo Mapping) y teselas de
 * OpenStreetMap, que no piden clave de API. Lo usan el bloque de página y la vista
 * previa del panel.
 *
 * ItinerarioMapa.dibujar(elemento, recorrido) dibuja o redibuja; recorrido es el JSON
 * de Itinerarios\Route (stops[].latitude, .longitude, .order, .o:title, .url).
 */
(function () {
    'use strict';

    function popup(stop) {
        var div = document.createElement('div');
        var titulo = document.createElement(stop.url ? 'a' : 'strong');
        titulo.textContent = stop.order + '. ' + stop['o:title'];
        if (stop.url) {
            titulo.href = stop.url;
        }
        div.appendChild(titulo);
        if (stop.note) {
            var nota = document.createElement('p');
            nota.textContent = stop.note;
            div.appendChild(nota);
        }
        return div;
    }

    function dibujar(elemento, recorrido) {
        if (elemento._itinerarioMapa) {
            elemento._itinerarioMapa.remove();
        }
        var mapa = L.map(elemento, {scrollWheelZoom: false});
        elemento._itinerarioMapa = mapa;
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
        }).addTo(mapa);

        var puntos = [];
        (recorrido.stops || []).forEach(function (stop) {
            if (stop.latitude === null || stop.longitude === null) {
                return;
            }
            var punto = [stop.latitude, stop.longitude];
            puntos.push(punto);
            L.marker(punto, {
                title: stop.order + '. ' + stop['o:title'],
                alt: stop.order + '. ' + stop['o:title'],
                icon: L.divIcon({
                    className: 'itinerario-marcador',
                    html: '<span>' + stop.order + '</span>',
                    iconSize: [30, 30],
                    iconAnchor: [15, 15],
                    popupAnchor: [0, -14]
                })
            }).bindPopup(popup(stop)).addTo(mapa);
        });

        if (puntos.length > 1) {
            var color = getComputedStyle(elemento).getPropertyValue('--itinerario-color').trim() || '#c4141a';
            L.polyline(puntos, {color: color, weight: 4, opacity: 0.85}).addTo(mapa);
        }
        if (puntos.length) {
            mapa.fitBounds(puntos, {padding: [30, 30], maxZoom: 17});
        } else {
            mapa.setView([0, 0], 2);
        }
        // Un toque o clic habilita la rueda del mouse: evita que el mapa atrape el scroll de la página
        mapa.once('focus click', function () { mapa.scrollWheelZoom.enable(); });
        return mapa;
    }

    window.ItinerarioMapa = {dibujar: dibujar};

    function iniciar() {
        document.querySelectorAll('.itinerario-mapa[data-route]').forEach(function (elemento) {
            dibujar(elemento, JSON.parse(elemento.getAttribute('data-route')));
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
})();
