/*
 * «Armá tu viaje»: interfaz del planificador del módulo Itinerarios. El diseño sigue el
 * del planificador de Descubrí Montevideo+ (/planifica/intereses), de Súbito Red.
 *
 *   1. Intereses: categorías (tipo de recurso) en tarjetas con foto.
 *   2. Disponibilidad: fechas, horario de cada día, cómo se mueve, ritmo, almuerzo.
 *   3. Selección: solo los lugares que abren en esa disponibilidad, en lista o en mapa.
 *   4. Plan: lo arma el servidor (Planificador\Motor) día por día, con horas y el
 *      recorrido por calles en el mapa.
 *
 * El estado va en el fragmento de la URL (#plan=...), así el plan se puede compartir
 * o volver a abrir; al abrirlo se vuelve a calcular con los horarios del momento.
 *
 * El tema puede definir window.ITINERARIOS_TEMA = {imagenesTipo: {tipo: url}} con un
 * dibujo por tipo, para las categorías y los lugares que no tienen foto.
 */
(function () {
    'use strict';

    var COLORES = ['#0a677c', '#c4141a', '#7a4fa3', '#2f7d32', '#b35c00', '#1f4e9c', '#8a6d00'];
    var HORA_MIN = 360;   // 6:00
    var HORA_MAX = 1410;  // 23:30
    var RITMOS = ['relajado', 'moderado', 'intenso'];

    // Lucide 0.511 (https://lucide.dev, licencia ISC)
    var ICONOS = {
        'arrow-right': '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'arrow-left': '<path d="m12 19-7-7 7-7"/><path d="M19 12H5"/>',
        'chevron-right': '<path d="m9 18 6-6-6-6"/>',
        'check': '<path d="M20 6 9 17l-5-5"/>',
        'rotate-ccw': '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/>',
        'heart': '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>',
        'calendar-days': '<path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/><path d="M8 14h.01"/><path d="M12 14h.01"/><path d="M16 14h.01"/><path d="M8 18h.01"/><path d="M12 18h.01"/><path d="M16 18h.01"/>',
        'clock': '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'route': '<circle cx="6" cy="19" r="3"/><path d="M9 19h8.5a3.5 3.5 0 0 0 0-7h-11a3.5 3.5 0 0 1 0-7H15"/><circle cx="18" cy="5" r="3"/>',
        'gauge': '<path d="m12 14 4-4"/><path d="M3.34 19a10 10 0 1 1 17.32 0"/>',
        'utensils': '<path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path d="M7 2v20"/><path d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"/>',
        'map-pin': '<path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/>',
        'layout-grid': '<rect width="7" height="7" x="3" y="3" rx="1"/><rect width="7" height="7" x="14" y="3" rx="1"/><rect width="7" height="7" x="14" y="14" rx="1"/><rect width="7" height="7" x="3" y="14" rx="1"/>',
        'map': '<path d="M14.106 5.553a2 2 0 0 0 1.788 0l3.659-1.83A1 1 0 0 1 21 4.619v12.764a1 1 0 0 1-.553.894l-4.553 2.277a2 2 0 0 1-1.788 0l-4.212-2.106a2 2 0 0 0-1.788 0l-3.659 1.83A1 1 0 0 1 3 19.381V6.618a1 1 0 0 1 .553-.894l4.553-2.277a2 2 0 0 1 1.788 0z"/><path d="M15 5.764v15"/><path d="M9 3.236v15"/>',
        'footprints': '<path d="M4 16v-2.38C4 11.5 2.97 10.5 3 8c.03-2.72 1.49-6 4.5-6C9.37 2 10 3.8 10 5.5c0 3.11-2 5.66-2 8.68V16a2 2 0 1 1-4 0Z"/><path d="M20 20v-2.38c0-2.12 1.03-3.12 1-5.62-.03-2.72-1.49-6-4.5-6C14.63 6 14 7.8 14 9.5c0 3.11 2 5.66 2 8.68V20a2 2 0 1 0 4 0Z"/><path d="M16 17h4"/><path d="M4 13h4"/>',
        'car': '<path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/>',
        'bike': '<circle cx="18.5" cy="17.5" r="3.5"/><circle cx="5.5" cy="17.5" r="3.5"/><circle cx="15" cy="5" r="1"/><path d="M12 17.5V14l-3-3 4-3 2 3h2"/>',
        'share-2': '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" x2="15.42" y1="13.51" y2="17.49"/><line x1="15.41" x2="8.59" y1="6.51" y2="10.49"/>',
        'printer': '<path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6"/><rect x="6" y="14" width="12" height="8" rx="1"/>',
        'info': '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>'
    };
    var ICONO_CORAZON = '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">' + ICONOS.heart + '</svg>';

    function icono(nombre, tam) {
        var s = document.createElement('span');
        s.className = 'planificador-icono';
        s.setAttribute('aria-hidden', 'true');
        s.innerHTML = '<svg width="' + (tam || 18) + '" height="' + (tam || 18) + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">' + ICONOS[nombre] + '</svg>';
        return s;
    }

    function el(tag, attrs, hijos) {
        var e = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) {
            if (k === 'text') {
                e.textContent = attrs[k];
            } else if (k === 'class') {
                e.className = attrs[k] || '';
            } else if (k.indexOf('on') === 0) {
                e.addEventListener(k.slice(2), attrs[k]);
            } else if (attrs[k] !== null && attrs[k] !== undefined && attrs[k] !== false) {
                e.setAttribute(k, attrs[k] === true ? '' : attrs[k]);
            }
        });
        (hijos || []).forEach(function (h) {
            if (h) {
                e.appendChild(typeof h === 'string' ? document.createTextNode(h) : h);
            }
        });
        return e;
    }

    function fmt(texto) {
        var args = Array.prototype.slice.call(arguments, 1);
        var i = 0;
        return texto.replace(/%(?:(\d)\$)?(?:0?2)?[ds]/g, function (m, n) {
            var v = args[n ? n - 1 : i++];
            return /02d$/.test(m) ? ('0' + v).slice(-2) : String(v);
        });
    }

    // Avisos para medir el uso (ver ubicacion.js y el README); sin nadie escuchando no hacen nada
    function avisar(nombre, datos) {
        if (window.Itinerarios) {
            window.Itinerarios.avisar(nombre, datos);
        }
    }

    function aMinutos(v) {
        var p = String(v).split(':');
        return p[0] * 60 + +p[1];
    }

    function aHora(min) {
        return ('0' + Math.floor(min / 60)).slice(-2) + ':' + ('0' + min % 60).slice(-2);
    }

    function teselas(mapa) {
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
        }).addTo(mapa);
    }

    function Planificador(raiz) {
        this.raiz = raiz;
        this.cfg = JSON.parse(raiz.getAttribute('data-config'));
        this.t = this.cfg.textos;
        this.dibujos = (window.ITINERARIOS_TEMA && window.ITINERARIOS_TEMA.imagenesTipo) || {};
        this.estado = {
            paso: 1, categorias: [], desde: this.cfg.hoy, hasta: this.cfg.hoy,
            hi: '09:00', hf: '19:00', modo: 'pie', ritmo: 'moderado', almuerzo: true, elegidos: []
        };
        this.leerHash();
        this.mapas = [];
        this.desdeEnlace = /plan=/.test(location.hash); // plan compartido o página recargada
        this.mostrar();
        this.desdeEnlace = false;
    }

    Planificador.prototype.leerHash = function () {
        var m = location.hash.match(/plan=([^&]+)/);
        if (!m) {
            return;
        }
        try {
            var guardado = JSON.parse(decodeURIComponent(escape(atob(decodeURIComponent(m[1])))));
            Object.keys(this.estado).forEach(function (k) {
                if (guardado[k] !== undefined) {
                    this.estado[k] = guardado[k];
                }
            }, this);
        } catch (e) {
            // enlace roto: se empieza de cero
        }
    };

    Planificador.prototype.guardarHash = function () {
        var codigo = btoa(unescape(encodeURIComponent(JSON.stringify(this.estado))));
        history.replaceState(null, '', '#plan=' + encodeURIComponent(codigo));
    };

    Planificador.prototype.ir = function (paso) {
        this.estado.paso = paso;
        this.guardarHash();
        this.mostrar();
        this.raiz.scrollIntoView({block: 'start'});
        this.raiz.querySelector('.planificador-titulo').focus({preventScroll: true});
    };

    Planificador.prototype.mostrar = function () {
        var t = this.t;
        var paso = this.estado.paso;
        this.mapas.forEach(function (m) { m.remove(); });
        this.mapas = [];
        avisar('paso', {paso: paso, desdeEnlace: this.desdeEnlace});
        this.raiz.innerHTML = '';
        this.raiz.appendChild(el('h2', {class: 'planificador-titulo', tabindex: '-1', text: t.titulos[paso - 1]}));
        this.raiz.appendChild(el('p', {class: 'planificador-bajada', text: paso === 1 && this.cfg.intro ? this.cfg.intro : t.bajadas[paso - 1]}));
        this.raiz.appendChild(this.pasos());
        var cuerpo = el('div', {class: 'planificador-paso'});
        this.raiz.appendChild(cuerpo);
        [null, this.pasoIntereses, this.pasoDisponibilidad, this.pasoLugares, this.pasoPlan][paso].call(this, cuerpo);
    };

    Planificador.prototype.pasos = function () {
        var paso = this.estado.paso;
        return el('ol', {class: 'planificador-pasos', 'aria-label': this.t.stepsLabel}, this.t.pasos.map(function (n, i) {
            return el('li', {
                class: i + 1 < paso ? 'hecho' : (i + 1 === paso ? 'actual' : ''),
                'aria-current': i + 1 === paso ? 'step' : null
            }, [el('span', {text: n}), i < 3 ? icono('chevron-right', 16) : null]);
        }));
    };

    Planificador.prototype.estadoTexto = function (cuerpo, texto, clase) {
        var p = el('p', {class: 'planificador-estado ' + (clase || ''), role: 'status', text: texto});
        cuerpo.appendChild(p);
        return p;
    };

    Planificador.prototype.volver = function (paso, texto) {
        var self = this;
        return el('button', {type: 'button', class: 'planificador-boton secundario', onclick: function () { self.ir(paso); }},
            [texto || this.t.back]);
    };

    /** Foto del lugar; si no tiene, el dibujo de su tipo; si tampoco, un marcador. */
    Planificador.prototype.imagen = function (url, tipo) {
        var fuente = url || this.dibujos[tipo];
        return fuente
            ? el('img', {src: fuente, alt: '', loading: 'lazy', class: url ? '' : 'es-dibujo'})
            : el('span', {class: 'planificador-sin-imagen'}, [icono('map-pin', 28)]);
    };

    Planificador.prototype.pedirLugares = function (conDisponibilidad) {
        var s = this.estado;
        var q = {site: this.cfg.site};
        if (conDisponibilidad) {
            q.desde = s.desde; q.hasta = s.hasta; q.hora_inicio = s.hi; q.hora_fin = s.hf;
        }
        var url = this.cfg.lugares + '?' + Object.keys(q).map(function (k) {
            return encodeURIComponent(k) + '=' + encodeURIComponent(q[k]);
        }).join('&');
        return fetch(url, {headers: {Accept: 'application/json'}}).then(function (r) {
            return r.json().then(function (d) {
                if (!r.ok) {
                    throw new Error(d.error || r.status);
                }
                return d;
            });
        });
    };

    // --- 1. Intereses ------------------------------------------------------------
    Planificador.prototype.pasoIntereses = function (cuerpo) {
        var self = this;
        var t = this.t;
        var s = this.estado;
        var cargando = this.estadoTexto(cuerpo, t.loading);
        this.pedirLugares(false).then(function (d) {
            cargando.remove();
            if (!d.categorias.length) {
                self.estadoTexto(cuerpo, t.noPlaces);
                return;
            }
            var tipos = d.categorias.map(function (c) { return c.tipo; });
            s.categorias = s.categorias.filter(function (c) { return tipos.indexOf(c) >= 0; });

            var botones = {};
            var cuenta = el('span', {class: 'planificador-cuenta', 'aria-live': 'polite'});
            var limpiar = el('button', {type: 'button', class: 'planificador-chico', onclick: function () { marcar([]); }},
                [icono('rotate-ccw', 16), t.clear]);
            var siguiente = el('button', {type: 'button', class: 'planificador-boton', onclick: function () {
                avisar('categorias', {categorias: s.categorias.slice()});
                self.ir(2);
            }},
                [t.next, icono('arrow-right')]);
            var marcar = function (lista) {
                s.categorias = lista;
                tipos.forEach(function (tipo) {
                    botones[tipo].setAttribute('aria-pressed', lista.indexOf(tipo) >= 0 ? 'true' : 'false');
                });
                cuenta.textContent = fmt(t.chosenCategories, lista.length);
                limpiar.disabled = !lista.length;
                siguiente.disabled = !lista.length;
            };

            cuerpo.appendChild(el('div', {class: 'planificador-cabecera'}, [
                el('h3', {text: t.categories}),
                el('div', {class: 'planificador-herramientas'}, [
                    cuenta,
                    el('button', {type: 'button', class: 'planificador-chico lleno', onclick: function () { marcar(tipos.slice()); }},
                        [icono('check', 16), t.selectAll]),
                    limpiar
                ])
            ]));
            cuerpo.appendChild(el('ul', {class: 'planificador-categorias'}, d.categorias.map(function (c) {
                var conFoto = d.lugares.filter(function (l) { return l.tipo === c.tipo && l.imagen; })[0];
                botones[c.tipo] = el('button', {
                    type: 'button', class: 'planificador-categoria',
                    onclick: function () {
                        var lista = s.categorias.slice();
                        var i = lista.indexOf(c.tipo);
                        if (i >= 0) {
                            lista.splice(i, 1);
                        } else {
                            lista.push(c.tipo);
                        }
                        marcar(lista);
                    }
                }, [
                    self.imagen(conFoto && conFoto.imagen, c.tipo),
                    el('span', {class: 'planificador-marca'}, [icono('check', 13)]),
                    el('span', {class: 'planificador-categoria-nombre', text: c.tipo}),
                    el('span', {class: 'planificador-oculto', text: ' (' + c.cantidad + ')'})
                ]);
                return el('li', {}, [botones[c.tipo]]);
            })));
            cuerpo.appendChild(el('div', {class: 'planificador-acciones'}, [siguiente]));
            marcar(s.categorias);
        }).catch(function () {
            cargando.textContent = t.loadError;
            cargando.classList.add('error');
            cuerpo.appendChild(cargando);
        });
    };

    // --- 2. Disponibilidad ---------------------------------------------------------
    Planificador.prototype.pasoDisponibilidad = function (cuerpo) {
        var self = this;
        var t = this.t;
        var s = this.estado;
        if (s.desde < this.cfg.hoy) {
            s.desde = this.cfg.hoy;
        }
        if (s.hasta < s.desde) {
            s.hasta = s.desde;
        }
        var form = el('form', {class: 'planificador-form', novalidate: true});
        var tarjeta = function (nombreIcono, titulo, ayuda, hijos, clase) {
            return el('fieldset', {class: 'planificador-tarjeta ' + (clase || '')}, [
                el('legend', {class: 'planificador-oculto', text: titulo}),
                el('div', {class: 'planificador-tarjeta-cabeza'}, [
                    el('span', {class: 'planificador-redondo'}, [icono(nombreIcono, 18)]),
                    el('div', {}, [
                        el('p', {class: 'planificador-tarjeta-titulo', 'aria-hidden': 'true', text: titulo}),
                        el('p', {text: ayuda})
                    ])
                ])
            ].concat(hijos));
        };

        // Fechas
        var maximo = function (desde) {
            var d = new Date(desde + 'T12:00:00');
            d.setDate(d.getDate() + 6);
            return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
        };
        var desde = el('input', {type: 'date', id: 'planificador-desde', value: s.desde, min: this.cfg.hoy, required: true});
        var hasta = el('input', {type: 'date', id: 'planificador-hasta', value: s.hasta, min: s.desde, max: maximo(s.desde), required: true});
        desde.addEventListener('change', function () {
            if (!desde.value) {
                return;
            }
            hasta.min = desde.value;
            hasta.max = maximo(desde.value);
            if (!hasta.value || hasta.value < hasta.min || hasta.value > hasta.max) {
                hasta.value = desde.value;
            }
        });
        var campo = function (etiqueta, input) {
            return el('div', {class: 'planificador-campo'}, [el('label', {'for': input.id, text: etiqueta}), input]);
        };

        // Horario: dos deslizadores sobre la misma barra
        var valorHoras = el('output', {class: 'planificador-valor'});
        var deslizador = function (etiqueta, valor) {
            return el('input', {type: 'range', min: HORA_MIN, max: HORA_MAX, step: 30, value: valor, 'aria-label': etiqueta});
        };
        var hi = deslizador(t.hoursFrom, aMinutos(s.hi));
        var hf = deslizador(t.hoursTo, aMinutos(s.hf));
        var barra = el('div', {class: 'planificador-rango doble'}, [el('span', {class: 'planificador-rango-lleno'}), hi, hf]);
        var pintarHoras = function (movido) {
            if (+hf.value - +hi.value < 120) { // al menos dos horas por día
                if (movido === hi) {
                    hi.value = +hf.value - 120;
                } else {
                    hf.value = +hi.value + 120;
                }
                if (+hf.value - +hi.value < 120) {
                    hi.value = +hf.value - 120;
                    hf.value = +hi.value + 120;
                }
            }
            var fraccion = function (v) { return (v - HORA_MIN) / (HORA_MAX - HORA_MIN); };
            barra.style.setProperty('--desde', fraccion(hi.value));
            barra.style.setProperty('--hasta', fraccion(hf.value));
            hi.setAttribute('aria-valuetext', aHora(+hi.value));
            hf.setAttribute('aria-valuetext', aHora(+hf.value));
            valorHoras.textContent = aHora(+hi.value) + ' – ' + aHora(+hf.value);
        };
        hi.addEventListener('input', function () { pintarHoras(hi); });
        hf.addEventListener('input', function () { pintarHoras(hf); });

        // Ritmo: un deslizador de tres posiciones
        var valorRitmo = el('output', {class: 'planificador-valor'});
        var ritmo = el('input', {type: 'range', min: 0, max: 2, step: 1, value: Math.max(0, RITMOS.indexOf(s.ritmo)), 'aria-label': t.pace});
        var etiquetas = el('div', {class: 'planificador-rango-etiquetas', 'aria-hidden': 'true'}, RITMOS.map(function (r) {
            return el('span', {text: t[r]});
        }));
        var barraRitmo = el('div', {class: 'planificador-rango'}, [el('span', {class: 'planificador-rango-lleno'}), ritmo]);
        var pintarRitmo = function () {
            var r = RITMOS[ritmo.value];
            valorRitmo.textContent = t[r];
            ritmo.setAttribute('aria-valuetext', t[r]);
            barraRitmo.style.setProperty('--desde', 0);
            barraRitmo.style.setProperty('--hasta', ritmo.value / 2);
            [].forEach.call(etiquetas.children, function (e, i) { e.classList.toggle('actual', i === +ritmo.value); });
        };
        ritmo.addEventListener('input', pintarRitmo);

        var almuerzo = el('input', {type: 'checkbox', id: 'planificador-almuerzo', checked: s.almuerzo});
        form.appendChild(tarjeta('calendar-days', t.dates, t.datesHelp, [
            el('div', {class: 'planificador-campos'}, [campo(t.arrival, desde), campo(t.departure, hasta)])
        ]));
        form.appendChild(tarjeta('clock', t.dailyHours, t.dailyHoursHelp, [valorHoras, barra]));
        form.appendChild(tarjeta('route', t.mode, t.modeHelp, [
            el('div', {class: 'planificador-modos'}, [['pie', 'footprints'], ['auto', 'car'], ['bici', 'bike']].map(function (m) {
                return el('label', {}, [
                    el('input', {type: 'radio', name: 'modo', value: m[0], checked: m[0] === s.modo}),
                    el('span', {}, [icono(m[1], 20), t[m[0]]])
                ]);
            }))
        ]));
        form.appendChild(tarjeta('gauge', t.pace, t.paceHelp, [valorRitmo, etiquetas, barraRitmo]));
        form.appendChild(tarjeta('utensils', t.lunch, t.lunchHelp, [
            el('label', {class: 'planificador-llave', 'for': 'planificador-almuerzo'},
                [almuerzo, el('span', {'aria-hidden': 'true'}), t.lunchLabel])
        ], 'ancha'));
        var error = el('p', {class: 'planificador-estado error', role: 'alert', hidden: true});
        form.appendChild(error);
        form.appendChild(el('div', {class: 'planificador-acciones'}, [
            this.volver(1),
            el('button', {type: 'submit', class: 'planificador-boton'}, [t.next, icono('arrow-right')])
        ]));
        pintarHoras();
        pintarRitmo();

        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            var dias = (new Date(hasta.value) - new Date(desde.value)) / 86400000 + 1;
            if (!desde.value || !hasta.value || desde.value < self.cfg.hoy || dias < 1 || dias > 7) {
                error.textContent = t.invalidDates;
                error.hidden = false;
                return;
            }
            s.desde = desde.value; s.hasta = hasta.value;
            s.hi = aHora(+hi.value); s.hf = aHora(+hf.value);
            s.modo = form.querySelector('input[name=modo]:checked').value;
            s.ritmo = RITMOS[ritmo.value];
            s.almuerzo = almuerzo.checked;
            avisar('disponibilidad', {modo: s.modo, ritmo: s.ritmo, dias: dias,
                anticipacion: Math.round((new Date(s.desde) - new Date(self.cfg.hoy)) / 86400000)});
            self.ir(3);
        });
        cuerpo.appendChild(form);
    };

    // --- 3. Selección de lugares -----------------------------------------------------
    Planificador.prototype.diaCorto = function (fecha) {
        var d = new Date(fecha + 'T12:00:00');
        return this.t.weekdays[(d.getDay() + 6) % 7] + ' ' + d.getDate();
    };

    Planificador.prototype.pasoLugares = function (cuerpo) {
        var self = this;
        var cargando = this.estadoTexto(cuerpo, this.t.loading);
        this.pedirLugares(true).then(function (d) {
            cargando.remove();
            self.seleccion(cuerpo, d);
        }).catch(function (e) {
            cargando.textContent = e && e.message && !/^\d+$/.test(e.message) ? e.message : self.t.loadError;
            cargando.classList.add('error');
            cuerpo.appendChild(cargando);
            cuerpo.appendChild(el('div', {class: 'planificador-acciones'}, [self.volver(2)]));
        });
    };

    Planificador.prototype.seleccion = function (cuerpo, d) {
        var self = this;
        var t = this.t;
        var s = this.estado;
        var lugares = d.lugares.filter(function (l) { return s.categorias.indexOf(l.tipo) >= 0; });
        var ids = lugares.map(function (l) { return l.id; });
        s.elegidos = s.elegidos.filter(function (id) { return ids.indexOf(id) >= 0; });
        this.guardarHash();
        if (!lugares.length) {
            this.estadoTexto(cuerpo, t.none);
            cuerpo.appendChild(el('div', {class: 'planificador-acciones'}, [this.volver(2)]));
            return;
        }

        var filtro = null; // categoría visible; null = todas
        var vista = 'lista';
        var corazones = {};
        var tarjetas = {};
        var marcadores = {};
        var mapa = null;
        var contador = el('p', {class: 'planificador-contador', 'aria-live': 'polite'});
        var armar = el('button', {type: 'button', class: 'planificador-boton', onclick: function () { self.ir(4); }},
            [t.buildPlan, icono('arrow-right')]);

        var estaElegido = function (id) { return s.elegidos.indexOf(id) >= 0; };
        var pintar = function (id) {
            corazones[id].setAttribute('aria-pressed', estaElegido(id) ? 'true' : 'false');
            if (marcadores[id] && marcadores[id].getElement()) {
                marcadores[id].getElement().classList.toggle('elegido', estaElegido(id));
            }
        };
        var actualizar = function () {
            contador.textContent = fmt(t.chosen, s.elegidos.length);
            armar.disabled = !s.elegidos.length;
            chips.forEach(function (c) {
                var n = lugares.filter(function (l) { return (!c.tipo || l.tipo === c.tipo) && estaElegido(l.id); }).length;
                c.elegidos.textContent = '';
                if (n) {
                    c.elegidos.appendChild(icono('heart', 13));
                    c.elegidos.appendChild(document.createTextNode(String(n)));
                }
            });
            self.guardarHash();
        };
        var alternar = function (id) {
            var i = s.elegidos.indexOf(id);
            if (i >= 0) {
                s.elegidos.splice(i, 1);
            } else {
                s.elegidos.push(id);
            }
            avisar('favorito', {id: id, elegido: i < 0});
            pintar(id);
            actualizar();
        };

        // Barra fija: categorías y vista
        var tipos = s.categorias.filter(function (c) { return lugares.some(function (l) { return l.tipo === c; }); });
        var chips = (tipos.length > 1 ? [null] : []).concat(tipos).map(function (tipo) {
            var elegidos = el('span', {class: 'planificador-chip-elegidos', 'aria-hidden': 'true'});
            var n = lugares.filter(function (l) { return !tipo || l.tipo === tipo; }).length;
            return {
                tipo: tipo,
                elegidos: elegidos,
                boton: el('button', {type: 'button', class: 'planificador-chip', onclick: function () { filtrar(tipo); }},
                    [tipo || t.all, el('span', {class: 'planificador-chip-n', text: String(n)}), elegidos])
            };
        });
        var botonVista = function (nombre, nombreIcono, texto) {
            return el('button', {type: 'button', 'aria-pressed': nombre === vista ? 'true' : 'false', onclick: function () { ver(nombre); }},
                [icono(nombreIcono, 16), el('span', {text: texto})]);
        };
        var vistas = {lista: botonVista('lista', 'layout-grid', t.list), mapa: botonVista('mapa', 'map', t.map)};
        cuerpo.appendChild(el('div', {class: 'planificador-filtros'}, [
            el('div', {class: 'planificador-chips', role: 'group', 'aria-label': t.categories},
                chips.map(function (c) { return c.boton; })),
            el('div', {class: 'planificador-vistas', role: 'group', 'aria-label': t.view}, [vistas.lista, vistas.mapa])
        ]));
        if (d.no_disponibles) {
            cuerpo.appendChild(el('p', {class: 'planificador-nota', text: fmt(t.hidden, d.no_disponibles)}));
        }

        // Lista: toda la tarjeta abre la ficha; el corazón agrega el lugar al viaje
        var lista = el('ul', {class: 'planificador-lugares'}, lugares.map(function (l) {
            corazones[l.id] = el('button', {
                type: 'button', class: 'planificador-corazon', 'aria-label': t.add + ': ' + l.titulo,
                onclick: function () { alternar(l.id); }
            }, [icono('heart', 22)]);
            tarjetas[l.id] = el('li', {class: 'planificador-lugar'}, [
                el('div', {class: 'planificador-lugar-foto'}, [self.imagen(l.imagen, l.tipo)]),
                el('h3', {}, [el('a', {href: l.url, target: '_blank', rel: 'noopener', text: l.titulo})]),
                el('p', {text: l.localidad ? l.tipo + ', ' + l.localidad : l.tipo}),
                el('p', {class: 'planificador-dato'}, [icono('clock', 15), el('span', {text: l.horario_texto})]),
                el('p', {class: 'planificador-dato'}, [icono('calendar-days', 15), el('span', {text:
                    l.dias_posibles.map(function (f) { return self.diaCorto(f); }).join(', ') + '. ' + fmt(t.visit, l.duracion)})]),
                corazones[l.id]
            ]);
            return tarjetas[l.id];
        }));
        var mapaEl = el('div', {class: 'planificador-mapa grande', role: 'region', 'aria-label': t.placesMap, hidden: true});
        cuerpo.appendChild(lista);
        cuerpo.appendChild(mapaEl);
        cuerpo.appendChild(el('div', {class: 'planificador-barra'}, [contador, this.volver(2), armar]));

        var encuadrar = function () {
            mapa.fitBounds(lugares.filter(function (l) { return !filtro || l.tipo === filtro; })
                .map(function (l) { return [l.lat, l.lng]; }), {padding: [40, 40], maxZoom: 15});
        };
        var filtrar = function (tipo) {
            filtro = tipo;
            chips.forEach(function (c) { c.boton.setAttribute('aria-pressed', c.tipo === tipo ? 'true' : 'false'); });
            lugares.forEach(function (l) {
                var visible = !tipo || l.tipo === tipo;
                tarjetas[l.id].hidden = !visible;
                if (!mapa) {
                    return;
                }
                if (visible) {
                    marcadores[l.id].addTo(mapa);
                    pintar(l.id);
                } else {
                    marcadores[l.id].remove();
                }
            });
            if (mapa && vista === 'mapa') {
                encuadrar();
            }
        };
        // El mapa se crea la primera vez que se ve: Leaflet necesita su tamaño real
        var crearMapa = function () {
            mapa = L.map(mapaEl, {scrollWheelZoom: false});
            self.mapas.push(mapa);
            teselas(mapa);
            mapa.once('focus click', function () { mapa.scrollWheelZoom.enable(); });
            if (window.Itinerarios) {
                window.Itinerarios.ubicacionAlVer(mapa, t.yourLocation,
                    L.latLngBounds(lugares.map(function (l) { return [l.lat, l.lng]; })));
            }
            lugares.forEach(function (l) {
                marcadores[l.id] = L.marker([l.lat, l.lng], {
                    title: l.titulo,
                    alt: l.titulo,
                    icon: L.divIcon({className: 'planificador-marcador', html: ICONO_CORAZON, iconSize: [34, 34]})
                }).bindPopup(function () {
                    var boton = el('button', {type: 'button', class: 'planificador-boton chico',
                        text: estaElegido(l.id) ? t.remove : t.add,
                        onclick: function () {
                            alternar(l.id);
                            boton.textContent = estaElegido(l.id) ? t.remove : t.add;
                        }});
                    return el('div', {class: 'planificador-globo'}, [
                        el('a', {href: l.url, target: '_blank', rel: 'noopener', text: l.titulo}),
                        el('p', {text: l.tipo}),
                        boton
                    ]);
                }).on('popupopen', function () { avisar('marcador', {id: l.id}); });
            });
        };
        var ver = function (cual) {
            vista = cual;
            vistas.lista.setAttribute('aria-pressed', cual === 'lista' ? 'true' : 'false');
            vistas.mapa.setAttribute('aria-pressed', cual === 'mapa' ? 'true' : 'false');
            lista.hidden = cual !== 'lista';
            mapaEl.hidden = cual !== 'mapa';
            if (cual === 'mapa') {
                if (!mapa) {
                    crearMapa();
                    encuadrar();
                }
                filtrar(filtro);
            }
        };
        filtrar(chips[0].tipo);
        ids.forEach(pintar);
        actualizar();
    };

    // --- 4. Plan -------------------------------------------------------------------
    Planificador.prototype.duracionTexto = function (min) {
        return min >= 60 ? fmt(this.t.hoursMinutes, Math.floor(min / 60), min % 60) : fmt(this.t.minutes, min);
    };

    Planificador.prototype.distanciaTexto = function (m) {
        return m >= 1000 ? (m / 1000).toFixed(1).replace('.', ',') + ' km' : m + ' m';
    };

    Planificador.prototype.pasoPlan = function (cuerpo) {
        var self = this;
        var t = this.t;
        var s = this.estado;
        var cargando = this.estadoTexto(cuerpo, t.building);
        var desdeEnlace = this.desdeEnlace;
        fetch(this.cfg.plan, {
            method: 'POST',
            headers: {'Content-Type': 'application/json', Accept: 'application/json'},
            body: JSON.stringify({
                site: this.cfg.site, ids: s.elegidos, desde: s.desde, hasta: s.hasta, hora_inicio: s.hi,
                hora_fin: s.hf, modo: s.modo, ritmo: s.ritmo, almuerzo: s.almuerzo
            })
        }).then(function (r) {
            return r.json().then(function (d) {
                if (!r.ok) {
                    throw new Error(d.error || r.status);
                }
                return d;
            });
        }).then(function (plan) {
            cargando.remove();
            avisar('plan', {desdeEnlace: desdeEnlace, dias: plan.dias.length,
                ids: [].concat.apply([], plan.dias.map(function (d) { return d.paradas.map(function (p) { return p.id; }); }))});
            self.dibujarPlan(cuerpo, plan);
        }).catch(function (e) {
            cargando.textContent = e && e.message && !/^\d+$/.test(e.message) ? e.message : t.loadError;
            cargando.classList.add('error');
            cuerpo.appendChild(cargando);
            cuerpo.appendChild(el('div', {class: 'planificador-acciones'}, [self.volver(3, t.changePlaces)]));
        });
    };

    Planificador.prototype.acciones = function () {
        var t = this.t;
        var aviso = el('span', {class: 'planificador-copiado', role: 'status'});
        return el('div', {class: 'planificador-acciones planificador-no-imprimir'}, [
            this.volver(3, t.changePlaces),
            this.volver(2, t.changeDates),
            el('button', {type: 'button', class: 'planificador-boton secundario', onclick: function () {
                avisar('compartir');
                var listo = function () { aviso.textContent = t.copied; };
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(location.href).then(listo, function () { prompt('', location.href); });
                } else {
                    prompt('', location.href);
                }
            }}, [icono('share-2'), t.share]),
            el('button', {type: 'button', class: 'planificador-boton secundario', onclick: function () { avisar('imprimir'); window.print(); }},
                [icono('printer'), t.print]),
            aviso
        ]);
    };

    Planificador.prototype.dibujarPlan = function (cuerpo, plan) {
        var self = this;
        var t = this.t;
        var modo = this.estado.modo;
        var modoTexto = t[modo].toLowerCase();
        var modoIcono = {pie: 'footprints', auto: 'car', bici: 'bike'}[modo];
        cuerpo.appendChild(this.acciones());
        if (plan.tiempos_estimados) {
            cuerpo.appendChild(el('p', {class: 'planificador-nota', text: t.estimated}));
        }
        plan.dias.forEach(function (dia, n) {
            var color = COLORES[n % COLORES.length];
            var seccion = el('section', {class: 'planificador-dia', style: '--planificador-color:' + color}, [
                el('header', {}, [
                    el('p', {class: 'planificador-dia-n', text: fmt(t.day, n + 1)}),
                    el('h3', {text: dia.etiqueta}),
                    dia.paradas.length ? el('p', {class: 'planificador-nota', text: fmt(t.ends, dia.fin)}) : null
                ])
            ]);
            cuerpo.appendChild(seccion);
            if (!dia.paradas.length) {
                seccion.appendChild(el('p', {class: 'planificador-nota', text: t.freeDay}));
                return;
            }
            var lista = el('ol', {class: 'planificador-agenda'});
            var almuerzoPuesto = false;
            var ponerAlmuerzo = function () {
                lista.appendChild(el('li', {class: 'planificador-almuerzo'}, [
                    el('span', {class: 'planificador-hora', text: dia.almuerzo.inicio}),
                    el('span', {class: 'planificador-num'}, [icono('utensils', 15)]),
                    el('p', {text: t.lunchItem + ', ' + dia.almuerzo.inicio + '–' + dia.almuerzo.fin})
                ]));
                almuerzoPuesto = true;
            };
            dia.paradas.forEach(function (p, i) {
                if (dia.almuerzo && !almuerzoPuesto && dia.almuerzo.inicio_min < p.inicio_min) {
                    ponerAlmuerzo();
                }
                var detalles = [];
                if (p.traslado_min !== null) {
                    detalles.push(el('p', {class: 'planificador-traslado'}, [icono(modoIcono, 15),
                        (p.traslado_m || 0) < 60 ? t.nextDoor
                            : fmt(t.travel, self.duracionTexto(p.traslado_min), modoTexto, self.distanciaTexto(p.traslado_m))]));
                }
                if (p.espera_min > 0 && p.traslado_min !== null) {
                    detalles.push(el('p', {class: 'planificador-traslado'}, [icono('clock', 15), fmt(t.wait, p.inicio, p.espera_min)]));
                }
                lista.appendChild(el('li', {class: 'planificador-visita'}, detalles.concat([
                    el('span', {class: 'planificador-hora', text: p.inicio}),
                    el('span', {class: 'planificador-num', text: String(i + 1), 'aria-hidden': 'true'}),
                    el('div', {class: 'planificador-visita-texto'}, [
                        el('a', {href: p.url, target: '_blank', rel: 'noopener', text: p.titulo}),
                        el('p', {text: p.tipo + ', ' + p.inicio + '–' + p.fin}),
                        el('p', {text: fmt(t.open, p.horario_texto)})
                    ]),
                    el('div', {class: 'planificador-visita-foto'}, [self.imagen(p.imagen, p.tipo)])
                ])));
            });
            if (dia.almuerzo && !almuerzoPuesto) {
                ponerAlmuerzo();
            }
            var mapaEl = el('div', {class: 'planificador-mapa', role: 'region', 'aria-label': t.dayMap + ': ' + dia.etiqueta});
            seccion.appendChild(el('div', {class: 'planificador-dia-cuerpo'}, [
                lista,
                el('div', {class: 'planificador-dia-mapa'}, [
                    mapaEl,
                    dia.ruteo === 'unavailable' ? el('p', {class: 'planificador-nota', text: t.noRouting}) : null
                ])
            ]));
            self.mapaDelDia(mapaEl, dia, color);
        });

        if (plan.sin_programar.length) {
            cuerpo.appendChild(el('section', {class: 'planificador-fuera'}, [
                el('h3', {text: t.notIncluded}),
                el('ul', {}, plan.sin_programar.map(function (x) {
                    return el('li', {}, [el('strong', {text: (x.titulo || '#' + x.id) + ': '}), x.motivo]);
                }))
            ]));
        }
    };

    Planificador.prototype.mapaDelDia = function (elemento, dia, color) {
        var mapa = L.map(elemento, {scrollWheelZoom: false});
        this.mapas.push(mapa);
        teselas(mapa);
        var limites = [];
        dia.paradas.forEach(function (p, i) {
            limites.push([p.lat, p.lng]);
            L.marker([p.lat, p.lng], {
                title: (i + 1) + '. ' + p.titulo,
                alt: (i + 1) + '. ' + p.titulo,
                icon: L.divIcon({className: 'itinerario-marcador', html: '<span>' + (i + 1) + '</span>',
                    iconSize: [30, 30], iconAnchor: [15, 15]})
            }).bindTooltip(p.inicio + ' ' + p.titulo).addTo(mapa);
        });
        // Solo el recorrido por calles; sin él no se dibuja una recta
        if (dia.geometria && dia.geometria.length > 1) {
            var linea = dia.geometria.map(function (c) { return [c[1], c[0]]; });
            L.polyline(linea, {color: color, weight: 5, opacity: 0.85, interactive: false}).addTo(mapa);
            limites = limites.concat(linea);
        }
        mapa.fitBounds(limites, {padding: [30, 30], maxZoom: 16});
        mapa.once('focus click', function () { mapa.scrollWheelZoom.enable(); });
    };

    function iniciar() {
        document.querySelectorAll('.planificador-app[data-config]').forEach(function (raiz) {
            new Planificador(raiz);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
})();
