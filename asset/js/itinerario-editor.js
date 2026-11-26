/*
 * Panel de administración, formulario de un ítem con la plantilla «Itinerario»:
 *  - vista previa del recorrido en el mapa, que se actualiza al agregar, quitar o
 *    reordenar paradas (antes de guardar);
 *  - al elegir una parada con «Elemento», la lista muestra solo ítems con ubicación
 *    de Mapping (filtro has_features de Mapping).
 */
(function ($) {
    'use strict';

    var CAMPO = '#properties [data-property-term="itinerario:stop"]';
    var config = document.getElementById('itinerario-editor-config');
    if (!config) {
        return;
    }
    var urlVistaPrevia = config.getAttribute('data-preview-url');
    var textos = JSON.parse(config.getAttribute('data-texts'));
    var eligiendoParada = false;
    var ultimaConsulta = null;
    var demora = null;

    function campoParadas() {
        return document.querySelector(CAMPO);
    }

    function idsParadas() {
        var campo = campoParadas();
        if (!campo) {
            return [];
        }
        return Array.prototype.slice.call(campo.querySelectorAll('.value:not(.template):not(.delete) [data-value-key="value_resource_id"]'))
            .map(function (input) { return input.value; })
            .filter(Boolean);
    }

    // Modo de recorrido escrito en el formulario (A pie, En auto…): define el ruteo
    function modoRecorrido() {
        var campo = document.querySelector('#properties [data-property-term="itinerario:travelMode"] .value:not(.template):not(.delete) textarea');
        return campo ? campo.value : '';
    }

    function panel() {
        var existente = document.getElementById('itinerario-vista-previa');
        var campo = campoParadas();
        if (!campo) {
            if (existente) {
                existente.remove();
            }
            ultimaConsulta = null;
            return null;
        }
        if (existente) {
            return existente;
        }
        var div = document.createElement('div');
        div.id = 'itinerario-vista-previa';
        div.className = 'itinerario-vista-previa';
        div.innerHTML = '<h4></h4><p class="itinerario-vista-previa-estado" aria-live="polite"></p><div class="itinerario-mapa"></div>';
        div.querySelector('h4').textContent = textos.title;
        campo.parentNode.insertBefore(div, campo.nextSibling);
        return div;
    }

    function actualizar() {
        var contenedor = panel();
        if (!contenedor) {
            return;
        }
        var ids = idsParadas().join(',') + '|' + modoRecorrido();
        var soloIds = ids.split('|')[0];
        if (ids === ultimaConsulta) {
            return;
        }
        ultimaConsulta = ids;
        var estado = contenedor.querySelector('.itinerario-vista-previa-estado');
        var mapa = contenedor.querySelector('.itinerario-mapa');
        if (!soloIds) {
            estado.textContent = textos.empty;
            mapa.hidden = true;
            return;
        }
        estado.textContent = textos.loading;
        $.getJSON(urlVistaPrevia, {ids: soloIds, modo: modoRecorrido()}).done(function (recorrido) {
            if (ids !== ultimaConsulta) {
                return; // llegó tarde: ya hay otra consulta más nueva
            }
            var sinUbicacion = recorrido.stops_without_location;
            var porCalles = recorrido.street_distance !== null && recorrido.street_distance !== undefined;
            estado.textContent = (porCalles ? textos.summaryStreets : textos.summary)
                .replace('%1$d', recorrido.stops.length)
                .replace('%2$s', ((porCalles ? recorrido.street_distance : recorrido.straight_line_distance) / 1000).toFixed(1).replace('.', ','))
                + (sinUbicacion ? ' ' + textos.withoutLocation.replace('%d', sinUbicacion) : '')
                + (recorrido.routing === 'unavailable' ? ' ' + textos.noRouting : '');
            mapa.hidden = recorrido.stops.length === sinUbicacion;
            if (!mapa.hidden) {
                window.ItinerarioMapa.dibujar(mapa, recorrido);
            }
        }).fail(function () {
            estado.textContent = textos.error;
        });
    }

    function programar() {
        clearTimeout(demora);
        demora = setTimeout(actualizar, 400);
    }

    // Cambios en el formulario: plantilla elegida, paradas agregadas, quitadas o reordenadas
    var propiedades = document.getElementById('properties');
    if (propiedades) {
        new MutationObserver(programar).observe(propiedades, {
            childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'value']
        });
    }
    $(document).on('change', '#resource-template-select', programar);
    $(document).on('o:sidebar-content-loaded', programar);
    programar();

    // Al abrir la lista de ítems desde el campo de paradas, filtrar por ubicación.
    // En fase de captura: Omeka pide la lista en su propio manejador de clic, y el
    // filtro tiene que estar decidido antes de esa petición.
    document.addEventListener('click', function (evento) {
        if (!evento.target.closest || !evento.target.closest('#properties')) {
            return;
        }
        var campo = evento.target.closest('[data-property-term]');
        eligiendoParada = !!campo && campo.getAttribute('data-property-term') === 'itinerario:stop';
    }, true);
    $.ajaxPrefilter(function (options) {
        if (eligiendoParada && /sidebar-select/.test(options.url) && !/has_features=/.test(options.url)) {
            options.url += (options.url.indexOf('?') === -1 ? '?' : '&') + 'has_features=1';
        }
    });
    $(document).ajaxComplete(function (event, xhr, options) {
        if (!eligiendoParada || !/sidebar-select/.test(options.url)) {
            return;
        }
        var contenido = $('#select-resource .sidebar-content, #select-resource').first();
        if (contenido.length && !contenido.find('.itinerario-solo-ubicados').length) {
            contenido.prepend($('<p class="itinerario-solo-ubicados"></p>').text(textos.onlyLocated));
        }
        programar();
    });
})(jQuery);
