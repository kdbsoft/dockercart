#!/bin/sh
# DockerCart - project name normalizer
# Derive a Compose project name from an arbitrary string (typically a directory
# basename) the same way Compose itself does: lowercase, keep only characters
# valid in a Compose project name ([a-z0-9_-], dropping anything else), and
# strip leading '-'/'_' so the name starts with an alphanumeric character. If
# nothing valid remains, fall back to "dockercart".
#
# Underscores MUST be preserved: a checkout in "vorota-shop_com_ua" becomes
# project "vorota-shop_com_ua" under both docker compose and podman-compose.
# Replacing '_' with '-' here made start.sh look for
# "vorota-shop-com-ua_scheduler" while Compose created
# "vorota-shop_com_ua_scheduler" — a false "Missing container(s)" after a
# successful `up` and a bogus first-install (wrong DB volume) detection.

sanitize_project_name() {
	[ $# -ge 1 ] || { printf 'dockercart'; return 0; }
	raw="$1"
	out=$(printf '%s' "$raw" | LC_ALL=C tr '[:upper:]' '[:lower:]' | LC_ALL=C tr -cd 'a-z0-9_-' | sed -e 's/^[-_]*//')
	[ -z "$out" ] && out='dockercart'
	printf '%s' "$out"
}
