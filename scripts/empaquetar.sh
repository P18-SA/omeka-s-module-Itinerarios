#!/bin/sh
# Arma el ZIP de un release para la carpeta modules/ de Omeka S.
#
#   sh scripts/empaquetar.sh v1.0.0     deja Itinerarios-1.0.0.zip e imprime su sha256
#
# Sale de git archive del tag: el mismo tag da siempre el mismo ZIP, byte a byte, así que el
# sha256 que se anota en el modules.lock de la plataforma coincide con el archivo del release.
# La carpeta interna se llama Itinerarios. Sin docs/capturas (export-ignore en .gitattributes).
set -eu
cd "$(dirname "$0")/.."
TAG=${1:?Uso: sh scripts/empaquetar.sh vX.Y.Z}
VERSION=${TAG#v}
git rev-parse -q --verify "refs/tags/$TAG" >/dev/null || { echo "No existe el tag $TAG" >&2; exit 1; }
INI=$(git show "$TAG:config/module.ini" | sed -n 's/^version = "\(.*\)"/\1/p')
[ "$INI" = "$VERSION" ] || { echo "config/module.ini dice $INI y el tag es $TAG" >&2; exit 1; }
git archive --format=zip --prefix=Itinerarios/ -o "Itinerarios-$VERSION.zip" "$TAG"
sha256sum "Itinerarios-$VERSION.zip"
