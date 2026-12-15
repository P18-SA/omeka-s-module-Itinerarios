*Esta herramienta digital se postula al catálogo de herramientas del **Banco Interamericano de Desarrollo**. Más información sobre la iniciativa: [https://knowledge.iadb.org/es/codigo-para-el-desarrollo](https://knowledge.iadb.org/es/codigo-para-el-desarrollo)*

<h1 align="center">Itinerarios para Omeka S</h1>

<p align="center">Módulo de Omeka S para armar recorridos georreferenciados con paradas ordenadas.</p>

> **Versión estable 1.0.0** (diciembre de 2026), en uso en el sitio de Florida Abierta.

![Recorrido de un itinerario en el sitio público: paradas numeradas sobre las calles](docs/capturas/sitio-itinerario.jpg)

## English summary

*Itinerarios* is an Omeka S module for georeferenced routes: ordered stops linked to existing items with a location (Mapping module). It adds an admin editor with a live route preview, street-following routes from a self-hosted OSRM server (OpenStreetMap data, no commercial API keys), page blocks for a single route, a list of routes and a layered map, a trip planner that only suggests places open on the visitor's days and hours, and a GeoJSON (RFC 7946) export of each route. Requires Omeka S 4.2 and Mapping 2.3. GPL-3.0. Developed by Súbito Red Desarrollos for the Florida Abierta pilot (Intendencia de Florida, Uruguay). The rest of this document is in Spanish.

## Tabla de contenidos

- [Badges](#badges)
- [English summary](#english-summary)
- [Descripción y contexto](#descripción-y-contexto)
- [Guía de usuario](#guía-de-usuario)
- [Modelo de datos y API](#modelo-de-datos-y-api)
- [Decisiones de arquitectura](#decisiones-de-arquitectura)
- [Guía de instalación](#guía-de-instalación)
- [Cómo contribuir](#cómo-contribuir)
- [Código de conducta](#código-de-conducta)
- [Autor/es](#autores)
- [Información adicional](#información-adicional)
- [Licencia](#licencia)

## Badges

![licencia](https://img.shields.io/badge/licencia-GPL--3.0-blue) ![omeka](https://img.shields.io/badge/Omeka%20S-4.2-orange) ![versión](https://img.shields.io/badge/versión-1.0.0-green)

El badge de SonarCloud que pide la iniciativa Código para el Desarrollo se agrega cuando el repositorio tenga código.

## Descripción y contexto

### Problema que resuelve

Omeka S permite publicar fichas con un punto en el mapa (módulo [Mapping](https://omeka.org/s/modules/Mapping/)), pero no tiene una forma de **encadenarlas en un recorrido**: una secuencia ordenada de paradas que un visitante puede seguir.

### Qué agrega

Este módulo agrega:

- **Itinerarios** compuestos por paradas ordenadas, cada una enlazada a una ficha existente con su ubicación.
- Un **editor en el panel de administración** para crear itinerarios y reordenar sus paradas.
- **Recorridos por calles:** la línea del mapa sigue las calles, como un GPS, con un servidor de ruteo propio ([OSRM](https://project-osrm.org/)) y datos de OpenStreetMap.
- Un **bloque de página** que muestra un recorrido en un mapa de OpenStreetMap, con las paradas numeradas, y otro que **lista todos los itinerarios** del sitio. La ficha pública de cada itinerario muestra su mapa.
- **«Armá tu viaje»:** un planificador para visitantes. Eligen qué les interesa y cuándo vienen, eligen entre los lugares abiertos en esos días y horas, y reciben un plan día por día con horarios y el recorrido por calles.
- **Exportación en GeoJSON** de cada itinerario, para reutilizarlo en otras herramientas.

Se construye **sobre** el módulo Mapping, no lo reemplaza, y no usa servicios con clave de API comercial.

Nace del piloto **Florida Abierta** (Intendencia de Florida, Uruguay), dentro de la convocatoria CIIAR, para publicar los itinerarios del patrimonio del departamento. Está pensado para reutilizarse en cualquier instalación de Omeka S.

## Guía de usuario

| Panel: editor con vista previa del recorrido | Sitio: planificador «Armá tu viaje» | Sitio: mapa por capas |
|---|---|---|
| ![Editor de un itinerario en el panel, con las paradas ordenadas y el mapa del recorrido](docs/capturas/panel-editor-recorrido.jpg) | ![Primer paso del planificador: elegir categorías de interés](docs/capturas/sitio-planificador.jpg) | ![Mapa con capas por tipo de ficha](docs/capturas/sitio-mapa-capas.jpg) |

Las capturas son del sitio de Florida Abierta con datos de prueba.

### Crear un itinerario (panel de administración)

1. En el panel de Omeka S, ir a **Elementos → Agregar** y elegir la plantilla **Itinerario**.
2. Completar título y descripción. Si se conocen, cargar también distancia, duración y modo de recorrido. La imagen se agrega como medio del ítem, y la visibilidad pública o privada es la de cualquier ítem.
3. **Agregar las paradas.** En el campo **Paradas**, el botón «Elemento» abre la lista de ítems.
   - Desde ese campo, la lista muestra **solo los ítems con ubicación en Mapping** y lo avisa arriba.
4. **Ordenarlas** arrastrando los valores: ese orden es el del recorrido.
5. **Nota de una parada,** por ejemplo «Punto de partida, frente a la Jefatura»: con el botón de anotación del valor, en la propiedad *Stop note*.
6. **Vista previa del recorrido.** Debajo del campo, el mapa se actualiza solo al agregar, quitar o reordenar paradas, antes de guardar. En la ficha del itinerario guardado se ve el mismo mapa y el enlace de descarga.

**Permisos:** los de Omeka. Un usuario *Author* crea y edita sus propios itinerarios; un *Editor*, todos.

### Mostrarlo en el sitio (bloque de página)

1. En la página del sitio, agregar el bloque **Itinerario**.
2. Elegir el itinerario, el alto del mapa y si se muestra la lista de paradas.
3. El bloque muestra:
   - un mapa de OpenStreetMap, que no pide claves de API, con las paradas numeradas y la línea del recorrido;
   - los datos del recorrido;
   - la lista de paradas con enlace a cada ficha y la distancia desde la anterior;
   - el enlace de descarga GeoJSON.
4. **En celulares,** el mapa ocupa el ancho de la pantalla y la rueda del mouse no lo mueve hasta tocarlo, para no atrapar el scroll de la página.
5. **Personalizar el color:** el tema lo cambia con la variable CSS `--itinerario-color`.

### Sección de itinerarios en el sitio

- **Bloque «Lista de itinerarios».** Tarjetas con todos los itinerarios del sitio: imagen (la del itinerario o la de su primera parada), descripción, cantidad de paradas, largo por calles y modo de recorrido.
- **Ficha pública del itinerario.** Al abrir una tarjeta, la ficha del ítem muestra el mapa con el recorrido por calles, las paradas numeradas y, en cada una, la distancia y el tiempo desde la anterior.
- **El recorrido sigue las calles** con el perfil que corresponde al campo *Modo de recorrido*: «A pie» (y bicicleta) usa la red peatonal; «En auto», la de autos, respetando el sentido de las calles. Si el servidor de ruteo no responde, el mapa muestra solo las paradas y lo avisa: **nunca dibuja una recta que cruce las manzanas**.

### Mapa por capas

El bloque **Mapa por capas** muestra todas las fichas del sitio que tienen ubicación, con una capa por colección (por ejemplo Patrimonio, Alojamientos, Agenda y Visitas guiadas), cada una con su color.

- Arriba del mapa, una casilla por capa, con su cantidad de fichas, para mostrarla u ocultarla (también con teclado).
- Cada marcador abre la ficha.
- Debajo, la lista de los lugares por capa, para quien no usa el mapa.

Existe porque el bloque «Map by groups» de Mapping necesita MySQL 8.0.24+ o MariaDB 11.7+; este funciona con cualquier base que soporte Omeka.

### Planificador «Armá tu viaje»

Se agrega con el bloque **Planificador de viaje** en una página del sitio. Para el visitante son cuatro pasos:

1. **Intereses.** Las categorías son los valores de `dcterms:type` (tipo de recurso) de los lugares que el planificador puede usar, con la cantidad de cada una.
2. **¿Cuándo venís?** Fechas (hasta 7 días), horario para visitas de cada día, cómo se mueve (a pie, en auto, en bicicleta), ritmo (hasta 4, 6 u 8 visitas por día) y si deja una hora para almorzar.
3. **Elegí lugares.** Se muestran **solo los lugares que abren en esa disponibilidad**, con su horario, los días en que se pueden visitar y la duración de la visita, en lista y en el mapa. El resto no se recomienda, y se dice cuántos quedaron afuera.
4. **Tu plan.** Día por día:
   - la hora de cada visita;
   - el traslado por calle desde la anterior y las esperas si un lugar todavía no abrió;
   - el almuerzo;
   - un mapa con el recorrido del día.

   Lo que no entra queda en «Lo que no entró en el plan» con el motivo, por ejemplo: «Está cerrado los días que elegiste», «Queda a más de una hora a pie: probá con En auto» o «No entra en el tiempo disponible». El plan se puede compartir con un enlace o imprimir.

**Reglas que el plan nunca rompe** (están probadas: ver *Pruebas del planificador*):

- Ninguna visita cae con el lugar cerrado, ni empieza abierta y termina cerrada.
- Ninguna visita cae fuera del horario que eligió el visitante.
- Entre dos visitas siempre está el tiempo de traslado por calle (matriz de tiempos de OSRM).
- Las visitas no se superponen con el almuerzo, que va entre las 12:00 y las 14:30.
- Ningún lugar se repite, y no se pasa del máximo de visitas por día del ritmo elegido.
- Al final, una verificación independiente vuelve a revisar cada visita contra el horario del lugar.

**Qué lugares usa el planificador.** Los ítems del sitio que cumplen todo esto:

| Requisito | Campo |
|---|---|
| Ubicación en el mapa | Punto de Mapping |
| Tipo de recurso | `dcterms:type`. *Alojamiento* y *Camping* no son lugares para visitar y quedan afuera |
| Horario que se pueda interpretar | `schema:openingHours` (ver formato abajo). **Sin horario, el lugar no se recomienda**, salvo los tipos al aire libre (*Parque o espacio público*, *Espacio natural*), que se planifican con luz de día: desde media hora después de la salida del sol hasta media hora antes de la puesta, calculadas para cada fecha en Florida |
| Duración de la visita (opcional) | `fa:duracionVisita`, en minutos. Si falta, una por tipo: museo 75, patrimonio religioso 30, histórico 40, parque 45, espacio natural 90 |

**Formato del horario.** Uno o varios renglones (o separados por `;`). Si un renglón no se entiende, el lugar no se usa.

```
Lu-Vi 09:00-17:00; Sa 10:00-14:00         formato del modelo de datos
Lu,Mi,Vi 9:00-12:00,15:00-19:00           varias franjas
Mo-Fr 09:00-17:00                         schema.org (inglés)
Lunes a viernes de 9 a 12 y de 14 a 18    texto en español
Martes a domingo 10-18                    también: Todos los días de 8 a 20, Fines de semana 10 a 19 hs
Vi-Sa 20:00-02:00                         cruza la medianoche
Lunes cerrado                             explícito (sin renglón para un día, también es cerrado)
```

### Ubicación del visitante

Cuando el **Mapa por capas** o el mapa del planificador quedan a la vista, el navegador le pregunta al visitante si quiere compartir su ubicación. Si acepta, el mapa marca «Tu ubicación» y se acerca si está entre los lugares; si no, todo sigue igual. Se pregunta una vez por sesión y hace falta HTTPS (o `localhost`). El módulo no guarda ni envía la ubicación.

### Medir el uso desde otro módulo

El módulo no tiene estadísticas propias, pero avisa lo que pasa con eventos de `document`, para que otro módulo o el tema los escuche:

| Evento | `detail` |
|---|---|
| `itinerarios:paso` | `paso` (1 a 4), `desdeEnlace` (plan compartido o página recargada) |
| `itinerarios:categorias` | `categorias` elegidas |
| `itinerarios:disponibilidad` | `modo`, `ritmo`, `dias`, `anticipacion` (días hasta el viaje) |
| `itinerarios:favorito` | `id` del ítem, `elegido` (agregado o sacado del viaje) |
| `itinerarios:plan` | `ids` de los lugares del plan, `dias`, `desdeEnlace` |
| `itinerarios:compartir`, `itinerarios:imprimir` | |
| `itinerarios:marcador` | `id` del ítem cuyo marcador se abrió en un mapa |
| `itinerarios:ubicacion-pedida` | `elemento` del mapa, justo antes de preguntar |
| `itinerarios:ubicacion` | `estado` (`permitida` o `denegada`), `lat`, `lng` |

### Descargar el recorrido en GeoJSON

`GET /itinerarios/{id}/geojson`, con `?site=slug` si las URL de las fichas tienen que ser las de un sitio. Devuelve:

- Un `FeatureCollection` válido según RFC 7946.
- Un `LineString` con el **recorrido por calles**. Solo se incluye si hay al menos dos paradas con ubicación y el ruteo respondió; nunca es una recta entre paradas.
- Un `Point` por parada, con orden, título, URL de la ficha, nota, y distancia y tiempo por calle desde la anterior.
- El `bbox`.

**Solo se exportan itinerarios públicos y paradas públicas,** aunque quien lo pida haya iniciado sesión. La API REST agrega el enlace en `o-module-itinerarios:geojson`.

## Modelo de datos y API

Al instalarse, el módulo agrega a Omeka:

- **El vocabulario `itinerario`**, en [`data/vocabularies/itinerario.ttl`](data/vocabularies/itinerario.ttl):

  | Término | Para qué |
  |---|---|
  | `itinerario:Itinerary` (clase) | Marca un ítem como itinerario |
  | `itinerario:stop` | Cada parada: enlace a un ítem. El orden de los valores es el orden del recorrido |
  | `itinerario:note` | Nota de una parada. Se usa como **anotación** del valor de `itinerario:stop` |
  | `itinerario:estimatedDistance` | Largo del recorrido en metros |
  | `itinerario:estimatedDuration` | Duración, en ISO 8601 (`PT1H30M`) o como texto |
  | `itinerario:travelMode` | A pie, en bicicleta, en auto… |

- **La plantilla de recurso «Itinerario»**, con las etiquetas en el idioma configurado en Omeka al momento de instalar.
  - Incluye español; el resto de los idiomas usa las etiquetas en inglés.
  - Si está el módulo NumericDataTypes, distancia y duración aceptan además sus tipos numéricos.

**Cómo se ve un itinerario en la API.**

- Un itinerario es un ítem más, así que se consulta con la API REST estándar:
  - `GET /api/items/{id}` devuelve sus paradas en `itinerario:stop`, cada una con su nota en `@annotation`.
  - Los itinerarios que pasan por una ficha se buscan con `GET /api/items?property[0][property]=itinerario:stop&property[0][type]=res&property[0][text]={id}`.
- Además, el módulo agrega a cada itinerario el recorrido calculado:

```json
"o-module-itinerarios:route": {
  "stops": [
    {"order": 1, "o:item": {"@id": "…/api/items/12", "o:id": 12}, "o:title": "Plaza Asamblea",
     "note": "Punto de partida, frente a la Jefatura.", "latitude": -34.0995, "longitude": -56.2153,
     "distance_from_previous": null},
    {"order": 2, "o:item": {"@id": "…/api/items/15", "o:id": 15}, "o:title": "Catedral",
     "note": null, "latitude": -34.0991, "longitude": -56.2141, "distance_from_previous": 119}
  ],
  "stops_without_location": 0,
  "straight_line_distance": 119,
  "routing": "streets",
  "routing_profile": "pie",
  "route_geometry": [[-56.2153, -34.0995], [-56.2148, -34.0992], [-56.2141, -34.0991]],
  "street_distance": 121,
  "street_duration": 89,
  "estimated_distance": null,
  "estimated_duration": "PT1H30M",
  "travel_mode": "A pie"
}
```

**Cómo leer el recorrido calculado:**

- **Ubicación.** Cada parada toma el primer punto de Mapping de su ficha.
- **Por calles.** `route_geometry` es la línea del recorrido ([longitud, latitud]); `street_distance` (metros) y `street_duration` (segundos) son del recorrido completo, y cada parada trae `street_distance_from_previous` y `travel_time_from_previous`. `routing` vale `streets` si se calculó, `unavailable` si el servidor de ruteo no respondió (entonces no hay línea) y `null` si hay menos de dos paradas con ubicación.
- **En línea recta.** `distance_from_previous` y `straight_line_distance` (metros, fórmula del semiverseno) quedan como referencia.
- **Paradas sin punto.** Siguen en la lista, pero no suman distancia.
- **Paradas privadas.** Omeka ya las filtra: quien no tiene permiso para ver una ficha privada no la ve como parada, y el recorrido se calcula sin ella.

## Decisiones de arquitectura

### ADR 1 · El itinerario es un ítem de Omeka; las paradas, valores ordenados

**Contexto.** Hacen falta itinerarios con paradas ordenadas, una nota opcional por parada, distancia y tiempo estimados, y acceso por la API REST. Había dos opciones:

| | Opción A: ítem de Omeka | Opción B: entidades Doctrine propias |
|---|---|---|
| Qué es el itinerario | Un ítem con la clase `itinerario:Itinerary` | Una tabla `itinerary` |
| Cómo son las paradas | Valores de `itinerario:stop` que enlazan a otros ítems | Una tabla `itinerary_stop` (itinerary_id, item_id, posición, nota) |
| Orden | El orden de los valores, que Omeka ya guarda y permite arrastrar | Una columna de posición |
| Nota por parada | Anotación del valor (*value annotation*, nativo desde Omeka S 4.0) | Una columna |
| API REST, JSON-LD, permisos, visibilidad, búsqueda, item sets, sitios, OAI-PMH, CSV Import, traducción de valores | Vienen de Omeka sin código extra | Hay que programar adaptador, representación, ACL y formularios, y no entran en OAI-PMH ni CSV Import |
| Migraciones | Ninguna tabla propia | Instalación, actualización y desinstalación de esquema |

**Decisión: opción A.** Maximiza la reutilización del modelo estándar y la interoperabilidad:

- Un itinerario se publica, se busca, se cosecha por OAI-PMH y se exporta igual que cualquier ficha.
- Otra instalación de Omeka lo entiende aunque no tenga el módulo: vería un ítem con enlaces ordenados.

El módulo agrega solo lo que Omeka no tiene: el vocabulario, la plantilla y el recorrido calculado en la API. Después vienen el editor con mapa, el bloque de página y el GeoJSON.

**Consecuencias:**

- **No hay tablas propias ni migraciones.**
- **Desinstalar borra la plantilla y el vocabulario.** Los ítems quedan, pero pierden la clase Itinerario y sus paradas; para conservarlas, exportarlas antes.
- **La distancia por calles** se resolvió después con un servidor de ruteo propio: ver ADR 2. `estimatedDistance` sigue sirviendo para cargar a mano un largo distinto (por ejemplo, un sendero que no está en OpenStreetMap).
- **El namespace del vocabulario** apunta a este mismo archivo en GitHub, que se puede consultar. Si el repositorio cambia de lugar, las instalaciones existentes conservan el URI.

### ADR 2 · Recorridos por calles con OSRM propio

**Contexto.** Un recorrido en línea recta pasa por arriba de las manzanas y no sirve para seguirlo. Hace falta la línea por calles y el tiempo de traslado entre lugares, también para el planificador.

**Opciones:** un servicio comercial (Google, Mapbox), OpenRouteService (gratis con clave y límite diario), el servidor de demostración de OSRM (su política no permite usarlo en producción) o **un OSRM propio con datos de OpenStreetMap**.

**Decisión:** OSRM propio, un contenedor por perfil (`foot` y `car`), con el extracto de Uruguay de Geofabrik. No hay claves, ni límites, ni datos de visitantes que salgan a terceros. Las URL se configuran en el módulo (**Módulos → Itinerarios → Configurar**).

**Consecuencias:**

- Las respuestas se guardan 30 días en la tabla `itinerarios_ruta_cache`: las páginas no consultan OSRM en cada visita.
- Si OSRM no responde, se muestran solo las paradas (nunca una recta) y el planificador estima los traslados con la distancia en línea recta × 1,35, y lo avisa.
- **Las calles se actualizan** volviendo a preparar los datos cada algunos meses (`scripts/osrm-preparar.sh` en la plataforma).
- **En bicicleta** se usa la red peatonal con tiempos divididos por tres; un perfil de bicicleta propio queda para más adelante.

### ADR 3 · Planificador determinístico con restricciones duras

**Contexto.** El planificador nunca puede recomendar un lugar cerrado ni armar algo sin sentido. Descubrí Montevideo+ resuelve un problema parecido con reglas, y de ahí se tomaron la forma de interpretar horarios, la duración por tipo, el ritmo, los bloques del día y el almuerzo.

**Decisión:** un motor en PHP, sin IA generativa ni azar (`src/Planificador/Motor.php`):

- Primero se calcula en qué días puede ir cada lugar: su horario recortado al del visitante, con lugar para la visita entera.
- Después se insertan los lugares, empezando por los que tienen menos días posibles, en el día y la posición que menos tiempo agrega (traslados + esperas), repartiendo entre días.
- Por último, en cada día de hasta 7 paradas se prueban todos los órdenes y queda el mejor.
- Lo que no entra no se fuerza: se informa con su motivo.

**Consecuencias:**

- **El mismo pedido da siempre el mismo plan,** y se puede explicar por qué cada lugar quedó donde quedó.
- **Un lugar sin horario cargado no se recomienda.** La calidad del planificador depende de que las fichas tengan ubicación y horario; los parques y espacios naturales son la excepción, con luz de día.
- **Los feriados y cierres especiales** todavía no se modelan (sí los días de la semana).

## Guía de instalación

### Dependencias

| Dependencia | Versión probada |
|---|---|
| [Omeka S](https://omeka.org/s/) | 4.2.1 |
| Módulo [Mapping](https://github.com/omeka-s-modules/Mapping) | 2.3.0 |
| PHP | 8.2 |
| [OSRM](https://github.com/Project-OSRM/osrm-backend) (perfiles `foot` y `car`) | 5.27.1 |

Sin OSRM el módulo funciona, pero los mapas muestran solo las paradas y el planificador estima los traslados.

### Instalación

El procedimiento es el estándar de Omeka S:

1. Descargar el ZIP del [último release](https://github.com/P18-SA/omeka-s-module-Itinerarios/releases).
2. Descomprimirlo en la carpeta `modules/` de Omeka S. La carpeta debe llamarse exactamente `Itinerarios`.
3. En el panel de administración, ir a **Módulos** e instalar *Itinerarios*. Mapping tiene que estar instalado y activo antes; si no, la instalación se detiene con un aviso.
4. En **Configurar**, poner las URL de los servidores OSRM a pie y en auto, vistas desde el servidor de Omeka. Por defecto son `http://osrm-pie:5000` y `http://osrm-auto:5000`, los nombres de los servicios en el compose de la plataforma.

### Entorno de desarrollo

El módulo se desarrolla montado en vivo dentro del entorno de contenedores de [florida-abierta-plataforma](https://github.com/P18-SA/florida-abierta-plataforma), que levanta Omeka S 4.2.1 con Mapping y el resto de los módulos. Clonar ambos repositorios uno al lado del otro:

```bash
git clone https://github.com/P18-SA/florida-abierta-plataforma.git
git clone https://github.com/P18-SA/omeka-s-module-Itinerarios.git
cd florida-abierta-plataforma
sh scripts/gen-secrets.sh
docker compose -f compose.yml -f compose.dev.yml up -d --build
```

**Instalar, desinstalar o ver el estado del módulo** sin pasar por el panel, con el mismo código que usa Omeka:

```bash
docker compose -f compose.yml -f compose.dev.yml exec omeka php modules/Itinerarios/scripts/modulo.php instalar Itinerarios
docker compose -f compose.yml -f compose.dev.yml exec omeka php modules/Itinerarios/scripts/modulo.php desinstalar Itinerarios
```

**Pruebas del planificador.** No necesitan Omeka:

```bash
php tests/planificador.php
```

- Prueban el intérprete de horarios y casos concretos del motor.
- Además arman **1500 planes al azar** y verifican, por fuera del motor, que ninguna visita caiga con el lugar cerrado, fuera del horario del visitante, encima del almuerzo, sin tiempo de traslado, repetida o perdida.

**Traducciones.**

- Los textos del código están en inglés y se marcan con `// @translate`.
- La traducción al español está en `language/es.po`.
- Después de editarla hay que regenerar `language/es.mo`; el compilador solo usa la biblioteca estándar de Python:

  ```bash
  python3 scripts/compilar_traducciones.py
  ```

**Estructura:**

| Archivo | Qué es |
|---|---|
| `Module.php` | Instalación (control de Mapping, vocabulario y plantilla), desinstalación y agregado del recorrido a la API |
| `src/Route.php` | Cálculo del recorrido: paradas en orden, puntos de Mapping, distancias y recorrido por calles |
| `src/Ruteo.php` | Cliente de OSRM (ruta y matriz de tiempos) con cache en la base |
| `src/Planificador/` | `Horario` (interpreta `schema:openingHours`), `Lugares` (qué ítems usa el planificador, luz de día) y `Motor` (arma el plan) |
| `src/Controller/PlanificadorController.php`, `src/Site/BlockLayout/Planificador.php`, `asset/js/planificador.js` | API (`/itinerarios/planificador/lugares` y `/plan`) e interfaz de «Armá tu viaje» |
| `src/Site/BlockLayout/ItinerariosLista.php` | Bloque «Lista de itinerarios» |
| `src/Site/BlockLayout/MapaCapas.php`, `asset/js/mapa-capas.js` | Bloque «Mapa por capas»: una capa por colección, con casillas para mostrar u ocultar cada una (alternativa al «Map by groups» de Mapping, que pide MariaDB 11.7+) |
| `src/Form/ConfigForm.php` | Configuración: URL de OSRM |
| `tests/planificador.php` | Pruebas del horario y del motor |
| `src/GeoJson.php`, `src/Controller/GeoJsonController.php` | Descarga GeoJSON (`/itinerarios/{id}/geojson`) |
| `src/Site/BlockLayout/Itinerario.php`, `view/common/block-layout/itinerario.phtml` | Bloque de página |
| `src/Controller/Admin/PreviewController.php`, `asset/js/itinerario-editor.js`, `view/itinerarios/admin/` | Vista previa y filtro de paradas en el panel |
| `asset/js/itinerario-mapa.js`, `asset/css/itinerarios.css` | Mapa con Leaflet (el de Mapping) y OpenStreetMap |
| `config/module.ini`, `config/module.config.php` | Datos del módulo, servicios, rutas y traducciones |
| `data/vocabularies/itinerario.ttl` | Vocabulario RDF |
| `language/` | Traducciones (`es.po` y `es.mo`) |
| `scripts/` | Herramientas de desarrollo |

## Cómo contribuir

Los reportes de errores y propuestas se hacen como *issues* en este repositorio. Para contribuir código:

1. Hacer un *fork* y crear una rama desde `main`.
2. Mantener el estilo de código de Omeka S (PSR-12).
3. Abrir un *pull request* describiendo el cambio y cómo probarlo.

## Código de conducta

Este proyecto adhiere al [Contributor Covenant](https://www.contributor-covenant.org/es/version/2/1/code_of_conduct/). Al participar se espera respetarlo.

## Autor/es

- **Súbito Red Desarrollos S.R.L.** (Uruguay), en el marco del piloto Florida Abierta.

## Información adicional

- Omeka S: [https://omeka.org/s/](https://omeka.org/s/)
- Documentación para desarrolladores de módulos: [https://omeka.org/s/docs/developer/](https://omeka.org/s/docs/developer/)

## Licencia

[GNU General Public License v3.0](LICENSE), la misma licencia que Omeka S.
