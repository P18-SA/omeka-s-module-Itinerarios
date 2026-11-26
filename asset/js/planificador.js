/*
 * «Armá tu viaje»: interfaz del planificador del módulo Itinerarios.
 *
 *   1. Intereses: categorías (tipo de recurso) con lugares disponibles.
 *   2. Disponibilidad: fechas, horario de cada día, cómo se mueve, ritmo, almuerzo.
 *   3. Lugares: solo los que abren en esa disponibilidad; el visitante elige.
 *   4. Plan: lo arma el servidor (Planificador\Motor) día por día, con horas y el
 *      recorrido por calles en el mapa.
 *
 * El estado va en el fragmento de la URL (#plan=...), así el plan se puede compartir
 * o volver a abrir; al abrirlo se vuelve a calcular con los horarios del momento.
 */
(function () {
    'use strict';

    var COLORES = ['#0a677c', '#c4141a', '#7a4fa3', '#2f7d32', '#b35c00', '#1f4e9c', '#8a6d00'];

    function el(tag, attrs, hijos) {
        var e = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) {
            if (k === 'text') {
                e.textContent = attrs[k];
            } else if (k === 'class') {
                e.className = attrs[k];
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

    function Planificador(raiz) {
        this.raiz = raiz;
        this.cfg = JSON.parse(raiz.getAttribute('data-config'));
        this.t = this.cfg.textos;
        this.estado = {
            paso: 1, categorias: [], desde: this.cfg.hoy, hasta: this.cfg.hoy,
            hi: '09:00', hf: '19:00', modo: 'pie', ritmo: 'moderado', almuerzo: true, elegidos: []
        };
        this.leerHash();
        this.mapas = [];
        this.mostrar();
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
        var titulo = this.raiz.querySelector('h3');
        if (titulo) {
            titulo.setAttribute('tabindex', '-1');
            titulo.focus();
        }
    };

    Planificador.prototype.mostrar = function () {
        this.mapas.forEach(function (m) { m.remove(); });
        this.mapas = [];
        this.raiz.innerHTML = '';
        this.raiz.appendChild(this.pasos());
        var cuerpo = el('div', {class: 'planificador-paso'});
        this.raiz.appendChild(cuerpo);
        [null, this.pasoIntereses, this.pasoDisponibilidad, this.pasoLugares, this.pasoPlan][this.estado.paso].call(this, cuerpo);
    };

    Planificador.prototype.pasos = function () {
        var t = this.t;
        var nombres = [t.stepInterests, t.stepAvailability, t.stepPlaces, t.stepPlan];
        var paso = this.estado.paso;
        return el('ol', {class: 'planificador-pasos', 'aria-label': t.stepsLabel}, nombres.map(function (n, i) {
            return el('li', {
                class: i + 1 < paso ? 'hecho' : (i + 1 === paso ? 'actual' : ''),
                'aria-current': i + 1 === paso ? 'step' : null
            }, [el('span', {class: 'planificador-pasos-num', text: String(i + 1)}), n]);
        }));
    };

    Planificador.prototype.estadoTexto = function (cuerpo, texto, clase) {
        var p = el('p', {class: 'planificador-estado ' + (clase || ''), role: 'status', text: texto});
        cuerpo.appendChild(p);
        return p;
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
        cuerpo.appendChild(el('h3', {text: t.stepInterests}));
        cuerpo.appendChild(el('p', {text: t.chooseCategories}));
        var cargando = this.estadoTexto(cuerpo, t.loading);
        this.pedirLugares(false).then(function (d) {
            cargando.remove();
            if (!d.categorias.length) {
                self.estadoTexto(cuerpo, t.noPlaces);
                return;
            }
            var tipos = d.categorias.map(function (c) { return c.tipo; });
            self.estado.categorias = self.estado.categorias.filter(function (c) { return tipos.indexOf(c) >= 0; });
            var lista = el('ul', {class: 'planificador-chips'});
            d.categorias.forEach(function (c) {
                var elegido = self.estado.categorias.indexOf(c.tipo) >= 0;
                var boton = el('button', {
                    type: 'button', class: 'planificador-chip', 'aria-pressed': elegido ? 'true' : 'false',
                    onclick: function () {
                        var i = self.estado.categorias.indexOf(c.tipo);
                        if (i >= 0) {
                            self.estado.categorias.splice(i, 1);
                        } else {
                            self.estado.categorias.push(c.tipo);
                        }
                        boton.setAttribute('aria-pressed', i >= 0 ? 'false' : 'true');
                        siguiente.disabled = !self.estado.categorias.length;
                    }
                }, [c.tipo + ' ', el('span', {class: 'planificador-chip-n', text: '(' + c.cantidad + ')'})]);
                lista.appendChild(el('li', {}, [boton]));
            });
            cuerpo.appendChild(lista);
            var siguiente = el('button', {type: 'button', class: 'planificador-boton', text: t.next,
                onclick: function () { self.ir(2); }});
            siguiente.disabled = !self.estado.categorias.length;
            cuerpo.appendChild(el('div', {class: 'planificador-acciones'}, [siguiente]));
        }).catch(function () {
            cargando.textContent = t.loadError;
            cargando.classList.add('error');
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
        cuerpo.appendChild(el('h3', {text: t.stepAvailability}));
        var form = el('form', {class: 'planificador-form', novalidate: true});
        var campo = function (etiqueta, input) {
            return el('label', {class: 'planificador-campo'}, [el('span', {text: etiqueta}), input]);
        };
        var desde = el('input', {type: 'date', value: s.desde, min: this.cfg.hoy, required: true});
        var hasta = el('input', {type: 'date', value: s.hasta, min: s.desde, required: true});
        desde.addEventListener('change', function () {
            hasta.min = desde.value;
            if (hasta.value < desde.value) {
                hasta.value = desde.value;
            }
        });
        var hi = el('input', {type: 'time', value: s.hi, step: 900, required: true});
        var hf = el('input', {type: 'time', value: s.hf, step: 900, required: true});
        form.appendChild(el('div', {class: 'planificador-fila'}, [campo(t.arrival, desde), campo(t.departure, hasta)]));
        form.appendChild(el('fieldset', {class: 'planificador-fila'}, [el('legend', {text: t.dailyHours}),
            campo(t.from, hi), campo(t.to, hf)]));

        var radios = function (nombre, leyenda, opciones, valor, ayuda) {
            var fs = el('fieldset', {class: 'planificador-opciones'}, [el('legend', {text: leyenda})]);
            opciones.forEach(function (o) {
                fs.appendChild(el('label', {}, [
                    el('input', {type: 'radio', name: nombre, value: o, checked: o === valor}), ' ' + t[o]
                ]));
            });
            if (ayuda) {
                fs.appendChild(el('p', {class: 'planificador-ayuda', text: ayuda}));
            }
            return fs;
        };
        form.appendChild(radios('modo', t.mode, ['pie', 'auto', 'bici'], s.modo));
        form.appendChild(radios('ritmo', t.pace, ['relajado', 'moderado', 'intenso'], s.ritmo, t.paceHelp));
        var almuerzo = el('input', {type: 'checkbox', checked: s.almuerzo});
        form.appendChild(el('label', {class: 'planificador-check'}, [almuerzo, ' ' + t.lunch]));
        var error = el('p', {class: 'planificador-estado error', role: 'alert', hidden: true});
        form.appendChild(error);

        form.appendChild(el('div', {class: 'planificador-acciones'}, [
            el('button', {type: 'button', class: 'planificador-boton secundario', text: t.back,
                onclick: function () { self.ir(1); }}),
            el('button', {type: 'submit', class: 'planificador-boton', text: t.seePlaces})
        ]));
        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            var dias = (new Date(hasta.value) - new Date(desde.value)) / 86400000 + 1;
            var minutos = function (v) { var p = v.split(':'); return p[0] * 60 + +p[1]; };
            if (!desde.value || !hasta.value || dias < 1 || dias > 7 || !hi.value || !hf.value
                || minutos(hf.value) - minutos(hi.value) < 120) {
                error.textContent = t.invalidDates;
                error.hidden = false;
                return;
            }
            s.desde = desde.value; s.hasta = hasta.value; s.hi = hi.value; s.hf = hf.value;
            s.modo = form.querySelector('input[name=modo]:checked').value;
            s.ritmo = form.querySelector('input[name=ritmo]:checked').value;
            s.almuerzo = almuerzo.checked;
            self.ir(3);
        });
        cuerpo.appendChild(form);
    };

    // --- 3. Lugares ----------------------------------------------------------------
    Planificador.prototype.diaCorto = function (fecha) {
        var d = new Date(fecha + 'T12:00:00');
        return this.t.weekdays[(d.getDay() + 6) % 7] + ' ' + d.getDate();
    };

    Planificador.prototype.pasoLugares = function (cuerpo) {
        var self = this;
        var t = this.t;
        var s = this.estado;
        cuerpo.appendChild(el('h3', {text: t.stepPlaces}));
        var cargando = this.estadoTexto(cuerpo, t.loading);
        this.pedirLugares(true).then(function (d) {
            cargando.remove();
            var lugares = d.lugares.filter(function (l) { return s.categorias.indexOf(l.tipo) >= 0; });
            var ids = lugares.map(function (l) { return l.id; });
            s.elegidos = s.elegidos.filter(function (id) { return ids.indexOf(id) >= 0; });
            self.guardarHash();
            if (d.no_disponibles) {
                cuerpo.appendChild(el('p', {class: 'planificador-nota', text: fmt(t.hidden, d.no_disponibles)}));
            }
            if (!lugares.length) {
                cuerpo.appendChild(el('p', {class: 'planificador-estado', text: t.none}));
                cuerpo.appendChild(el('div', {class: 'planificador-acciones'}, [
                    el('button', {type: 'button', class: 'planificador-boton secundario', text: t.back,
                        onclick: function () { self.ir(2); }})
                ]));
                return;
            }

            var mapaEl = el('div', {class: 'planificador-mapa', role: 'region', 'aria-label': t.placesMap});
            var lista = el('ul', {class: 'planificador-lugares'});
            cuerpo.appendChild(el('div', {class: 'planificador-seleccion'}, [lista, mapaEl]));

            var contador = el('p', {class: 'planificador-contador', 'aria-live': 'polite'});
            var armar = el('button', {type: 'button', class: 'planificador-boton', text: t.buildPlan,
                onclick: function () {
                    if (!s.elegidos.length) {
                        contador.textContent = t.chooseOne;
                        return;
                    }
                    self.ir(4);
                }});
            var actualizar = function () {
                contador.textContent = fmt(t.chosen, s.elegidos.length);
                armar.disabled = !s.elegidos.length;
                self.guardarHash();
            };
            cuerpo.appendChild(el('div', {class: 'planificador-barra'}, [
                el('button', {type: 'button', class: 'planificador-boton secundario', text: t.back,
                    onclick: function () { self.ir(2); }}),
                contador, armar
            ]));

            var mapa = L.map(mapaEl, {scrollWheelZoom: false});
            self.mapas.push(mapa);
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
            }).addTo(mapa);
            var marcadores = {};
            var botones = {};
            var alternar = function (id) {
                var i = s.elegidos.indexOf(id);
                if (i >= 0) {
                    s.elegidos.splice(i, 1);
                } else {
                    s.elegidos.push(id);
                }
                var elegido = i < 0;
                botones[id].setAttribute('aria-pressed', elegido ? 'true' : 'false');
                botones[id].textContent = elegido ? t.remove : t.add;
                botones[id].closest('li').classList.toggle('elegido', elegido);
                marcadores[id].getElement() && marcadores[id].getElement().classList.toggle('elegido', elegido);
                actualizar();
            };

            lugares.forEach(function (l) {
                var elegido = s.elegidos.indexOf(l.id) >= 0;
                var boton = el('button', {type: 'button', class: 'planificador-boton chico',
                    'aria-pressed': elegido ? 'true' : 'false', text: elegido ? t.remove : t.add,
                    onclick: function () { alternar(l.id); }});
                botones[l.id] = boton;
                lista.appendChild(el('li', {class: 'planificador-lugar' + (elegido ? ' elegido' : '')}, [
                    l.imagen ? el('img', {src: l.imagen, alt: '', loading: 'lazy'}) : el('span', {class: 'planificador-sin-imagen'}),
                    el('div', {class: 'planificador-lugar-texto'}, [
                        el('p', {class: 'planificador-tipo', text: l.tipo + (l.localidad ? ' · ' + l.localidad : '')}),
                        el('h4', {}, [el('a', {href: l.url, target: '_blank', rel: 'noopener', text: l.titulo})]),
                        l.resumen ? el('p', {text: l.resumen}) : null,
                        el('p', {class: 'planificador-horario', text: fmt(t.open, l.horario_texto)}),
                        el('p', {class: 'planificador-horario', text: fmt(t.available,
                            l.dias_posibles.map(function (f) { return self.diaCorto(f); }).join(', '))}),
                        el('p', {class: 'planificador-horario', text: fmt(t.visit, l.duracion)}),
                        boton
                    ])
                ]));
                marcadores[l.id] = L.marker([l.lat, l.lng], {
                    title: l.titulo, alt: l.titulo,
                    icon: L.divIcon({className: 'planificador-marcador' + (elegido ? ' elegido' : ''), iconSize: [18, 18]})
                }).bindTooltip(l.titulo).on('click', function () { alternar(l.id); }).addTo(mapa);
            });
            mapa.fitBounds(lugares.map(function (l) { return [l.lat, l.lng]; }), {padding: [30, 30], maxZoom: 15});
            actualizar();
        }).catch(function (e) {
            cargando.textContent = e && e.message && !/^\d+$/.test(e.message) ? e.message : t.loadError;
            cargando.classList.add('error');
        });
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
        cuerpo.appendChild(el('h3', {text: t.stepPlan}));
        var cargando = this.estadoTexto(cuerpo, t.building);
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
            self.dibujarPlan(cuerpo, plan);
        }).catch(function (e) {
            cargando.textContent = e && e.message && !/^\d+$/.test(e.message) ? e.message : t.loadError;
            cargando.classList.add('error');
            cuerpo.appendChild(el('div', {class: 'planificador-acciones'}, [
                el('button', {type: 'button', class: 'planificador-boton secundario', text: t.changePlaces,
                    onclick: function () { self.ir(3); }})
            ]));
        });
    };

    Planificador.prototype.dibujarPlan = function (cuerpo, plan) {
        var self = this;
        var t = this.t;
        var modoTexto = {pie: t.pie, auto: t.auto, bici: t.bici}[this.estado.modo].toLowerCase();
        if (plan.tiempos_estimados) {
            cuerpo.appendChild(el('p', {class: 'planificador-nota', text: t.estimated}));
        }
        plan.dias.forEach(function (dia, n) {
            var color = COLORES[n % COLORES.length];
            var seccion = el('section', {class: 'planificador-dia', style: '--planificador-color:' + color});
            seccion.appendChild(el('h4', {text: dia.etiqueta}));
            if (!dia.paradas.length) {
                seccion.appendChild(el('p', {class: 'planificador-nota', text: t.freeDay}));
                cuerpo.appendChild(seccion);
                return;
            }
            var lista = el('ol', {class: 'planificador-agenda'});
            var almuerzoPuesto = false;
            var ponerAlmuerzo = function () {
                lista.appendChild(el('li', {class: 'planificador-almuerzo'}, [
                    el('span', {class: 'planificador-hora', text: dia.almuerzo.inicio + '–' + dia.almuerzo.fin}),
                    el('span', {text: t.lunchItem})
                ]));
                almuerzoPuesto = true;
            };
            dia.paradas.forEach(function (p, i) {
                if (dia.almuerzo && !almuerzoPuesto && dia.almuerzo.inicio_min < p.inicio_min) {
                    ponerAlmuerzo();
                }
                var detalles = [];
                if (p.traslado_min !== null) {
                    detalles.push(el('p', {class: 'planificador-traslado', text: (p.traslado_m || 0) < 60 ? t.nextDoor
                        : fmt(t.travel, self.duracionTexto(p.traslado_min), modoTexto, self.distanciaTexto(p.traslado_m))}));
                }
                if (p.espera_min > 0 && p.traslado_min !== null) {
                    detalles.push(el('p', {class: 'planificador-espera', text: fmt(t.wait, p.inicio, p.espera_min)}));
                }
                lista.appendChild(el('li', {class: 'planificador-visita'}, detalles.concat([
                    el('span', {class: 'planificador-hora', text: p.inicio + '–' + p.fin}),
                    el('span', {class: 'planificador-num', text: String(i + 1), 'aria-hidden': 'true'}),
                    el('div', {}, [
                        el('a', {href: p.url, target: '_blank', rel: 'noopener', text: p.titulo}),
                        el('p', {class: 'planificador-tipo', text: p.tipo + ' · ' + fmt(t.open, p.horario_texto)})
                    ])
                ])));
            });
            if (dia.almuerzo && !almuerzoPuesto) {
                ponerAlmuerzo();
            }
            seccion.appendChild(lista);
            seccion.appendChild(el('p', {class: 'planificador-nota', text: fmt(t.ends, dia.fin)}));
            var mapaEl = el('div', {class: 'planificador-mapa', role: 'region', 'aria-label': t.dayMap + ': ' + dia.etiqueta});
            seccion.appendChild(mapaEl);
            if (dia.ruteo === 'unavailable') {
                seccion.appendChild(el('p', {class: 'planificador-nota', text: t.noRouting}));
            }
            cuerpo.appendChild(seccion);
            self.mapaDelDia(mapaEl, dia, color);
        });

        if (plan.sin_programar.length) {
            var fuera = el('section', {class: 'planificador-fuera'}, [el('h4', {text: t.notIncluded})]);
            var ul = el('ul');
            plan.sin_programar.forEach(function (x) {
                ul.appendChild(el('li', {}, [el('strong', {text: (x.titulo || '#' + x.id) + ': '}), x.motivo]));
            });
            fuera.appendChild(ul);
            cuerpo.appendChild(fuera);
        }

        var aviso = el('span', {class: 'planificador-copiado', role: 'status'});
        cuerpo.appendChild(el('div', {class: 'planificador-acciones planificador-no-imprimir'}, [
            el('button', {type: 'button', class: 'planificador-boton secundario', text: t.changePlaces,
                onclick: function () { self.ir(3); }}),
            el('button', {type: 'button', class: 'planificador-boton secundario', text: t.changeDates,
                onclick: function () { self.ir(2); }}),
            el('button', {type: 'button', class: 'planificador-boton secundario', text: t.share,
                onclick: function () {
                    var listo = function () { aviso.textContent = t.copied; };
                    if (navigator.clipboard) {
                        navigator.clipboard.writeText(location.href).then(listo, function () { prompt('', location.href); });
                    } else {
                        prompt('', location.href);
                    }
                }}),
            el('button', {type: 'button', class: 'planificador-boton secundario', text: t.print,
                onclick: function () { window.print(); }}),
            aviso
        ]));
    };

    Planificador.prototype.mapaDelDia = function (elemento, dia, color) {
        var mapa = L.map(elemento, {scrollWheelZoom: false});
        this.mapas.push(mapa);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
        }).addTo(mapa);
        var limites = [];
        dia.paradas.forEach(function (p, i) {
            limites.push([p.lat, p.lng]);
            L.marker([p.lat, p.lng], {
                title: (i + 1) + '. ' + p.titulo, alt: (i + 1) + '. ' + p.titulo,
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
            raiz.innerHTML = '';
            new Planificador(raiz);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
})();
