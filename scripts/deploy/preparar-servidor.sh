#!/usr/bin/env bash
# ============================================================================
# SGSI UPTex — Preparación inicial de un servidor Ubuntu 24.04 LTS (una vez)
#
#   sudo bash scripts/deploy/preparar-servidor.sh <usuario-que-desplegara>
#
# Hace: actualizaciones de seguridad automáticas, Docker Engine + Compose
# (repositorio oficial de Docker), cortafuegos (22, 80, 443), swap si la RAM es
# menor a 4 GB y añade el usuario al grupo docker.
# NO hace: crear cuentas en proveedores, comprar dominios ni tocar DNS.
# Es idempotente: se puede volver a ejecutar sin efectos adversos.
# ============================================================================
set -euo pipefail

USUARIO="${1:-}"
[ "$(id -u)" -eq 0 ] || { echo "Ejecute con sudo." >&2; exit 1; }
[ -n "$USUARIO" ] && id "$USUARIO" >/dev/null 2>&1 || { echo "Uso: sudo $0 <usuario-existente>" >&2; exit 1; }
. /etc/os-release
[ "${ID:-}" = "ubuntu" ] || echo "!! Probado para Ubuntu 24.04; este sistema es ${PRETTY_NAME:-desconocido}."

echo "==> Paquetes base y actualizaciones de seguridad automáticas"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -y -q ca-certificates curl gnupg ufw unattended-upgrades git
dpkg-reconfigure -f noninteractive unattended-upgrades

echo "==> Docker Engine + Compose (repositorio oficial)"
if ! command -v docker >/dev/null; then
    install -m 0755 -d /etc/apt/keyrings
    curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
    chmod a+r /etc/apt/keyrings/docker.asc
    echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu ${VERSION_CODENAME} stable" \
        > /etc/apt/sources.list.d/docker.list
    apt-get update -q
    apt-get install -y -q docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
fi
systemctl enable --now docker
usermod -aG docker "$USUARIO"

echo "==> Cortafuegos: solo SSH, HTTP y HTTPS"
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp
ufw --force enable
# Nota: Docker publica puertos saltándose ufw. Por eso docker-compose.prod.yml
# NO publica MySQL ni la app: solo el proxy (80/443) es accesible.

echo "==> Swap (la construcción de la imagen con Node + Composer necesita memoria)"
RAM_MB=$(awk '/MemTotal/ {print int($2/1024)}' /proc/meminfo)
if [ "$RAM_MB" -lt 4000 ] && ! swapon --show | grep -q /swapfile; then
    fallocate -l 2G /swapfile
    chmod 600 /swapfile
    mkswap /swapfile
    swapon /swapfile
    grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
    echo "    swap de 2 GB creada (RAM: ${RAM_MB} MB)"
fi

echo
echo "Listo. Cierre la sesión SSH de '$USUARIO' y vuelva a entrar para usar docker sin sudo."
echo "Siguiente paso: docs/deployment/plan-despliegue-web.md, sección «Primer despliegue»."
