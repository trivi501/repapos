#!/usr/bin/env bash
# Publica tus cambios desde la Mac: compila Angular, guarda en Git, sube a main y actualiza el servidor.
#
#   bash deploy/publicar.sh "Describe el cambio"
#   bash deploy/publicar.sh "Describe el cambio" --servidor root@repapos.tech
#
# Sin --servidor solo sube a GitHub y al final dice qué correr en el VPS.
# Antes de subir muestra los cambios y pide confirmar. Nunca sobrescribe lo que haya en GitHub.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

paso() { printf '\n\033[1;34m==> %s\033[0m\n' "$1"; }
fallo() { printf '\033[1;31m%s\033[0m\n' "$1" >&2; exit 1; }
confirmar() { # pregunta
  local r=''
  printf '\033[1;33m%s\033[0m [s/N] ' "$1"
  read -r r || true
  case "$r" in s|S|si|SI|Si|sí|Sí) return 0 ;; *) return 1 ;; esac
}

MENSAJE=''
SERVIDOR=''
while [ $# -gt 0 ]; do
  case "$1" in
    --servidor) SERVIDOR="${2:-}"; [ -n "$SERVIDOR" ] || fallo 'Falta el servidor, p. ej. --servidor root@repapos.tech'; shift 2 ;;
    -*) fallo "Opción desconocida: $1" ;;
    *) MENSAJE="$1"; shift ;;
  esac
done

paso 'Revisando herramientas'
if ! node -v >/dev/null 2>&1; then
  command -v brew >/dev/null || fallo 'Node no funciona y no está Homebrew para repararlo. Instálalo desde https://nodejs.org'
  confirmar 'Node no funciona en esta Mac. ¿Lo reinstalo con Homebrew?' || fallo 'Sin Node no se puede compilar.'
  brew reinstall node
  node -v >/dev/null || fallo 'Node sigue sin funcionar. Prueba: brew update && brew upgrade simdjson node'
fi
echo "Node $(node -v)"

paso 'Revisando GitHub'
if ! GIT_TERMINAL_PROMPT=0 git push --dry-run origin HEAD:refs/heads/prueba-de-acceso >/dev/null 2>&1; then
  if ! command -v gh >/dev/null; then
    command -v brew >/dev/null || fallo 'No hay acceso a GitHub. Instala GitHub CLI: https://cli.github.com'
    confirmar 'Esta Mac no tiene acceso a GitHub. ¿Instalo su herramienta (gh) para iniciar sesión?' || fallo 'Sin acceso a GitHub no se puede subir.'
    brew install gh
  fi
  gh auth status --hostname github.com >/dev/null 2>&1 || gh auth login --hostname github.com --git-protocol https --web
  gh auth setup-git
  GIT_TERMINAL_PROMPT=0 git push --dry-run origin HEAD:refs/heads/prueba-de-acceso >/dev/null \
    || fallo 'GitHub no deja subir: revisa tu conexión y que la cuenta tenga permiso de escritura en el repositorio.'
fi
git fetch origin
RAMA="$(git symbolic-ref --quiet --short HEAD)" || fallo 'No estás en ninguna rama. Cámbiate a una con: git switch main'
git merge-base --is-ancestor origin/main HEAD \
  || fallo "En GitHub hay cambios que no tienes. Tráelos con: git pull --no-rebase origin main  y vuelve a correr este script."

paso 'Compilando la web'
[ -d frontend/node_modules ] || npm --prefix frontend ci
NG_CLI_ANALYTICS=false npm --prefix frontend run build
[ -f frontend/dist/frontend/browser/index.html ] || fallo 'La compilación no dejó frontend/dist/frontend/browser/index.html.'

paso 'Lo que se va a publicar'
git --no-pager log --oneline origin/main..HEAD
git status --short | grep -v ' frontend/dist/' || true
PENDIENTE="$(git status --porcelain)"
if [ -z "$PENDIENTE" ] && [ "$(git rev-parse HEAD)" = "$(git rev-parse origin/main)" ]; then
  echo 'No hay nada nuevo que subir.'
else
  confirmar 'Esto se sube a main, la versión que usa el servidor. ¿Continúo?' || fallo 'Cancelado: no se guardó ni se subió nada.'
  if [ -n "$PENDIENTE" ]; then
    git add -A
    # sin nombre configurado en Git, se usa el del último commit hecho a mano
    NOMBRE="$(git config user.name || git log -1 --format=%an)"
    CORREO="$(git config user.email || git log -1 --format=%ae)"
    git -c user.name="$NOMBRE" -c user.email="$CORREO" commit -q -m "${MENSAJE:-Actualización $(date '+%d/%m/%Y %H:%M')}"
  fi
  # sin forzar: si alguien subió algo mientras tanto, GitHub lo rechaza
  git push origin HEAD:main
  if [ "$RAMA" != main ]; then
    # el main de esta Mac se pone al día sin cambiarte de rama
    git fetch origin main:main || echo 'Tu main local tiene otros cambios: se dejó como estaba.'
  fi
  printf '\033[1;32mSubido a GitHub: %s\033[0m\n' "$(git log -1 --format='%h %s')"
fi

ACTUALIZAR='bash /var/www/repapos/deploy/actualizar.sh'
if [ -z "$SERVIDOR" ]; then
  printf '\nFalta aplicarlo en el servidor. Entra al VPS como root y corre:\n\n  %s\n' "$ACTUALIZAR"
else
  paso "Actualizando $SERVIDOR"
  ssh -t "$SERVIDOR" "$ACTUALIZAR" || fallo "Los cambios ya están en GitHub, pero el servidor no terminó de actualizarse. Revisa el mensaje de arriba y vuelve a correr en el VPS: $ACTUALIZAR"
fi
