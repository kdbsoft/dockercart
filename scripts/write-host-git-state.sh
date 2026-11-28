#!/bin/sh
# Share the host git checkout with the GUI updater (the container has no .git).
#
# Usage: scripts/write-host-git-state.sh [repo_dir] [state_dir]
# Writes <state_dir>/host-git.json: origin, branch, head, version, checked_at.
# A missing/detached checkout writes an empty branch: the GUI then falls back
# to `main` instead of following a stale branch from an earlier checkout.

set -eu

repo_dir=${1:-$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)}
state_dir=${2:-$repo_dir/storage/dockercart_update}

cd "$repo_dir" 2>/dev/null || {
    printf 'host-git-state: not a directory: %s\n' "$repo_dir" >&2
    exit 1
}

branch=''
origin=''
head=''

if git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
    branch=$(git symbolic-ref --quiet --short HEAD || true)
    origin=$(git remote get-url origin 2>/dev/null || true)
    head=$(git rev-parse HEAD 2>/dev/null || true)
fi

# Keep the document flat and escapable without jq (same format as update.sh).
json_string() {
    printf '%s' "$1" | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g' | tr -d '\r\n'
}

version=$(tr -d '\r\n' < "$repo_dir/upload/VERSION" 2>/dev/null || true)
checked_at=$(date -u '+%Y-%m-%dT%H:%M:%SZ')

state_file="$state_dir/host-git.json"
mkdir -p "$state_dir"
tmp="$state_file.tmp"

{
    printf '{\n'
    printf '  "origin": "%s",\n' "$(json_string "$origin")"
    printf '  "branch": "%s",\n' "$(json_string "$branch")"
    printf '  "head": "%s",\n' "$(json_string "$head")"
    printf '  "version": "%s",\n' "$(json_string "$version")"
    printf '  "checked_at": "%s"\n' "$(json_string "$checked_at")"
    printf '}\n'
} > "$tmp"

mv -f "$tmp" "$state_file"
