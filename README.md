# Florida Abierta / Open Florida

Sistema abierto de interpretación y datos del patrimonio y la oferta turística del departamento de Florida, Uruguay. Lo implementan la Intendencia de Florida y Súbito Red Desarrollos S.R.L.

**Estado:** en implementación, piloto de noviembre de 2026 a abril de 2027. Este repositorio se actualiza a medida que avanza el trabajo.

> **English summary:** Open Florida is an open-source heritage and visitor-information system for the department of Florida, Uruguay. It is built on Omeka S and publishes open data to Uruguay's national open data catalogue. It is a pilot within GovTech Connect's open-source call for CIIAR Uruguay local governments.

## El desafío

Florida recibe el tránsito del corredor de la Ruta 5, pero ese tránsito no se convierte en visita. La Dirección de Turismo atiende unas 1.875 consultas al año, la mayoría por teléfono, y no tiene un canal digital autogestionado. Hoy la información del destino no está estructurada ni publicada.

## La solución

Florida Abierta pone la información turística y patrimonial del departamento en fichas, itinerarios y datos abiertos. La administran los propios equipos de la Intendencia.

| Componente | Función | Licencia |
| :--- | :--- | :--- |
| **Omeka S 4.2.1** | Plataforma de publicación de fichas e itinerarios, instalada en la infraestructura de la Intendencia | GPL-3.0 |
| **Catálogo Nacional de Datos Abiertos** (CKAN, AGESIC) | Publicación de los conjuntos de datos | Servicio público |
| **gvSIG Mapps** | Relevamiento georreferenciado en campo | Ver la licencia del proyecto |
| **Activepieces** | Automatización de la captura de agenda y afluencia | MIT |
| **Flowise** | Capa de asistencia operativa | Apache-2.0 |

### Alcance del piloto

* **75 fichas:** 40 interpretativas (patrimonio y sitios de interés) y 35 prácticas (alojamientos, agenda y visitas guiadas).
* **4 itinerarios** georreferenciados.
* **80 puntos** relevados en campo.
* **3 conjuntos** de datos abiertos.

El sistema publica información. No gestiona reservas ni transacciones.

## Qué contiene este repositorio

El proyecto base es **Omeka S 4.2.1**, mantenido por Digital Scholar ([github.com/omeka/omeka-s](https://github.com/omeka/omeka-s)). Este repositorio no contiene una copia de Omeka S: contiene lo que se desarrolla o adapta en el marco del piloto.

```text
/docs          Documentación de instalación, despliegue, uso y administración
/config        Configuración de la instancia (sin credenciales)
/modules       Módulos desarrollados para el piloto
/vocabularies  Modelo de metadatos y vocabularios
/data          Esquemas de los conjuntos de datos y datos de ejemplo ficticios
/automation    Flujos de Activepieces y Flowise
```

*Se irá completando a medida que avance el piloto.*

* **Módulo de itinerarios:** Como contribución al ecosistema, el piloto desarrolla un módulo de itinerarios georreferenciados para Omeka S, reutilizable por otros gobiernos locales. Se publicará en este repositorio y se propondrá al directorio oficial de módulos de Omeka S.
* **Qué no se publica aquí:** Datos personales, datos sensibles, credenciales de acceso ni información municipal no publicada. Los datos de ejemplo son ficticios o están anonimizados.
* **Dependencias de servicios pagos o propietarios:** Ninguna: toda la solución es de código abierto y se aloja en la infraestructura de la Intendencia.

## Hoja de ruta

| Hito | Contenido | Estado |
| :--- | :--- | :--- |
| **H1** | Instancia de Omeka S desplegada, con subdominio y HTTPS | En curso |
| **H2** | Modelo de metadatos y relevamiento de 80 puntos | Pendiente |
| **H3** | Fichas, itinerarios, datos abiertos y módulo de itinerarios. Puesta en producción | Pendiente |
| **H4** | Automatización, capacitación de funcionarios y manuales | Pendiente |
| **H5** | Ventana de medición e informe de resultados | Pendiente |

## Instalación

La guía de instalación y despliegue estará en `/docs`. Mientras tanto, la referencia es la documentación oficial de Omeka S.

## Contexto

Este piloto se implementa en el marco de la **Convocatoria para la Implementación de un Piloto de Código Abierto en Gobiernos Locales de CIIAR Uruguay**, del programa GovTech Connect (BID Lab y Red de Innovación Local), en colaboración con Código para el Desarrollo.

## Equipo

* **Intendencia de Florida:** Dirección de Turismo y Departamento de Informática.
* **Súbito Red Desarrollos S.R.L.:** José Ramón García Inchorbe (dirección y curaduría interpretativa), Alberto Eberhardt (responsable técnico), José Gil (relevamiento e integración de datos) y Mariella Sperduti (capacitación y transferencia).

**Contacto:** jgarin.subito@gmail.com

## Licencia

Todo el código, la configuración y la documentación de este repositorio se publican bajo la **GNU General Public License v3.0 (GPL-3.0)**. La Intendencia de Florida, y cualquier otro gobierno local, puede usar, estudiar, modificar y redistribuir la solución sin costo de licenciamiento.
