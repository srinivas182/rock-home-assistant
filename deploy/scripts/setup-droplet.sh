#!/usr/bin/env bash
# One-time setup of a fresh Ubuntu 24.04 Droplet for the HomeRock AI assistant.
#
#   curl -fsSL https://raw.githubusercontent.com/srinivas182/rock-home-assistant/main/deploy/scripts/setup-droplet.sh -o setup.sh
#   sudo bash setup.sh
#
# Installs Docker, opens only SSH/HTTP/HTTPS, turns on automatic security
# updates, adds swap, clones the repository to /opt/rock-home-assistant and
# schedules the nightly backup. Safe to run again.
set -euo pipefail

REPO_URL="${REPO_URL:-https://github.com/srinivas182/rock-home-assistant.git}"
INSTALL_DIR="${INSTALL_DIR:-/opt/rock-home-assistant}"
SWAP_SIZE="${SWAP_SIZE:-2G}"

[ "$(id -u)" -eq 0 ] || { echo "Run as root (sudo bash setup-droplet.sh)." >&2; exit 1; }
. /etc/os-release
[ "${ID:-}" = "ubuntu" ] || echo "Warning: tested on Ubuntu 24.04; this is ${PRETTY_NAME:-unknown}." >&2

echo "==> Packages"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -y -q ca-certificates curl git gnupg ufw unattended-upgrades fail2ban

if ! command -v docker >/dev/null 2>&1; then
    echo "==> Docker (official repository)"
    install -m 0755 -d /etc/apt/keyrings
    curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
    chmod a+r /etc/apt/keyrings/docker.asc
    echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu ${VERSION_CODENAME} stable" \
        > /etc/apt/sources.list.d/docker.list
    apt-get update -q
    apt-get install -y -q docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
fi
systemctl enable --now docker

# Keep container logs from filling the disk.
if [ ! -f /etc/docker/daemon.json ]; then
    cat > /etc/docker/daemon.json <<'JSON'
{ "log-driver": "json-file", "log-opts": { "max-size": "20m", "max-file": "5" } }
JSON
    systemctl restart docker
fi

echo "==> Firewall: SSH, HTTP, HTTPS only"
ufw default deny incoming
ufw default allow outgoing
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp
ufw --force enable

echo "==> Automatic security updates"
dpkg-reconfigure -f noninteractive unattended-upgrades
systemctl enable --now fail2ban

if ! grep -q '^/swapfile' /proc/swaps; then
    echo "==> Swap ($SWAP_SIZE)"
    fallocate -l "$SWAP_SIZE" /swapfile
    chmod 600 /swapfile
    mkswap /swapfile >/dev/null
    swapon /swapfile
    grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

echo "==> Repository in $INSTALL_DIR"
if [ -d "$INSTALL_DIR/.git" ]; then
    git -C "$INSTALL_DIR" pull --ff-only
else
    git clone "$REPO_URL" "$INSTALL_DIR"
fi
if [ ! -f "$INSTALL_DIR/ai-service/.env" ]; then
    cp "$INSTALL_DIR/ai-service/.env.example" "$INSTALL_DIR/ai-service/.env"
    chmod 600 "$INSTALL_DIR/ai-service/.env"
    CREATED_ENV=1
fi
mkdir -p /var/backups/homerock-ai
chmod 700 /var/backups/homerock-ai

echo "==> Nightly backup at 02:30 and health check every 10 minutes"
cat > /etc/cron.d/homerock-ai <<CRON
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
30 2 * * * root $INSTALL_DIR/deploy/scripts/backup.sh >> /var/log/homerock-ai-backup.log 2>&1
*/10 * * * * root $INSTALL_DIR/deploy/scripts/healthcheck-cron.sh >> /var/log/homerock-ai-health.log 2>&1
CRON
chmod 644 /etc/cron.d/homerock-ai

cat <<DONE

Droplet ready.

Next:
  1. Edit $INSTALL_DIR/ai-service/.env${CREATED_ENV:+ (just created from the example)}
     (see docs/deployment.md for every value).
  2. Point the DNS A record for the AI subdomain at this Droplet.
  3. Run: sudo $INSTALL_DIR/deploy/scripts/deploy.sh --first-run
DONE
