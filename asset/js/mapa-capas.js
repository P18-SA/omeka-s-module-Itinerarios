/*
 * Bloque «Mapa por capas»: un grupo de marcadores por colección, que se muestra u
 * oculta con las casillas de arriba del mapa (también con teclado). Leaflet viene
 * del módulo Mapping; teselas de OpenStreetMap, sin claves.
 */
(function () {
    'use strict';

    function popup(p, ver) {
        var div = document.createElement('div');
        div.className = 'mapa-capas-popup';
        if (p.imagen) {
            var img = document.createElement('img');
            img.src = p.imagen;
            img.alt = '';
            img.width = 64;
            img.height = 64;
            div.appendChild(img);
        }
        var texto = document.createElement('div');
        var a = document.createElement('a');
        a.href = p.url;
        a.textContent = p.titulo;
        texto.appendChild(a);
        if (p.tipo) {
            var t = document.createElement('p');
            t.textContent = p.tipo;
            texto.appendChild(t);
        }
        div.appendChild(texto);
        return div;
    }

    function iniciar(elemento) {
        var datos = JSON.parse(elemento.getAttribute('data-mapa'));
        var mapa = L.map(elemento, {scrollWheelZoom: false});
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
        }).addTo(mapa);

        var grupos = datos.capas.map(function () { return L.featureGroup().addTo(mapa); });
        datos.puntos.forEach(function (p) {
            var color = datos.capas[p.capa].color;
            var marcador = L.marker([p.lat, p.lng], {
                title: p.titulo,
                alt: p.titulo,
                icon: L.divIcon({
                    className: 'mapa-capas-marcador',
                    html: '<span style="background:' + color + '"></span>',
                    iconSize: [22, 22],
                    iconAnchor: [11, 11],
                    popupAnchor: [0, -10]
                })
            }).bindPopup(popup(p, datos.ver)).addTo(grupos[p.capa]);
            marcador.on('popupopen', function () { window.Itinerarios.avisar('marcador', {id: p.id}); });
        });

        var encuadrar = function () {
            var limites = L.latLngBounds([]);
            grupos.forEach(function (g) {
                if (mapa.hasLayer(g) && g.getLayers().length) {
                    limites.extend(g.getBounds());
                }
            });
            if (limites.isValid()) {
                mapa.fitBounds(limites, {padding: [30, 30], maxZoom: 15});
            }
        };
        // Sin puntos: el departamento de Florida
        mapa.setView([-34.0, -56.1], 9);
        encuadrar();

        var seccion = elemento.closest('.mapa-capas');
        seccion.querySelectorAll('input[data-capa]').forEach(function (casilla) {
            casilla.addEventListener('change', function () {
                var g = grupos[+casilla.getAttribute('data-capa')];
                if (casilla.checked) {
                    g.addTo(mapa);
                } else {
                    mapa.removeLayer(g);
                }
            });
        });
        mapa.once('focus click', function () { mapa.scrollWheelZoom.enable(); });
        window.Itinerarios.ubicacionAlVer(mapa, datos.yo,
            L.latLngBounds(datos.puntos.map(function (p) { return [p.lat, p.lng]; })));
    }

    function todos() {
        document.querySelectorAll('.mapa-capas-mapa[data-mapa]').forEach(iniciar);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', todos);
    } else {
        todos();
    }
})();
