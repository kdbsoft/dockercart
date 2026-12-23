#!/bin/sh
# DockerCart - safe .env loader
# Sourced by start.sh / update.sh / health-check.sh so a stray non-KEY=value
# line in .env (e.g. a bare filename left by a bad persist write) can never be
# executed as a shell command. Only lines matching ^[A-Za-z_][A-Za-z0-9_]*= are
# exported; comments, blanks and bare tokens are skipped. Works under bash and dash.

load_env() {
	# Allow the function to be sourced even under `set -e`: an absent file is
	# not an error — callers already guard with [ -f .env ].
	[ -f "$1" ] || return 0
	set -a
	while IFS= read -r line || [ -n "$line" ]; do
		case "$line" in
			# Skip blanks, comments, and any line that is not KEY=value.
			''|\#*|*[!A-Za-z0-9_=]*=*) : ;;
			[_A-Za-z][_A-Za-z0-9]*=*) export "$line" ;;
		esac
	done < "$1"
	set +a
}

# Value of KEY from an env file (last assignment wins, CR stripped).
env_file_get() {
	[ -f "$1" ] || return 0
	sed -n "s/^$2=//p" "$1" 2>/dev/null | tr -d '\r' | tail -n 1
}

# Flatten nested DB-secret aliases left over from older .env templates:
#   MARIADB_DATABASE=${DB_DATABASE}  ->  MARIADB_DATABASE=<value of DB_DATABASE>
# (same for MARIADB_USER, MARIADB_PASSWORD and MARIADB_ROOT_PASSWORD). The
# reference points at a DB_* key in the same file. docker compose expands such
# references, but podman-compose keeps the literal string, so MariaDB would be
# told to create a user/database literally named "${DB_DATABASE}"/"${DB_USERNAME}".
# Rewrites only those four MARIADB_* keys, preserves the file's permissions and
# prints one line per changed value. Idempotent; unresolved references are left
# in place for validate_flat_env() to reject with an actionable message.
heal_flat_env() {
	_env_file="$1"
	[ -f "$_env_file" ] || return 0

	_env_old_db="$(env_file_get "$_env_file" MARIADB_DATABASE)"
	_env_old_user="$(env_file_get "$_env_file" MARIADB_USER)"
	_env_old_pass="$(env_file_get "$_env_file" MARIADB_PASSWORD)"
	_env_old_root="$(env_file_get "$_env_file" MARIADB_ROOT_PASSWORD)"

	_env_tmp="${_env_file}.dc-heal.$$"
	(umask 077; DC_ENV_FILE="$_env_file" awk '
		function unquote(s) {
			sub(/\r$/, "", s)
			if ((substr(s, 1, 1) == "\"" && substr(s, length(s), 1) == "\"") ||
			    (substr(s, 1, 1) == "\047" && substr(s, length(s), 1) == "\047")) {
				s = substr(s, 2, length(s) - 2)
			}
			return s
		}
		function expand(value,    pass, input, out, i, rest, j, expr, name, dflt, sep, v) {
			for (pass = 0; pass < 8; pass++) {
				if (index(value, "${") == 0) return value
				input = value
				out = ""
				while (length(input) > 0) {
					i = index(input, "$")
					if (i == 0) {
						out = out input
						break
					}
					if (i > 1) {
						out = out substr(input, 1, i - 1)
						input = substr(input, i)
					}
					if (substr(input, 2, 1) == "{") {
						j = index(substr(input, 3), "}")
						if (j == 0) {
							out = out input
							break
						}
						expr = substr(input, 3, j - 1)
						input = substr(input, j + 3)
						name = expr
						dflt = ""
						sep = 0
						if (match(expr, /:?-/) > 0) {
							name = substr(expr, 1, RSTART - 1)
							dflt = substr(expr, RSTART + RLENGTH)
							sep = 1
						}
						v = (name in vals) ? vals[name] : ""
						if (v == "" && sep) v = dflt
						out = out v
					} else {
						out = out "$"
						input = substr(input, 2)
					}
				}
				if (out == value) return value
				value = out
			}
			return value
		}
		{
			lines[++n] = $0
			line = $0
			sub(/\r$/, "", line)
			if (line ~ /^[A-Za-z_][A-Za-z0-9_]*=/) {
				p = index(line, "=")
				vals[substr(line, 1, p - 1)] = unquote(substr(line, p + 1))
			}
		}
		END {
			for (i = 1; i <= n; i++) {
				line = lines[i]
				clean = line
				sub(/\r$/, "", clean)
				if (clean ~ /^(MARIADB_DATABASE|MARIADB_USER|MARIADB_PASSWORD|MARIADB_ROOT_PASSWORD)=/) {
					p = index(clean, "=")
					key = substr(clean, 1, p - 1)
					val = substr(clean, p + 1)
					if (index(val, "${") > 0) {
						resolved = expand(val)
						if (resolved != val) {
							line = key "=" resolved
						}
					}
				}
				print line
			}
		}
	' "$_env_file" > "$_env_tmp") || { rm -f "$_env_tmp"; return 1; }

	cat "$_env_tmp" > "$_env_file" || { rm -f "$_env_tmp"; return 1; }
	rm -f "$_env_tmp"

	for _k in MARIADB_DATABASE MARIADB_USER MARIADB_PASSWORD MARIADB_ROOT_PASSWORD; do
		case "$_k" in
			MARIADB_DATABASE) _old="$_env_old_db" ;;
			MARIADB_USER) _old="$_env_old_user" ;;
			MARIADB_PASSWORD) _old="$_env_old_pass" ;;
			MARIADB_ROOT_PASSWORD) _old="$_env_old_root" ;;
		esac
		_new="$(env_file_get "$_env_file" "$_k")"
		[ "$_old" = "$_new" ] && continue
		case "$_k" in
			*PASSWORD) printf 'Flattened nested .env value: %s (resolved from its ${...} alias)\n' "$_k" ;;
			*) printf 'Flattened nested .env value: %s=%s (was %s)\n' "$_k" "$_new" "$_old" ;;
		esac
	done

	unset _env_file _env_tmp _k _old _new _env_old_db _env_old_user _env_old_pass _env_old_root
	return 0
}
