#!/usr/bin/env bash
# Run once on a fresh Ubuntu EC2 instance:  bash scripts/ec2-setup.sh
set -euo pipefail

# 2 GB swap so image builds don't run out of memory on small instances
if ! swapon --show | grep -q /swapfile; then
  sudo fallocate -l 2G /swapfile && sudo chmod 600 /swapfile
  sudo mkswap /swapfile && sudo swapon /swapfile
fi

# Docker Engine + Compose plugin
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker "$USER"

# Ansible (control node)
sudo apt-get update -qq && sudo apt-get install -y -qq ansible git jq

echo "Done. Log out and back in so the docker group applies."
