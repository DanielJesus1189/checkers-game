#!/usr/bin/env sh
set -eu

ROOT=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
SOURCE="$ROOT/.agents/skills"

mkdir -p "$ROOT/.github" "$ROOT/.opencode"

rm -rf "$ROOT/.github/skills" "$ROOT/.opencode/skill" "$ROOT/.opencode/skills"
ln -s "$SOURCE" "$ROOT/.github/skills"
ln -s "$SOURCE" "$ROOT/.opencode/skill"
ln -s "$SOURCE" "$ROOT/.opencode/skills"

if [ ! -f "$ROOT/.github/copilot-instructions.md" ]; then
  cp "$ROOT/AGENTS.md" "$ROOT/.github/copilot-instructions.md"
fi
