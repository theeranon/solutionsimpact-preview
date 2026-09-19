#!/usr/bin/env bash
set -euo pipefail

sudo apt-get update
sudo apt-get install -y nodejs npm fail2ban unattended-upgrades rsync

if ! id video-worker >/dev/null 2>&1; then
  sudo useradd --system --create-home --shell /usr/sbin/nologin video-worker
fi

sudo mkdir -p /opt/video-bunny-migration-worker /etc/video-bunny-migration-worker /var/tmp/video-bunny-migration-worker /var/log/video-bunny-migration-worker
sudo chown -R video-worker:video-worker /opt/video-bunny-migration-worker /var/tmp/video-bunny-migration-worker /var/log/video-bunny-migration-worker
sudo chmod 700 /etc/video-bunny-migration-worker

echo "Create /etc/video-bunny-migration-worker/worker.env with chmod 600 before starting service."
