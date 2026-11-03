*Esta herramienta digital se postula al catálogo de herramientas del **Banco Interamericano de Desarrollo**. Más información sobre la iniciativa: [https://knowledge.iadb.org/es/codigo-para-el-desarrollo](https://knowledge.iadb.org/es/codigo-para-el-desarrollo)*

<h1 align="center">Itinerarios para Omeka S</h1>

<p align="center">Módulo de Omeka S para armar recorridos georreferenciados con paradas ordenadas.</p>

> **Estado: en desarrollo.** Este repositorio todavía no tiene una versión instalable. La primera versión (v1.0.0) está prevista para diciembre de 2026.

## Tabla de contenidos

- [Badges](#badges)
- [Descripción y contexto](#descripción-y-contexto)
- [Guía de usuario](#guía-de-usuario)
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

*Se completa con capturas cuando exista la primera versión.* El uso previsto es:

1. En el panel de Omeka S, ir a **Itinerarios → Agregar**.
2. Ponerle título y descripción, y agregar paradas buscando fichas que ya tengan un punto en el mapa.
3. Ordenar las paradas arrastrándolas.
4. En la página del sitio donde se quiera mostrar, agregar el bloque **Itinerario**.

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
3. En el panel de administración, ir a **Módulos** e instalar *Itinerarios*. Mapping tiene que estar instalado antes.

### Entorno de desarrollo

El módulo se desarrolla montado en vivo dentro del entorno de contenedores de [florida-abierta-plataforma](https://github.com/P18-SA/florida-abierta-plataforma), que levanta Omeka S 4.2.1 con Mapping y el resto de los módulos. Clonar ambos repositorios uno al lado del otro:

```bash
git clone https://github.com/P18-SA/florida-abierta-plataforma.git
git clone https://github.com/P18-SA/omeka-s-module-Itinerarios.git
cd florida-abierta-plataforma
sh scripts/gen-secrets.sh
docker compose -f compose.yml -f compose.dev.yml up -d --build
```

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
