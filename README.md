*Esta herramienta digital se postula al catálogo de herramientas del **Banco Interamericano de Desarrollo**. Más información sobre la iniciativa: [https://knowledge.iadb.org/es/codigo-para-el-desarrollo](https://knowledge.iadb.org/es/codigo-para-el-desarrollo)*

<h1 align="center">Itinerarios para Omeka S</h1>

<p align="center">Módulo de Omeka S para armar recorridos georreferenciados con paradas ordenadas.</p>

> **Estado: en desarrollo (0.2.0).** Ya tiene el modelo de itinerario con su API, el editor con vista previa en el mapa, el bloque de página y la descarga en GeoJSON. La primera versión estable (v1.0.0) está prevista para diciembre de 2026.

## Tabla de contenidos

- [Badges](#badges)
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

![licencia](https://img.shields.io/badge/licencia-GPL--3.0-blue) ![omeka](https://img.shields.io/badge/Omeka%20S-4.2-orange) ![estado](https://img.shields.io/badge/estado-en%20desarrollo-lightgrey)

El badge de SonarCloud que pide la iniciativa Código para el Desarrollo se agrega cuando el repositorio tenga código.

## Descripción y contexto

Omeka S permite publicar fichas con un punto en el mapa (módulo [Mapping](https://omeka.org/s/modules/Mapping/)), pero no tiene una forma de **encadenarlas en un recorrido**: una secuencia ordenada de paradas que un visitante puede seguir.

Este módulo agrega:

- **Itinerarios** compuestos por paradas ordenadas, cada una enlazada a una ficha existente con su ubicación.
- Un **editor en el panel de administración** para crear itinerarios y reordenar sus paradas.
- Un **bloque de página** que muestra el recorrido en un mapa de OpenStreetMap, con las paradas numeradas.
- **Exportación en GeoJSON** de cada itinerario, para reutilizarlo en otras herramientas.

Se construye **sobre** el módulo Mapping, no lo reemplaza, y no usa servicios con clave de API comercial.

Nace del piloto **Florida Abierta** (Intendencia de Florida, Uruguay), dentro de la convocatoria CIIAR, para publicar los itinerarios del patrimonio del departamento. Está pensado para reutilizarse en cualquier instalación de Omeka S.

## Guía de usuario

*Se completa con capturas cuando exista la primera versión.*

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

### Descargar el recorrido en GeoJSON

`GET /itinerarios/{id}/geojson`, con `?site=slug` si las URL de las fichas tienen que ser las de un sitio. Devuelve:

- Un `FeatureCollection` válido según RFC 7946.
- Un `LineString` con el recorrido, que solo se incluye si hay al menos dos paradas con ubicación.
- Un `Point` por parada, con orden, título, URL de la ficha, nota y distancia.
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
  "estimated_distance": null,
  "estimated_duration": "PT1H30M",
  "travel_mode": "A pie"
}
```

**Cómo leer el recorrido calculado:**

- **Ubicación.** Cada parada toma el primer punto de Mapping de su ficha.
- **Distancias.** `distance_from_previous` y `straight_line_distance` están en metros y se miden en línea recta, con la fórmula del semiverseno. Sirven para tener un orden de magnitud cuando no se cargó `estimatedDistance`.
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
- **La distancia es en línea recta.** La distancia real por calles necesitaría un servicio de ruteo, y eso queda fuera del alcance para no depender de claves comerciales. Por eso existe `estimatedDistance`, que se carga a mano.
- **El namespace del vocabulario** apunta a este mismo archivo en GitHub, que se puede consultar. Si el repositorio cambia de lugar, las instalaciones existentes conservan el URI.

## Guía de instalación

### Dependencias

| Dependencia | Versión probada |
|---|---|
| [Omeka S](https://omeka.org/s/) | 4.2.1 |
| Módulo [Mapping](https://github.com/omeka-s-modules/Mapping) | 2.3.0 |
| PHP | 8.2 |

### Instalación

*Disponible desde la versión v1.0.0.* El procedimiento será el estándar de Omeka S:

1. Descargar el ZIP del [último release](https://github.com/P18-SA/omeka-s-module-Itinerarios/releases).
2. Descomprimirlo en la carpeta `modules/` de Omeka S. La carpeta debe llamarse exactamente `Itinerarios`.
3. En el panel de administración, ir a **Módulos** e instalar *Itinerarios*. Mapping tiene que estar instalado y activo antes; si no, la instalación se detiene con un aviso.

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
| `src/Route.php` | Cálculo del recorrido: paradas en orden, puntos de Mapping y distancias |
| `src/GeoJson.php`, `src/Controller/GeoJsonController.php` | Descarga GeoJSON (`/itinerarios/{id}/geojson`) |
| `src/Site/BlockLayout/Itinerario.php`, `view/common/block-layout/itinerario.phtml` | Bloque de página |
| `src/Controller/Admin/PreviewController.php`, `asset/js/itinerario-editor.js`, `view/itinerarios/admin/` | Vista previa y filtro de paradas en el panel |
| `asset/js/itinerario-mapa.js`, `asset/css/itinerarios.css` | Mapa con Leaflet (el de Mapping) y OpenStreetMap |
| `config/module.ini`, `config/module.config.php` | Datos del módulo y traducciones |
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
