"""Compila language/*.po a .mo, que es lo que lee Omeka S. Solo usa la biblioteca estándar.

  python3 scripts/compilar_traducciones.py

Soporta lo que usa este módulo: msgid/msgstr de una o varias líneas, sin plurales ni contextos.
"""
import ast
import struct
from pathlib import Path

LANGUAGE = Path(__file__).resolve().parent.parent / "language"
# Omeka elige el .mo por el locale exacto (es_419 no recurre a es), así que cada
# idioma se copia también a sus variantes regionales habituales.
VARIANTES = {"es": ["es_419"]}


def leer_po(ruta):
    mensajes, actual, campo = {}, {}, None
    for linea in ruta.read_text(encoding="utf-8").splitlines() + [""]:
        linea = linea.strip()
        if not linea or linea.startswith("#"):
            if "msgid" in actual and "msgstr" in actual:
                mensajes[actual["msgid"]] = actual["msgstr"]
            if not linea:
                actual, campo = {}, None
            continue
        if linea.startswith(("msgid ", "msgstr ")):
            campo, resto = linea.split(" ", 1)
            actual[campo] = ast.literal_eval(resto)
        elif linea.startswith('"') and campo:
            actual[campo] += ast.literal_eval(linea)
    return {k: v for k, v in mensajes.items() if v or k == ""}


def escribir_mo(mensajes, ruta):
    claves = sorted(mensajes)
    ids = [k.encode("utf-8") for k in claves]
    strs = [mensajes[k].encode("utf-8") for k in claves]
    inicio_ids = 7 * 4 + 16 * len(claves)
    tabla_ids, tabla_strs, datos = [], [], b""
    for texto in ids:
        tabla_ids.append((len(texto), inicio_ids + len(datos)))
        datos += texto + b"\0"
    for texto in strs:
        tabla_strs.append((len(texto), inicio_ids + len(datos)))
        datos += texto + b"\0"
    cabecera = struct.pack("<7I", 0x950412DE, 0, len(claves), 7 * 4, 7 * 4 + 8 * len(claves), 0, 0)
    tablas = b"".join(struct.pack("<2I", *t) for t in tabla_ids + tabla_strs)
    ruta.write_bytes(cabecera + tablas + datos)


for po in sorted(LANGUAGE.glob("*.po")):
    mensajes = leer_po(po)
    destinos = [po.with_suffix(".mo")] + [po.with_name(f"{v}.mo") for v in VARIANTES.get(po.stem, [])]
    for mo in destinos:
        escribir_mo(mensajes, mo)
    print(f"{po.name}: {len(mensajes) - 1} mensajes -> {', '.join(m.name for m in destinos)}")
