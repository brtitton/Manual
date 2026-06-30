#!/usr/bin/env bash
set -euo pipefail

# GLPI 2026 - ajuste de permissoes em Linux
# Uso:
#   cd /caminho/do/glpi
#   bash includes/config/permissoes_linux_chmod.sh
#
# Este script aplica permissao 777 somente nas pastas que precisam de leitura
# e gravacao pelo servidor web para uploads, logs, exportacoes, backups e
# rotinas agendadas.

PROJECT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"

WRITABLE_DIRS=(
  "includes/exports"
  "includes/exports/database_compare"
  "includes/exports/database_dumps"
  "includes/exports/database_schema"
  "includes/exports/project_archives"
  "includes/exports/project_exports"
  "includes/exports/scheduled_reports"
  "includes/exports/system_updates"
  "includes/exports/update_packages"
  "includes/exports/version_manifest"
  "includes/logs"
  "backup"
  "backup/scheduled"
  "temp"
  "tmp"
  "uploads"
  "uploads/avisos"
  "uploads/base_conhecimento"
  "uploads/chamados"
  "uploads/chamados/chat"
  "uploads/kb_attachments"
  "uploads/usuarios"
)

echo "Projeto: ${PROJECT_ROOT}"
echo "Criando diretorios operacionais quando necessario..."

for dir in "${WRITABLE_DIRS[@]}"; do
  sudo mkdir -p "${PROJECT_ROOT}/${dir}"
done

echo "Aplicando chmod 777 nas pastas operacionais..."

for dir in "${WRITABLE_DIRS[@]}"; do
  sudo chmod -R 777 "${PROJECT_ROOT}/${dir}"
  echo "OK: ${dir}"
done

echo "Concluido."
